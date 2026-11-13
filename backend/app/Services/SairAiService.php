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
 * Com chave de API configurada, envia os indicadores agregados (sem dados de pacientes) para o
 * LLM e devolve a análise dele. Sem chave, desligada ou se a API falhar, o motor de regras local
 * devolve exatamente a mesma estrutura JSON.
 */
class SairAiService
{
    private const NIVEIS = ['verde' => 0, 'amarelo' => 1, 'vermelho' => 2];

    /** Minutos aguardando higienização a partir dos quais o leito conta como "atrasado". */
    private const LIMPEZA_ATRASADA_MIN = 40;

    public function analisarGargalosHospitalares(bool $forcar = false): array
    {
        $indicadores = $this->coletarIndicadores();

        if ($this->usaApiReal()) {
            $chave = 'sair.analise.' . md5(json_encode($indicadores['setores']));
            $ttl = (int) config('services.sair.cache_ttl');

            if (! $forcar && $ttl > 0 && ($emCache = Cache::get($chave))) {
                return $emCache;
            }

            if ($analise = $this->consultarApi($indicadores)) {
                if ($ttl > 0) {
                    Cache::put($chave, $analise, $ttl);
                }

                return $analise;
            }
        }

        return $this->analisarLocalmente($indicadores);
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

    // ------------------------------------------------------------- API real

    private function consultarApi(array $indicadores): ?array
    {
        if (config('services.sair.provider') !== 'openai') {
            Log::warning('S.A.I.R.: provedor "' . config('services.sair.provider') . '" ainda não suportado; usando simulação local.');

            return null;
        }

        try {
            $resposta = Http::withToken(config('services.sair.api_key'))
                ->acceptJson()
                ->timeout(25)
                ->post(config('services.sair.api_url'), [
                    'model' => config('services.sair.model'),
                    'temperature' => 0.2,
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        ['role' => 'system', 'content' => $this->promptDoSistema()],
                        ['role' => 'user', 'content' => json_encode($indicadores, JSON_UNESCAPED_UNICODE)],
                    ],
                ])
                ->throw();

            $uso = $resposta->json('usage') ?? [];
            $prompt = (int) ($uso['prompt_tokens'] ?? 0);
            $completion = (int) ($uso['completion_tokens'] ?? 0);
            Log::info('S.A.I.R.: consumo de tokens', [
                'modelo' => config('services.sair.model'),
                'prompt_tokens' => $prompt,
                'completion_tokens' => $completion,
            ]);

            $json = json_decode((string) $resposta->json('choices.0.message.content'), true);

            return is_array($json) ? $this->normalizar($json, 'api_real', $prompt + $completion) : null;
        } catch (\Throwable $e) {
            // Sem rede, chave inválida, cota esgotada...: o painel continua funcionando com as regras locais.
            Log::warning('S.A.I.R.: falha na API de IA, usando simulação local.', ['erro' => $e->getMessage()]);

            return null;
        }
    }

    private function promptDoSistema(): string
    {
        return <<<'PROMPT'
Você é a S.A.I.R., assistente de operações de um hospital. Receberá um JSON com indicadores por Andar e Setor
(ocupação de leitos, leitos aguardando higienização e há quantos minutos, tarefas pendentes no Kanban e cirurgias atrasadas).
Identifique gargalos operacionais atuais ou iminentes. Responda ESTRITAMENTE com um único objeto JSON, sem texto fora dele
e sem markdown, neste formato:
{
  "status_geral": "verde" | "amarelo" | "vermelho",
  "resumo_curto": "frase curta (até 60 caracteres)",
  "alertas": [
    { "nivel": "amarelo" | "vermelho", "andar": "nome do andar exatamente como recebido", "setor": "nome do setor exatamente como recebido",
      "problema": "diagnóstico objetivo com números", "acao_recomendada": "ação imediata e prática" }
  ]
}
Regras: use "verde" e "alertas": [] quando não houver gargalo; ordene os alertas do mais grave ao menos grave;
status_geral é o pior nível entre os alertas; não invente dados; não cite pacientes.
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

    /** Garante o contrato JSON mesmo que o LLM devolva campos faltando ou fora do padrão. */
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
            'meta' => ['modo' => $modo, 'tokens_utilizados' => $tokens, 'atualizado_em' => now()->format('H:i')],
        ];
    }
}
