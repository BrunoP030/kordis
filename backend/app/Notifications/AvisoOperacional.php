<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** Aviso do sininho. Não deve receber dados de paciente no título nem na mensagem (LGPD). */
class AvisoOperacional extends Notification
{
    public function __construct(
        private readonly string $tipo,
        private readonly string $titulo,
        private readonly string $mensagem,
        private readonly string $rota,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'tipo' => $this->tipo,
            'titulo' => $this->titulo,
            'mensagem' => $this->mensagem,
            'rota' => $this->rota,
        ];
    }
}
