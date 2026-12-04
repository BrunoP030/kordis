<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Presenters\UserPresenter;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/** Cadastro de usuários (login e perfil de acesso), só para quem tem usuarios.gerenciar. */
class UserController extends Controller
{
    public function __construct(
        private readonly UserService $service,
        private readonly UserPresenter $presenter,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json($this->presenter->paraGrid($this->service->listar()));
    }

    /** Perfis de acesso disponíveis para o seletor. */
    public function perfis(): JsonResponse
    {
        return response()->json(Role::orderBy('name')->pluck('name'));
    }

    public function store(UserRequest $request): JsonResponse
    {
        return response()->json($this->presenter->paraLinha($this->service->criar($request->validated())), 201);
    }

    public function update(UserRequest $request, User $user): JsonResponse
    {
        return response()->json($this->presenter->paraLinha($this->service->atualizar($user, $request->validated())));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            throw ValidationException::withMessages(['geral' => 'Você não pode excluir a sua própria conta.']);
        }

        $this->service->excluir($user);

        return response()->json(null, 204);
    }
}
