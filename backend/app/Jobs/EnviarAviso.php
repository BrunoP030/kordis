<?php

namespace App\Jobs;

use App\Events\NotificacaoRecebida;
use App\Models\User;
use App\Notifications\AvisoOperacional;
use App\Support\SimNao;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Notification;

/**
 * Entrega um aviso aos destinatários. Por padrão roda na própria requisição (NOTIFICACOES_FILA=sync);
 * apontando para "database" ou "sqs", passa a rodar no queue:work sem mudar o código.
 */
class EnviarAviso implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @param  array{perfil?: string, permissao?: string}  $destino */
    public function __construct(
        public readonly array $destino,
        public readonly string $tipo,
        public readonly string $titulo,
        public readonly string $mensagem,
        public readonly string $rota,
        public readonly ?int $autorId = null,
    ) {}

    public function handle(): void
    {
        $usuarios = User::query()
            ->when(isset($this->destino['perfil']), fn ($q) => $q->role($this->destino['perfil']))
            ->when(isset($this->destino['permissao']), fn ($q) => $q->permission($this->destino['permissao']))
            ->where('ativo', SimNao::SIM)
            // Quem fez a ação não precisa ser avisado dela.
            ->when($this->autorId, fn ($q) => $q->whereKeyNot($this->autorId))
            ->get();

        Notification::send($usuarios, new AvisoOperacional($this->tipo, $this->titulo, $this->mensagem, $this->rota));

        foreach ($usuarios as $usuario) {
            try {
                NotificacaoRecebida::dispatch($usuario->id);
            } catch (\Throwable $e) {
                report($e); // WebSocket fora do ar: o sininho se atualiza na próxima consulta.
            }
        }
    }
}
