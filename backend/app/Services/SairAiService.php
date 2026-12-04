<?php

namespace App\Services;

use App\Models\Bed;
use App\Models\NursingTask;
use App\Models\Sector;
use App\Models\SurgicalBooking;
use App\Support\SimNao;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * S.A.I.R. — prevê gargalos operacionais por Andar e Setor.
 *
 * Com a chave configurada, envia os indicadores agregados para a IA e devolve a análise dela: Claude Haiku
 * (API da Anthropic, ANTHROPIC_API_KEY) por padrão, ou OpenAI (SAIR_AI_PROVIDER=openai). Sem chave, desligada
 * ou se a API falhar/recusar, o motor de regras local devolve exatamente a mesma estrutura JSON.
 *
 * LGPD: para a IA só vão contagens e percentuais por andar/setor — nunca nome, iniciais, prontuário, CPF,
 * leito ligado a paciente ou procedimento (ver sanitizarEntrada(), uma lista fechada de campos).
 *
 * Economia de tokens:
 *  - só os setores com alguma movimentação vão para a IA, em JSON compacto e sem campos zerados;
 *  - se o motor local não vê nenhum sinal de alerta, a IA nem é chamada (operação normal custa 0 token);
 *  - a resposta fica em cache enquanto a situação não muda (esperas arredondadas em faixas de 15 min,
 *    para o relógio não invalidar o cache a cada minuto) e há no máximo uma chamada por intervalo;
 *  - saída em JSON no formato do esquema (extraído e validado por normalizar()).
 */
class SairAiService
{
    private const NIVEIS = ['verde' => 0, 'amarelo' => 1, 'vermelho' => 2];

    /** Minutos aguardando higienização a partir dos quais o leito conta como "atrasado". */
    private const LIMPEZA_ATRASADA_MIN = 40;

    /** Esperas de higienização vão para a IA arredondadas nesta faixa (minutos). */
    private const FAIXA_ESPERA_MIN = 15;

    /** Cirurgias que começam nas próximas horas já contam como leito reservado/ocupação projetada. */
    private const JANELA_CIRURGIA_H = 6;

    private const CHAVE_TRAVA = 'sair.ultima_chamada_api';

    public function analisarGargalosHospitalares(bool $forcar = false): array
    {
        $indicadores = $this->coletarIndicadores();
        $local = $this->analisarLocalmente($indicadores);

        // Operação normal pelas regras: não há o que a IA analisar, então não gasta tokens.
        if (! $this->usaApiReal() || ! $local['alertas']) {
            return $local;
        }

        $entrada = $this->sanitizarEntrada($this->entradaCompacta($indicadores));
        $chave = 'sair.analise.' . md5(json_encode($entrada));
        $ttl = (int) config('services.sair.cache_ttl');

        if ($ttl > 0 && ($emCache = Cache::get($chave))) {
            return $emCache;
        }

        // Limite de frequência: se a IA foi chamada há pouco, responde com as regras locais por enquanto.
        if (! $forcar && Cache::has(self::CHAVE_TRAVA)) {
            return $local;
        }
        Cache::put(self::CHAVE_TRAVA, true, max(1, (int) config('services.sair.intervalo_min')));

        $analise = config('services.sair.provider') === 'anthropic'
            ? $this->consultarClaude($entrada)
            : $this->consultarOpenAi($entrada);

        if ($analise) {
            if ($ttl > 0) {
                Cache::put($chave, $analise, $ttl);
            }

            return $analise;
        }

        return $local;
    }

    private function usaApiReal(): bool
    {
        return (bool) config('services.sair.enabled') && filled(config('services.sair.api_key'));
    }

    // ------------------------------------------------------------------ dados

    /** Indicadores reais do banco, agrupados por Andar e Setor. */
    private function coletarIndicadores(): array
    {
        $agora = now();
        $setores = Sector::query()
            ->with('floor')
            ->where('ativo', SimNao::SIM)
            ->whereHas('floor', fn ($q) => $q->where('ativo', SimNao::SIM))
            ->get();

        $leitos = Bed::query()->whereNotNull('sector_id')->get(['id', 'sector_id', 'status', 'updated_at'])->groupBy('sector_id');

        $pendentes = NursingTask::query()
            ->where('tarefas_enfermagem.status', 'a_fazer')
            ->join('leitos', 'leitos.id', '=', 'tarefas_enfermagem.leito_id')
            ->selectRaw('leitos.sector_id, count(*) as total')
            ->groupBy('leitos.sector_id')
            ->pluck('total', 'sector_id');

        // Sala sem setor definido é atribuída ao primeiro setor cirúrgico.
        $setorCirurgico = $setores->firstWhere('tipo', 'cirurgico')?->id;
        $atrasadas = SurgicalBooking::query()
            ->with('room:id,sector_id')
            ->where('status', 'agendado')
            ->where('inicio_previsto', '<', $agora)
            ->whereDate('inicio_previsto', $agora->toDateString())
            ->get()
            ->countBy(fn (SurgicalBooking $b) => $b->room?->sector_id ?? $setorCirurgico);

        // Integração Centro Cirúrgico <-> Leitos (só contagens por setor; nada de paciente).
        $janela = $agora->copy()->addHours(self::JANELA_CIRURGIA_H);
        $ativas = SurgicalBooking::query()
            ->with(['leito:id,sector_id,status', 'leitoDestino:id,sector_id,status'])
            ->whereIn('status', ['agendado', 'em_andamento'])
            ->where(fn ($q) => $q->where('status', 'em_andamento')->orWhere('inicio_previsto', '<=', $janela))
            ->get();

        $emCirurgia = $ativas->where('status', 'em_andamento')->pluck('leito.sector_id')->filter()->countBy();
        $reservados = $ativas->filter(fn ($b) => $b->leitoDestino && $b->leitoDestino->status !== 'ocupado')
            ->pluck('leitoDestino.sector_id')->filter()->countBy();
        $semDestino = $ativas->filter(fn ($b) => $b->leitoDestino && $b->leitoDestino->status === 'ocupado')
            ->pluck('leitoDestino.sector_id')->filter()->countBy();

        $altasHoje = Bed::query()
            ->where('status', 'ocupado')
            ->whereNotNull('previsao_alta')
            ->whereDate('previsao_alta', '<=', $agora->toDateString())
            ->selectRaw('sector_id, count(*) as total')
            ->groupBy('sector_id')
            ->pluck('total', 'sector_id');

        $lista = $setores->map(function (Sector $s) use ($leitos, $pendentes, $atrasadas, $agora, $emCirurgia, $reservados, $semDestino, $altasHoje) {
            $doSetor = $leitos->get($s->id, collect());
            $total = $doSetor->count();
            $ocupados = $doSetor->where('status', 'ocupado')->count();
            $limpeza = $doSetor->where('status', 'limpeza');
            $esperas = $limpeza->map(fn (Bed $b) => (int) $b->updated_at->diffInMinutes($agora, true));
            $reservas = (int) ($reservados[$s->id] ?? 0);

            return [
                'andar' => $s->floor->nome,
                'andar_numero' => $s->floor->numero_andar,
                'setor' => $s->nome,
                'tipo' => $s->tipo,
                'total_leitos' => $total,
                'leitos_ocupados' => $ocupados,
                'taxa_ocupacao_pct' => $total ? (int) round($ocupados / $total * 100) : 0,
                'leitos_aguardando_higienizacao' => $limpeza->count(),
                'higienizacao_atrasada' => $esperas->filter(fn (int $min) => $min > self::LIMPEZA_ATRASADA_MIN)->count(),
                'maior_espera_higienizacao_min' => (int) ($esperas->max() ?? 0),
                'tarefas_pendentes' => (int) ($pendentes[$s->id] ?? 0),
                'cirurgias_atrasadas' => (int) ($atrasadas[$s->id] ?? 0),
                'pacientes_em_cirurgia' => (int) ($emCirurgia[$s->id] ?? 0),
                'leitos_reservados_cirurgia' => $reservas,
                'reserva_destino_indisponivel' => (int) ($semDestino[$s->id] ?? 0),
                'ocupacao_projetada_pct' => $total ? (int) round(min($total, $ocupados + $reservas) / $total * 100) : 0,
                'altas_previstas_hoje' => (int) ($altasHoje[$s->id] ?? 0),
            ];
        })->sortBy([['andar_numero', 'asc'], ['setor', 'asc']])->values()->all();

        return ['gerado_em' => $agora->format('H:i'), 'setores' => $lista];
    }

    /**
     * O que vai para a IA: só setores com movimentação, sem campos zerados e com a espera arredondada
     * (menos tokens, e o cache não muda a cada minuto só porque o relógio andou).
     */
    private function entradaCompacta(array $indicadores): array
    {
        $setores = [];
        foreach ($indicadores['setores'] as $s) {
            $sinais = $s['leitos_ocupados'] + $s['leitos_aguardando_higienizacao'] + $s['tarefas_pendentes'] + $s['cirurgias_atrasadas']
                + $s['pacientes_em_cirurgia'] + $s['leitos_reservados_cirurgia'] + $s['reserva_destino_indisponivel'];
            if ($sinais === 0) {
                continue;
            }

            $espera = $s['maior_espera_higienizacao_min'];
            $item = [
                'andar' => $s['andar'],
                'setor' => $s['setor'],
                'tipo' => $s['tipo'],
                'leitos' => $s['total_leitos'],
                'ocupados' => $s['leitos_ocupados'],
                'ocupacao_pct' => $s['taxa_ocupacao_pct'],
                'aguard_higienizacao' => $s['leitos_aguardando_higienizacao'],
                'higienizacao_atrasada' => $s['higienizacao_atrasada'],
                'maior_espera_min' => $espera ? (int) (ceil($espera / self::FAIXA_ESPERA_MIN) * self::FAIXA_ESPERA_MIN) : 0,
                'tarefas_pendentes' => $s['tarefas_pendentes'],
                'cirurgias_atrasadas' => $s['cirurgias_atrasadas'],
                'em_cirurgia' => $s['pacientes_em_cirurgia'],
                'reservados_cirurgia' => $s['leitos_reservados_cirurgia'],
                'destino_indisponivel' => $s['reserva_destino_indisponivel'],
                'ocupacao_projetada_pct' => $s['ocupacao_projetada_pct'],
                'altas_previstas_hoje' => $s['altas_previstas_hoje'],
            ];
            $setores[] = array_filter($item, fn ($v) => $v !== 0 && $v !== '');
        }

        return ['limite_higienizacao_min' => self::LIMPEZA_ATRASADA_MIN, 'janela_cirurgia_h' => self::JANELA_CIRURGIA_H, 'setores' => $setores];
    }

    /**
     * LGPD / minimização: lista fechada do que pode sair do servidor. Qualquer chave fora dela é descartada e
     * os valores são forçados a inteiro (ou a texto curto, só para andar/setor/tipo, que são da estrutura do hospital).
     */
    private function sanitizarEntrada(array $entrada): array
    {
        $textos = ['andar', 'setor', 'tipo'];
        $numeros = [
            'leitos', 'ocupados', 'ocupacao_pct', 'aguard_higienizacao', 'higienizacao_atrasada', 'maior_espera_min',
            'tarefas_pendentes', 'cirurgias_atrasadas', 'em_cirurgia', 'reservados_cirurgia', 'destino_indisponivel',
            'ocupacao_projetada_pct', 'altas_previstas_hoje',
        ];

        $setores = [];
        foreach ($entrada['setores'] ?? [] as $s) {
            $limpo = [];
            foreach ($textos as $campo) {
                if (isset($s[$campo])) {
                    $limpo[$campo] = mb_substr(preg_replace('/[^\p{L}\p{N} ºª°.,()&\/\-]/u', '', (string) $s[$campo]), 0, 60);
                }
            }
            foreach ($numeros as $campo) {
                if (! empty($s[$campo])) {
                    $limpo[$campo] = (int) $s[$campo];
                }
            }
            $setores[] = $limpo;
        }

        return [
            'limite_higienizacao_min' => (int) $entrada['limite_higienizacao_min'],
            'janela_cirurgia_h' => (int) $entrada['janela_cirurgia_h'],
            'setores' => $setores,
        ];
    }

    // ------------------------------------------------------------- OpenAI (padrão)

    private function consultarOpenAi(array $entrada): ?array
    {
        try {
            $resposta = Http::withToken(config('services.sair.api_key'))
                ->acceptJson()
                ->timeout(25)
                ->post(config('services.sair.api_url'), [
                    'model' => config('services.sair.model'),
                    'temperature' => 0.2,
                    'max_tokens' => config('services.sair.max_tokens'),
                    // Saída estruturada: a API devolve só o JSON no formato do esquema.
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => 'analise_sair', 'strict' => true, 'schema' => $this->esquemaResposta()],
                    ],
                    'messages' => [
                        ['role' => 'system', 'content' => $this->promptDoSistema()],
                        ['role' => 'user', 'content' => json_encode($entrada, JSON_UNESCAPED_UNICODE)],
                    ],
                ])
                ->throw();

            $entradaTokens = (int) $resposta->json('usage.prompt_tokens', 0);
            $saidaTokens = (int) $resposta->json('usage.completion_tokens', 0);
            Log::info('S.A.I.R.: consulta à OpenAI', [
                'modelo' => $resposta->json('model'),
                'tokens_entrada' => $entradaTokens,
                'tokens_saida' => $saidaTokens,
                'finish_reason' => $resposta->json('choices.0.finish_reason'),
            ]);

            // Resposta cortada ou recusada: segue com as regras locais.
            if ($resposta->json('choices.0.finish_reason') !== 'stop' || $resposta->json('choices.0.message.refusal')) {
                return null;
            }

            $json = json_decode((string) $resposta->json('choices.0.message.content'), true);

            return is_array($json) ? $this->normalizar($json, 'api_real', $entradaTokens + $saidaTokens) : null;
        } catch (\Throwable $e) {
            // Sem rede, token inválido, sem crédito, limite de uso...: o painel continua com as regras locais.
            Log::warning('S.A.I.R.: falha ao consultar a OpenAI, usando simulação local.', [
                'erro' => $e::class . ': ' . $e->getMessage(),
            ]);

            return null;
        }
    }

    // ------------------------------------------------------------- Claude (alternativa)

    private function consultarClaude(array $entrada): ?array
    {
        try {
            $resposta = Http::withHeaders([
                'x-api-key' => (string) config('services.sair.api_key'),
                'anthropic-version' => '2023-06-01',
            ])
                ->acceptJson()
                ->timeout(25)
                ->post(config('services.sair.anthropic_url'), [
                    'model' => config('services.sair.model'),
                    // Sem 'temperature': o Haiku 5.5 a recusa (parâmetro obsoleto neste modelo).
                    'max_tokens' => config('services.sair.max_tokens'),
                    'system' => $this->promptDoSistema() . "\n\nResponda SOMENTE com um objeto JSON válido, sem texto antes ou depois, neste esquema:\n"
                        . json_encode($this->esquemaResposta(), JSON_UNESCAPED_UNICODE),
                    'messages' => [['role' => 'user', 'content' => json_encode($entrada, JSON_UNESCAPED_UNICODE)]],
                ])
                ->throw();

            $entradaTokens = (int) $resposta->json('usage.input_tokens', 0);
            $saidaTokens = (int) $resposta->json('usage.output_tokens', 0);
            Log::info('S.A.I.R.: consulta ao Claude', [
                'modelo' => $resposta->json('model'),
                'tokens_entrada' => $entradaTokens,
                'tokens_saida' => $saidaTokens,
                'stop_reason' => $resposta->json('stop_reason'),
            ]);

            // Recusa ou resposta cortada: segue com as regras locais.
            if ($resposta->json('stop_reason') !== 'end_turn') {
                return null;
            }

            $texto = collect($resposta->json('content', []))->firstWhere('type', 'text')['text'] ?? '';
            $json = $this->extrairJson($texto);

            return $json ? $this->normalizar($json, 'api_real', $entradaTokens + $saidaTokens) : null;
        } catch (\Throwable $e) {
            // Sem rede, chave inválida, sem crédito, limite de uso...: o painel continua com as regras locais.
            Log::warning('S.A.I.R.: falha ao consultar o Claude, usando regras locais.', [
                'erro' => $e::class . ': ' . $e->getMessage(),
            ]);

            return null;
        }
    }

    /** Tolera cerca de markdown (```json) ou texto solto em volta do objeto JSON. */
    private function extrairJson(string $texto): ?array
    {
        $inicio = strpos($texto, '{');
        $fim = strrpos($texto, '}');
        if ($inicio === false || $fim === false || $fim < $inicio) {
            return null;
        }

        $json = json_decode(substr($texto, $inicio, $fim - $inicio + 1), true);

        return is_array($json) ? $json : null;
    }

    /** Formato garantido pela API (saída estruturada): nada de texto fora do JSON. */
    private function esquemaResposta(): array
    {
        $nivel = ['type' => 'string', 'enum' => ['amarelo', 'vermelho']];

        return [
            'type' => 'object',
            'properties' => [
                'status_geral' => ['type' => 'string', 'enum' => ['verde', 'amarelo', 'vermelho']],
                'resumo_curto' => ['type' => 'string'],
                'alertas' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'nivel' => $nivel,
                            'andar' => ['type' => 'string'],
                            'setor' => ['type' => 'string'],
                            'problema' => ['type' => 'string'],
                            'acao_recomendada' => ['type' => 'string'],
                        ],
                        'required' => ['nivel', 'andar', 'setor', 'problema', 'acao_recomendada'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['status_geral', 'resumo_curto', 'alertas'],
            'additionalProperties' => false,
        ];
    }

    private function promptDoSistema(): string
    {
        return <<<'PROMPT'
Você é a S.A.I.R., assistente de operações de um hospital. Recebe, em JSON, indicadores atuais por Andar e Setor
(só setores com movimentação; campo ausente = 0): leitos, ocupados, ocupacao_pct, aguard_higienizacao,
higienizacao_atrasada (leitos esperando limpeza além de limite_higienizacao_min), maior_espera_min (em minutos; valores muito altos são reais: leito parado há dias, cite em horas/dias),
tarefas_pendentes do Kanban e cirurgias_atrasadas. Integração com o Centro Cirúrgico: em_cirurgia (pacientes
que saíram do leito para a cirurgia), reservados_cirurgia (leitos de destino reservados para o pós-operatório
nas próximas janela_cirurgia_h horas), destino_indisponivel (reservas cujo leito de destino já está ocupado, ou
seja, pós-operatório sem leito), ocupacao_projetada_pct (ocupação somando as reservas) e altas_previstas_hoje.
Aponte gargalos atuais E futuros (ex.: ocupação projetada alta, pós-operatório sem leito, higienização
parada com cirurgia chegando), do mais grave ao menos grave. Português do Brasil, frases curtas e objetivas,
com os números. Use os nomes de andar e setor exatamente como recebidos. Não invente dados nem cite pacientes.
resumo_curto: até 60 caracteres. status_geral: o pior nível entre os alertas ("verde" e lista vazia se não houver gargalo).
PROMPT;
    }

    // ----------------------------------------------------- motor de regras local

    private function analisarLocalmente(array $indicadores): array
    {
        $alertas = [];

        foreach ($indicadores['setores'] as $s) {
            $nivel = 'verde';
            $problemas = [];
            $acoes = [];
            $subir = function (string $novo) use (&$nivel) {
                if (self::NIVEIS[$novo] > self::NIVEIS[$nivel]) {
                    $nivel = $novo;
                }
            };

            if ($s['total_leitos'] > 0 && $s['taxa_ocupacao_pct'] >= 75) {
                $subir($s['taxa_ocupacao_pct'] >= 90 ? 'vermelho' : 'amarelo');
                $problemas[] = "{$s['taxa_ocupacao_pct']}% dos leitos ocupados";
                $acoes[] = 'Revisar as altas previstas para abrir vagas';
            }
            if ($s['higienizacao_atrasada'] > 0) {
                $n = $s['higienizacao_atrasada'];
                $subir($n >= 2 ? 'vermelho' : 'amarelo');
                $problemas[] = ($n === 1 ? '1 leito aguardando' : "{$n} leitos aguardando")
                    . ' higienização há mais de ' . self::LIMPEZA_ATRASADA_MIN . ' min';
                $acoes[] = "Priorizar a equipe de limpeza em {$s['setor']} para liberar o giro de leito";
            }
            if ($s['reserva_destino_indisponivel'] > 0) {
                $subir('vermelho');
                $problemas[] = "{$s['reserva_destino_indisponivel']} pós-operatório(s) sem leito de destino disponível";
                $acoes[] = 'Antecipar altas ou escolher outro leito de destino com o Centro Cirúrgico';
            }
            if ($s['total_leitos'] > 0 && $s['ocupacao_projetada_pct'] >= 90 && $s['taxa_ocupacao_pct'] < 90) {
                $subir('amarelo');
                $problemas[] = "ocupação projetada de {$s['ocupacao_projetada_pct']}% com as reservas de cirurgia";
                $acoes[] = 'Preparar leitos e confirmar altas antes da chegada dos pacientes operados';
            }
            if ($s['tarefas_pendentes'] >= 3) {
                $subir($s['tarefas_pendentes'] >= 5 ? 'vermelho' : 'amarelo');
                $problemas[] = "{$s['tarefas_pendentes']} tarefas pendentes no Kanban";
                $acoes[] = 'Redistribuir as tarefas entre a equipe do setor';
            }
            if ($s['cirurgias_atrasadas'] > 0) {
                $subir($s['cirurgias_atrasadas'] >= 2 ? 'vermelho' : 'amarelo');
                $problemas[] = "{$s['cirurgias_atrasadas']} cirurgia(s) atrasada(s)";
                $acoes[] = 'Acionar a equipe cirúrgica e verificar a liberação da sala';
            }

            if ($nivel !== 'verde') {
                $alertas[] = [
                    'nivel' => $nivel,
                    'andar' => $s['andar'],
                    'setor' => $s['setor'],
                    'problema' => ucfirst(implode(' e ', $problemas)) . '.',
                    'acao_recomendada' => implode('. ', array_unique($acoes)) . '.',
                ];
            }
        }

        usort($alertas, fn ($a, $b) => self::NIVEIS[$b['nivel']] <=> self::NIVEIS[$a['nivel']]);

        return $this->normalizar([
            'status_geral' => $alertas[0]['nivel'] ?? 'verde',
            'resumo_curto' => $this->resumo($alertas),
            'alertas' => $alertas,
        ], 'simulacao_local', 0);
    }

    private function resumo(array $alertas): string
    {
        if (! $alertas) {
            return 'Operação normal';
        }

        $primeiro = $alertas[0];

        return $primeiro['nivel'] === 'vermelho'
            ? "Gargalo crítico no {$primeiro['andar']}"
            : "Atenção em {$primeiro['setor']} ({$primeiro['andar']})";
    }

    // ------------------------------------------------------------- saída

    /** Garante o contrato JSON mesmo que a resposta venha com campos faltando ou fora do padrão. */
    private function normalizar(array $dados, string $modo, int $tokens): array
    {
        $nivel = fn ($n) => is_string($n) && array_key_exists($n, self::NIVEIS) ? $n : 'amarelo';

        $alertas = collect($dados['alertas'] ?? [])
            ->filter(fn ($a) => is_array($a))
            ->map(fn (array $a) => [
                'nivel' => $nivel($a['nivel'] ?? null),
                'andar' => (string) ($a['andar'] ?? ''),
                'setor' => (string) ($a['setor'] ?? ''),
                'problema' => (string) ($a['problema'] ?? ''),
                'acao_recomendada' => (string) ($a['acao_recomendada'] ?? ''),
            ])
            ->values()
            ->all();

        return [
            'status_geral' => $nivel($dados['status_geral'] ?? ($alertas[0]['nivel'] ?? 'verde')),
            'resumo_curto' => (string) ($dados['resumo_curto'] ?? ''),
            'alertas' => $alertas,
            'meta' => ['modo' => $modo, 'provedor' => config('services.sair.provider'), 'tokens_utilizados' => $tokens, 'atualizado_em' => now()->format('H:i')],
        ];
    }
}
