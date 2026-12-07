<?php

namespace App\Services;

use App\Events\LeitosAtualizados;
use App\Models\Bed;
use App\Models\SurgicalBooking;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BedService
{
    public function __construct(private readonly NursingTaskService $tarefas) {}

    public function listar(): Collection
    {
        $leitos = Bed::query()
            ->with(['responsavel', 'paciente', 'medico', 'sector.floor'])
            ->orderByRaw("case status when 'ocupado' then 1 when 'limpeza' then 2 else 3 end")
            ->orderBy('codigo')
            ->get();

        return $this->anexarCirurgias($leitos);
    }

    /**
     * Cruza os leitos com a agenda do Centro Cirúrgico: leito de origem (paciente em cirurgia) e
     * leito de destino (reservado para o pós-operatório). Só cirurgias que ainda não terminaram.
     */
    private function anexarCirurgias(Collection $leitos): Collection
    {
        $ids = $leitos->pluck('id');

        $cirurgias = SurgicalBooking::query()
            ->with(['room', 'leito', 'leitoDestino'])
            ->whereIn('status', ['agendado', 'em_andamento'])
            ->where(fn ($q) => $q->whereIn('leito_id', $ids)->orWhereIn('leito_destino_id', $ids))
            ->orderByRaw("case status when 'em_andamento' then 0 else 1 end")
            ->orderBy('inicio_previsto')
            ->get();

        foreach ($leitos as $leito) {
            $leito->setAttribute('cirurgia_info', null);
        }

        $porLeito = $leitos->keyBy('id');
        foreach ($cirurgias as $c) {
            foreach ([['leito_id', 'origem', 'leitoDestino'], ['leito_destino_id', 'destino', 'leito']] as [$coluna, $papel, $outro]) {
                $leito = $porLeito->get($c->{$coluna});
                if ($leito && $leito->cirurgia_info === null) {
                    $leito->setAttribute('cirurgia_info', [
                        'Id' => $c->id,
                        'Papel' => $papel,
                        'Estado' => $c->status_efetivo,
                        'Sala' => $c->room?->nome,
                        'Inicio' => $c->inicio_previsto->toIso8601String(),
                        'Fim' => $c->fim_previsto->toIso8601String(),
                        'OutroLeito' => $c->{$outro}?->codigo,
                    ]);
                }
            }
        }

        return $leitos;
    }

    public function atualizarStatus(Bed $leito, string $novoStatus, array $dadosExtras = []): Bed
    {
        $dados = match ($novoStatus) {
            'ocupado' => [
                'paciente_id' => $dadosExtras['paciente_id'],
                'medico_id' => $dadosExtras['medico_id'] ?? null,
                'entrada_em' => $dadosExtras['entrada_em'],
                'previsao_alta' => $dadosExtras['previsao_alta'] ?? null,
                'responsavel_id' => null,
            ],
            // Aguardando higienização: o responsável é quem registrou a mudança.
            'limpeza' => [
                'paciente_id' => null,
                'medico_id' => null,
                'entrada_em' => null,
                'previsao_alta' => null,
                'responsavel_id' => Auth::id(),
            ],
            default => [
                'paciente_id' => null,
                'medico_id' => null,
                'entrada_em' => null,
                'previsao_alta' => null,
                'responsavel_id' => null,
            ],
        };

        $statusAnterior = $leito->status;

        DB::transaction(fn () => $leito->update($dados + ['status' => $novoStatus]));

        // Interligação com o Kanban (o broadcast só acontece depois do commit).
        if ($novoStatus === 'limpeza' && $statusAnterior !== 'limpeza') {
            $this->tarefas->abrirHigienizacao($leito);
        } elseif ($statusAnterior === 'limpeza' && $novoStatus !== 'limpeza') {
            $this->tarefas->concluirHigienizacao($leito);
        }

        LeitosAtualizados::publicar();

        // Liberado direto pela tela de Leitos: a higienização também terminou.
        if ($statusAnterior === 'limpeza' && $novoStatus === 'disponivel') {
            app(AvisoService::class)->higienizacaoConcluida($leito);
        }

        $leito->refresh()->load(['responsavel', 'paciente', 'medico', 'sector.floor']);

        return $this->anexarCirurgias(new Collection([$leito]))->first();
    }
}
