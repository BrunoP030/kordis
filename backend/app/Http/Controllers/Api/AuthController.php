<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const TENTATIVAS_POR_CONTA = 5;
    private const TENTATIVAS_POR_IP = 20;
    private const BLOQUEIO_SEGUNDOS = 60;

    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function login(Request $request): JsonResponse
    {
        $credenciais = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $email = Str::lower($credenciais['email']);

        // Dois contadores de erros: um por conta (e-mail + IP) e um por IP, que pega quem testa vários e-mails.
        $chaveConta = 'login:' . Str::lower($credenciais['email']) . '|' . $request->ip();
        $chaveIp = 'login-ip:' . $request->ip();

        foreach ([$chaveConta => self::TENTATIVAS_POR_CONTA, $chaveIp => self::TENTATIVAS_POR_IP] as $chave => $maximo) {
            if (RateLimiter::tooManyAttempts($chave, $maximo)) {
                $segundos = RateLimiter::availableIn($chave);
                $this->auditoria->registrar('login_bloqueado', 'autenticacao', $this->contaDoEmail($email), detalhes: ['email' => $email]);

                return response()->json(
                    ['message' => "Muitas tentativas de login. Aguarde {$segundos} segundos e tente de novo."],
                    429,
                    ['Retry-After' => $segundos],
                );
            }
        }

        if (! Auth::attempt($credenciais + ['ativo' => 1], remember: true)) {
            RateLimiter::hit($chaveConta, self::BLOQUEIO_SEGUNDOS);
            RateLimiter::hit($chaveIp, self::BLOQUEIO_SEGUNDOS);
            $this->auditoria->registrar('login_falhou', 'autenticacao', $this->contaDoEmail($email), detalhes: ['email' => $email]);

            throw ValidationException::withMessages(['email' => 'Credenciais inválidas.']);
        }

        // Quem acertou a senha não carrega os erros anteriores. O contador do IP continua valendo.
        RateLimiter::clear($chaveConta);

        $request->session()->regenerate();
        $this->auditoria->registrar('login', 'autenticacao', Auth::id(), usuario: Auth::user());

        return response()->json([
            'usuario' => Auth::user()->only('id', 'name', 'email'),
            ...Auth::user()->permissoesParaFrontend(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auditoria->registrar('logout', 'autenticacao', $request->user()->id, usuario: $request->user());

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['mensagem' => 'Sessão encerrada.']);
    }

    /** Id da conta que alguém tentou acessar (para a auditoria), ou null se o e-mail não existe. */
    private function contaDoEmail(string $email): ?int
    {
        return User::whereRaw('lower(email) = ?', [$email])->value('id');
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'usuario' => $request->user()->only('id', 'name', 'email'),
            ...$request->user()->permissoesParaFrontend(),
        ]);
    }
}
