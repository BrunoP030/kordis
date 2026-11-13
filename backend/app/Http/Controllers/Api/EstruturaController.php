<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CadastroService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * CRUD de /floors, /sectors e /beds. O recurso vem do default da rota (ver routes/api.php);
 * é lido por nome porque o Laravel entrega os parâmetros da rota por posição.
 */
class EstruturaController extends Controller
{
    public function __construct(private readonly CadastroService $service) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->service->listar($this->recurso($request)));
    }

    public function store(Request $request): JsonResponse
    {
        return response()->json($this->service->criar($this->recurso($request), $request->all()), 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return response()->json($this->service->atualizar($this->recurso($request), $id, $request->all()));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->service->excluir($this->recurso($request), $id);

        return response()->json(null, 204);
    }

    private function recurso(Request $request): string
    {
        return (string) $request->route('recurso');
    }
}
