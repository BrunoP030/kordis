<?php

namespace App\Http\Middleware;

use App\Support\SimNao;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Usuário inativado enquanto estava logado perde o acesso na próxima requisição. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && $usuario->ativo !== SimNao::SIM) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }

            return response()->json(['message' => 'Usuário inativo.'], 401);
        }

        return $next($request);
    }
}
