<?php

namespace App\Services;

use App\Jobs\EnviarAviso;
use App\Models\Bed;
use App\Models\SurgicalBooking;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Quais avisos o sistema dispara e para quem. */
class AvisoService
{
    public function leitoAguardandoLimpeza(Bed $leito): void
    {
        $this->enviar(['perfil' => 'limpeza'], 'limpeza', 'Leito aguardando higienização',
            "{$leito->codigo} precisa de limpeza.", '/painel');
    }

    public function higienizacaoConcluida(Bed $leito): void
    {
        $this->enviar(['perfil' => 'enfermeiro'], 'liberado', 'Higienização concluída',
            "{$leito->codigo} está liberado.", '/leitos');
    }

    public function cirurgiaAgendada(SurgicalBooking $cirurgia): void
    {
        $this->cirurgia($cirurgia, 'Cirurgia agendada');
    }

    public function cirurgiaAlterada(SurgicalBooking $cirurgia): void
    {
        $this->cirurgia($cirurgia, 'Cirurgia alterada');
    }

    public function cirurgiaCancelada(SurgicalBooking $cirurgia): void
    {
        $this->cirurgia($cirurgia, 'Cirurgia cancelada');
    }

    /** Só procedimento, horário e sala: sem paciente nem motivo (texto livre). */
    private function cirurgia(SurgicalBooking $cirurgia, string $titulo): void
    {
        $quando = $cirurgia->inicio_previsto->format('d/m \à\s H:i');
        $sala = $cirurgia->room?->nome;

        $this->enviar(['permissao' => 'centro-cirurgico.gerenciar'], 'cirurgia', $titulo,
            "{$cirurgia->procedimento} em {$quando}" . ($sala ? ", {$sala}." : '.'), '/centro-cirurgico');
    }

    private function enviar(array $destino, string $tipo, string $titulo, string $mensagem, string $rota): void
    {
        $autorId = Auth::id();

        // Depois do commit, e sem deixar uma falha no aviso derrubar a ação que o gerou.
        DB::afterCommit(function () use ($destino, $tipo, $titulo, $mensagem, $rota, $autorId) {
            try {
                EnviarAviso::dispatch($destino, $tipo, $titulo, $mensagem, $rota, $autorId)
                    ->onConnection(config('services.notificacoes.fila'));
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
