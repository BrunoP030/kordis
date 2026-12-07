<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Só avisa o sininho do usuário de que há algo novo; o conteúdo é lido pelo endpoint autenticado. */
class NotificacaoRecebida implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(private readonly int $usuarioId) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel("App.Models.User.{$this->usuarioId}")];
    }

    public function broadcastAs(): string
    {
        return 'notificacao.recebida';
    }
}
