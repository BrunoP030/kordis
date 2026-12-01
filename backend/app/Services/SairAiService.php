<?php

namespace App\Services;

use Anthropic\Client;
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
 * Com o token configurado, envia os indicadores agregados (sem dados de pacientes) para a IA e devolve
 * a análise dela: OpenAI por padrão (SAIR_AI_API_KEY) ou Claude (SAIR_AI_PROVIDER=anthropic). Sem token,
 * desligada ou se a API falhar/recusar, o motor de regras local devolve exatamente a mesma estrutura JSON.
 *
 * Economia de tokens:
 *  - só os setores com alguma movimentação vão para a IA, em JSON compacto e sem campos zerados;
 *  - se o motor local não vê nenhum sinal de alerta, a IA nem é chamada (operação normal custa 0 token);
 *  - a resposta fica em cache enquanto a situação não muda (esperas arredondadas em faixas de 15 min,
 *    para o relógio não invalidar o cache a cada minuto) e há no máximo uma chamada por intervalo;
 *  - saída estruturada (JSON no formato do esquema, sem texto extra) e, no Claude, esforço "low".
 */
class SairAiService
{
    private const NIVEIS = ['verde' => 0, 'amarelo' => 1, 'vermelho' => 2];

    /** Minutos aguardando higienização a partir dos quais o leito conta como "atrasado". */
    private const LIMPEZA_ATRASADA_MIN = 40;

    /** Esperas de higienização vão para a IA arredondadas nesta faixa (minutos). */
    private const FAIXA_ESPERA_MIN = 15;

    private const CHAVE_TRAVA = 'sair.ultima_chamada_api';

    public function analisarGargalosHospitalares(bool $forcar = false): array
    {
        $indicadores = $this->coletarIndicadores();
        $local = $this->analisarLocalmente($indicadores);

        // Operação normal pelas regras: não há o que a IA analisar, então não gasta tokens.
        if (! $this->usaApiReal() || ! $local['alertas']) {
            return $local;
        }

        $entrada = $this->entradaCompacta($indicadores);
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

        $lista = $setores->map(function (Sector $s) use ($leitos, $pendentes, $atrasadas, $agora) {
            $doSetor = $leitos->get($s->id, collect());
            $total = $doSetor->count();
            $ocupados = $doSetor->where('status', 'ocupado')->count();
            $limpeza = $doSetor->where('status', 'limpeza');
            $esperas = $limpeza->map(fn (Bed $b) => (int) $b->updated_at->diffInMinutes($agora, true));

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
            $sinais = $s['leitos_ocupados'] + $s['leitos_aguardando_higienizacao'] + $s['tarefas_pendentes'] + $s['cirurgias_atrasadas'];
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
            ];
            $setores[] = array_filter($item, fn ($v) => $v !== 0 && $v !== '');
        }

        return ['limite_higienizacao_min' => self::LIMPEZA_ATRASADA_MIN, 'setores' => $setores];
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
            $client = new Client(apiKey: config('services.sair.api_key'));

            $resposta = $client->beta->messages->create(
                model: config('services.sair.model'),
                maxTokens: config('services.sair.max_tokens'),
                system: $this->promptDoSistema(),
                messages: [['role' => 'user', 'content' => json_encode($entrada, JSON_UNESCAPED_UNICODE)]],
                outputConfig: [
                    'effort' => config('services.sair.effort'),
                    'format' => ['type' => 'json_schema', 'schema' => $this->esquemaResposta()],
                ],
                // Se o modelo recusar por política, a API tenta outro modelo na mesma chamada.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );

            $tokens = $resposta->usage->inputTokens + $resposta->usage->outputTokens;
            Log::info('S.A.I.R.: consulta ao Claude', [
                'modelo' => $resposta->model,
                'tokens_entrada' => $resposta->usage->inputTokens,
                'tokens_saida' => $resposta->usage->outputTokens,
                'stop_reason' => $resposta->stopReason,
            ]);

            // Recusa ou resposta cortada: segue com as regras locais.
            if ($resposta->stopReason !== 'end_turn') {
                return null;
            }

            foreach ($resposta->content as $bloco) {
                if ($bloco->type === 'text') {
                    $json = json_decode($bloco->text, true);

                    return is_array($json) ? $this->normalizar($json, 'api_real', $tokens) : null;
                }
            }

            return null;
        } catch (\Throwable $e) {
            // Sem rede, chave inválida, sem crédito, limite de uso...: o painel continua com as regras locais.
            Log::warning('S.A.I.R.: falha ao consultar o Claude, usando simulação local.', [
                'erro' => $e::class . ': ' . $e->getMessage(),
            ]);

            return null;
        }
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
higienizacao_atrasada (leitos esperando limpeza além de limite_higienizacao_min), maior_espera_min,
tarefas_pendentes do Kanban e cirurgias_atrasadas.
Aponte gargalos atuais ou iminentes, do mais grave ao menos grave. Português do Brasil, frases curtas e objetivas,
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
