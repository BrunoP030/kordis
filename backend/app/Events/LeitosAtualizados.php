<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * Aviso leve de que algo mudou nos leitos (status, paciente, cirurgia ligada). Não leva dados de paciente:
 * as telas abertas só recarregam a lista pelo endpoint autenticado (LGPD).
 */
class LeitosAtualizados implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function broadcastOn(): array
    {
        return [new PrivateChannel('leitos')];
    }

    public function broadcastAs(): string
    {
        return 'leitos.atualizados';
    }

    /** Dispara depois do commit (a tela recarrega e já enxerga o dado novo); falha de WebSocket não derruba a requisição. */
    public static function publicar(): void
    {
        DB::afterCommit(function () {
            try {
                static::dispatch();
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }
}
