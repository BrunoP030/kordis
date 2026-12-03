<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bed;
use App\Models\NursingTask;
use App\Models\Prioridade;
use App\Models\SurgicalBooking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tela de Início: próximos compromissos (conforme as permissões do perfil) e ocupação geral de leitos.
 * A análise da S.A.I.R. tem endpoint próprio (/api/sair/status).
 */
class InicioController extends Controller
{
    private const LIMITE_COMPROMISSOS = 5;

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'Compromissos' => $this->compromissos($request),
            'Ocupacao' => $this->ocupacao(),
        ]);
    }

    /** Próximas cirurgias (quem vê o centro cirúrgico) e atividades críticas pendentes (quem vê o Painel). */
    private function compromissos(Request $request): array
    {
        $usuario = $request->user();
        $itens = collect();

        if ($usuario->can('centro-cirurgico.visualizar')) {
            SurgicalBooking::query()
                ->with('room:id,nome')
                ->whereIn('status', ['agendado', 'em_andamento'])
                ->where('fim_previsto', '>=', now())
                ->orderBy('inicio_previsto')
                ->limit(self::LIMITE_COMPROMISSOS)
                ->get()
                ->each(fn (SurgicalBooking $c) => $itens->push([
                    'Tipo' => 'cirurgia',
                    'Quando' => $this->quando($c->inicio_previsto),
                    'Ordem' => $c->inicio_previsto->timestamp,
                    // LGPD: sem dados do paciente.
                    'Texto' => "{$c->procedimento} — {$c->room?->nome}",
                    'Situacao' => $c->status_efetivo,
                    'Rota' => 'centro-cirurgico.painel',
                ]));
        }

        if ($usuario->can('dashboard.visualizar')) {
            NursingTask::query()
                ->with(['prioridade', 'leito'])
                ->where('status', 'a_fazer')
                ->whereHas('prioridade', fn ($q) => $q->whereIn('nome', [Prioridade::CRITICA, Prioridade::ALTA]))
                ->when($usuario->apenasLimpeza(), fn ($q) => $q->higienizacao())
                ->orderBy('created_at')
                ->limit(self::LIMITE_COMPROMISSOS)
                ->get()
                ->each(fn (NursingTask $t) => $itens->push([
                    'Tipo' => 'tarefa',
                    'Quando' => $t->prioridade->nome,
                    // Atividades pendentes vêm depois das cirurgias do dia.
                    'Ordem' => PHP_INT_MAX - 1,
                    // Acrescenta o leito só se o título ainda não o menciona.
                    'Texto' => $t->titulo . ($t->leito && ! str_contains($t->titulo, $t->leito->codigo) ? " · {$t->leito->codigo}" : ''),
                    'Situacao' => $t->prioridade->nome === Prioridade::CRITICA ? 'critica' : 'alta',
                    'Rota' => 'dashboard',
                ]));
        }

        return $itens->sortBy('Ordem')->take(self::LIMITE_COMPROMISSOS)
            ->map(fn (array $i) => collect($i)->except('Ordem')->all())
            ->values()->all();
    }

    /** "08:30" hoje; "amanhã 08:30"; "03/12 08:30" nos outros dias. */
    private function quando($data): string
    {
        if ($data->isToday()) {
            return $data->format('H:i');
        }

        return ($data->isTomorrow() ? 'amanhã' : $data->format('d/m')) . ' ' . $data->format('H:i');
    }

    private function ocupacao(): array
    {
        $porStatus = Bed::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $total = (int) $porStatus->sum();
        $ocupados = (int) ($porStatus['ocupado'] ?? 0);
        $pct = $total ? (int) round($ocupados / $total * 100) : 0;

        [$situacao, $rotulo] = match (true) {
            $pct >= 90 => ['critica', 'Crítica'],
            $pct >= 75 => ['atencao', 'Atenção'],
            default => ['estavel', 'Estável'],
        };

        return [
            'Ocupados' => $ocupados,
            'Total' => $total,
            'Percentual' => $pct,
            'Vagos' => (int) ($porStatus['disponivel'] ?? 0),
            'EmLimpeza' => (int) ($porStatus['limpeza'] ?? 0),
            'Situacao' => $situacao,
            'SituacaoRotulo' => $rotulo,
        ];
    }
}
