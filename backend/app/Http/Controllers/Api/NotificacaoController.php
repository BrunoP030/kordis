<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sininho: cada usuário lê e marca apenas as próprias notificações. */
class NotificacaoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $usuario = $request->user();

        return response()->json([
            'NaoLidas' => $usuario->unreadNotifications()->count(),
            'Itens' => $usuario->notifications()->limit(20)->get()->map(fn ($n) => [
                'Id' => $n->id,
                'Tipo' => $n->data['tipo'] ?? null,
                'Titulo' => $n->data['titulo'] ?? '',
                'Mensagem' => $n->data['mensagem'] ?? '',
                'Rota' => $n->data['rota'] ?? null,
                'Lida' => $n->read_at !== null,
                'CriadaEm' => $n->created_at->toIso8601String(),
            ]),
        ]);
    }

    public function marcarLida(Request $request, string $id): JsonResponse
    {
        $request->user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return response()->json(['mensagem' => 'Notificação lida.']);
    }

    public function marcarTodas(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['mensagem' => 'Todas lidas.']);
    }
}
