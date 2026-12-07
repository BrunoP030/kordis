<?php

namespace App\Http\Middleware;

use App\Models\Patient;
use App\Services\AuditoriaService;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Audita o acesso a uma rota depois que ela responde com sucesso.
 *
 * Uso: ->middleware('auditar:paciente,patient')
 *   1º parâmetro: recurso registrado (paciente, prontuario, usuario...)
 *   2º parâmetro (opcional): nome do parâmetro da rota que identifica o registro.
 * A ação vem do método HTTP: GET = visualizou, POST = criou, PUT/PATCH = alterou, DELETE = excluiu.
 *
 * Gravações de pacientes e prontuários são auditadas pelos observers (que sabem quais campos mudaram);
 * este middleware cobre as visualizações e as rotas sem observer (ex.: usuários).
 */
class Auditar
{
    private const ACOES = [
        'GET' => 'visualizou',
        'POST' => 'criou',
        'PUT' => 'alterou',
        'PATCH' => 'alterou',
        'DELETE' => 'excluiu',
    ];

    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function handle(Request $request, Closure $next, string $recurso, ?string $parametro = null): Response
    {
        $response = $next($request);

        if (! $response->isSuccessful()) {
            return $response;
        }

        $valor = $parametro ? $request->route($parametro) : null;
        $id = $valor instanceof Model ? $valor->getKey() : $valor;
        $pacienteId = $valor instanceof Patient ? $valor->getKey() : null;

        // Ex.: histórico de prontuários de um paciente: o registro auditado é o paciente, não um prontuário.
        $recursoId = $valor instanceof Patient && $recurso !== 'paciente' ? null : $id;

        // Criação: o id só existe na resposta.
        if ($recursoId === null && $request->isMethod('POST')) {
            $recursoId = data_get(json_decode((string) $response->getContent(), true), 'Id');
        }

        // Só os nomes dos campos enviados, nunca os valores (senha, por exemplo).
        $campos = $request->isMethod('GET') ? [] : array_keys($request->except(['_token']));
        $detalhes = $campos ? ['campos_enviados' => $campos] : [];

        $this->auditoria->registrar(
            self::ACOES[$request->method()] ?? strtolower($request->method()),
            $recurso,
            $recursoId,
            $pacienteId,
            $detalhes,
        );

        return $response;
    }
}
