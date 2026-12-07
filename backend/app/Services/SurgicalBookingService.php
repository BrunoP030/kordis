<?php

namespace App\Services;

use App\Events\LeitosAtualizados;
use App\Events\SurgicalBookingUpdated;
use App\Models\Bed;
use App\Models\SurgicalBooking;
use App\Models\SurgicalRoom;
use App\Presenters\SurgicalBookingPresenter;
use App\Support\Identificador;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SurgicalBookingService
{
    /** Status que liberam a sala (cirurgia cancelada não ocupa horário). */
    private const STATUS_LIBERADOS = ['cancelado'];

    public function __construct(
        private readonly SurgicalBookingPresenter $presenter,
        private readonly BedService $leitos,
        private readonly AvisoService $avisos,
    ) {}

    /** Cirurgias do dia (status "atrasado" é calculado na leitura). */
    public function listarPorData(Carbon $data): Collection
    {
        return SurgicalBooking::query()
            ->with(['leito', 'leitoDestino'])
            ->whereDate('inicio_previsto', $data->toDateString())
            ->orderBy('inicio_previsto')
            ->get();
    }

    public function listarSalas(bool $incluirInativas = false): Collection
    {
        return SurgicalRoom::query()
            ->with('especialidade')
            ->when(! $incluirInativas, fn ($q) => $q->ativas())
            ->orderBy('nome')
            ->get();
    }

    public function temConflito(int $salaId, Carbon $inicio, Carbon $fim, ?int $ignorarId = null): bool
    {
        return SurgicalBooking::query()
            ->where('surgical_room_id', $salaId)
            ->whereNotIn('status', self::STATUS_LIBERADOS)
            ->when($ignorarId, fn ($q) => $q->where('id', '!=', $ignorarId))
            ->where('inicio_previsto', '<', $fim)
            ->where('fim_previsto', '>', $inicio)
            ->exists();
    }

    public function criar(array $dados): SurgicalBooking
    {
        $dados['criado_por'] = Auth::id();
        $dados = $this->preencherPaciente($dados);

        $booking = $this->publicar(SurgicalBooking::create($dados)->refresh());
        $this->avisos->cirurgiaAgendada($booking);

        return $booking;
    }

    public function atualizar(SurgicalBooking $booking, array $dados): SurgicalBooking
    {
        $this->exigirStatus($booking, ['agendado'], 'Só é possível editar cirurgias agendadas.');
        $booking->update($this->preencherPaciente($dados));
        $mudou = $booking->wasChanged(); // salvar sem alterar nada não gera aviso

        $booking = $this->publicar($booking->refresh());
        if ($mudou) {
            $this->avisos->cirurgiaAlterada($booking);
        }

        return $booking;
    }

    public function iniciar(SurgicalBooking $booking): SurgicalBooking
    {
        $this->exigirStatus($booking, ['agendado'], 'Só é possível iniciar cirurgias agendadas.');
        $booking->update(['status' => 'em_andamento', 'inicio_real' => now()]);

        return $this->publicar($booking->refresh());
    }

    /** Encerra a cirurgia e coloca a sala em limpeza. */
    public function finalizar(SurgicalBooking $booking): SurgicalBooking
    {
        $this->exigirStatus($booking, ['em_andamento'], 'Só é possível finalizar cirurgias em andamento.');

        DB::transaction(function () use ($booking) {
            $this->transferirPaciente($booking);
            $booking->update(['status' => 'limpeza', 'fim_real' => now()]);
        });

        return $this->publicar($booking->refresh());
    }

    public function liberarSala(SurgicalBooking $booking): SurgicalBooking
    {
        $this->exigirStatus($booking, ['limpeza'], 'A sala não está em limpeza.');
        $booking->update(['status' => 'concluido']);

        return $this->publicar($booking->refresh());
    }

    public function cancelar(SurgicalBooking $booking, string $motivo): SurgicalBooking
    {
        $this->exigirStatus($booking, ['agendado'], 'Só é possível cancelar cirurgias agendadas.');
        $booking->update(['status' => 'cancelado', 'motivo_cancelamento' => $motivo]);

        $booking = $this->publicar($booking->refresh());
        $this->avisos->cirurgiaCancelada($booking);

        return $booking;
    }

    /** Remove o agendamento (só o Administrador) e avisa as telas abertas (Leitos inclusive). */
    public function excluir(SurgicalBooking $booking): void
    {
        $booking->load(['leito', 'leitoDestino']);
        $evento = $this->presenter->paraEvento($booking) + ['Excluida' => true];

        $booking->delete();
        LeitosAtualizados::publicar();

        try {
            SurgicalBookingUpdated::dispatch($evento);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function criarSala(array $dados): SurgicalRoom
    {
        return SurgicalRoom::create($dados)->load('especialidade');
    }

    public function atualizarSala(SurgicalRoom $sala, array $dados): SurgicalRoom
    {
        $sala->update($dados);

        return $sala->refresh()->load('especialidade');
    }

    /** O paciente da cirurgia é o internado no leito de origem; só o identificador reduzido é guardado (LGPD). */
    private function preencherPaciente(array $dados): array
    {
        if (! empty($dados['leito_id'])) {
            $paciente = Bed::with('paciente')->find($dados['leito_id'])?->paciente;
            if ($paciente) {
                $dados['paciente'] = Identificador::paciente($paciente);
            }
        }

        return $dados;
    }

    /**
     * Ao fim da cirurgia, com leito de destino: o paciente passa para ele e o leito de origem vai
     * para higienização (o que abre a tarefa no Kanban). Sem destino, o paciente volta ao mesmo leito.
     */
    private function transferirPaciente(SurgicalBooking $booking): void
    {
        if (! $booking->leito_id || ! $booking->leito_destino_id) {
            return;
        }

        $origem = Bed::lockForUpdate()->find($booking->leito_id);
        $destino = Bed::lockForUpdate()->find($booking->leito_destino_id);

        if (! $origem || ! $destino || $origem->status !== 'ocupado' || ! $origem->paciente_id) {
            return;
        }

        if ($destino->status === 'ocupado') {
            throw ValidationException::withMessages([
                'status' => "O {$destino->codigo} foi ocupado. Libere-o ou altere o leito de destino antes de finalizar.",
            ]);
        }

        $this->leitos->atualizarStatus($destino, 'ocupado', [
            'paciente_id' => $origem->paciente_id,
            'medico_id' => $origem->medico_id,
            'entrada_em' => now(),
            'previsao_alta' => $origem->previsao_alta,
        ]);
        $this->leitos->atualizarStatus($origem, 'limpeza');
    }

    private function exigirStatus(SurgicalBooking $booking, array $permitidos, string $mensagem): void
    {
        if (! in_array($booking->status, $permitidos, true)) {
            throw ValidationException::withMessages(['status' => $mensagem]);
        }
    }

    private function publicar(SurgicalBooking $booking): SurgicalBooking
    {
        // O dado já está salvo: se o servidor de WebSocket estiver fora, só registra o erro
        // (as telas abertas se atualizam no próximo carregamento) em vez de falhar a requisição.
        $booking->load(['leito', 'leitoDestino']);
        LeitosAtualizados::publicar(); // a cirurgia aparece/some nos cards de leito

        try {
            SurgicalBookingUpdated::dispatch($this->presenter->paraEvento($booking));
        } catch (\Throwable $e) {
            report($e);
        }

        return $booking->load(['leito', 'leitoDestino']);
    }
}
