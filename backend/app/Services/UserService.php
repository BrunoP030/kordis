<?php

namespace App\Services;

use App\Models\User;
use App\Support\SimNao;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserService
{
    public function listar(): Collection
    {
        return User::query()->with(['funcionario.cargo', 'roles'])->orderBy('name')->get();
    }

    public function criar(array $dados): User
    {
        return DB::transaction(function () use ($dados) {
            $usuario = User::create([
                'name' => $dados['name'],
                'email' => $dados['email'],
                'password' => $dados['password'],
                'funcionario_id' => $dados['funcionario_id'] ?? null,
                'ativo' => $dados['ativo'] ?? SimNao::SIM,
            ]);
            $usuario->syncRoles([$dados['perfil']]);

            return $usuario->load(['funcionario.cargo', 'roles']);
        });
    }

    public function atualizar(User $usuario, array $dados): User
    {
        return DB::transaction(function () use ($usuario, $dados) {
            $this->exigirOutroAdministradorAtivo($usuario, $dados);

            $campos = [
                'name' => $dados['name'],
                'email' => $dados['email'],
                'funcionario_id' => $dados['funcionario_id'] ?? null,
            ] + (array_key_exists('ativo', $dados) ? ['ativo' => $dados['ativo']] : [])
              + (filled($dados['password'] ?? null) ? ['password' => $dados['password']] : []);

            $usuario->update($campos);
            $usuario->syncRoles([$dados['perfil']]);

            return $usuario->refresh()->load(['funcionario.cargo', 'roles']);
        });
    }

    public function excluir(User $usuario): void
    {
        $this->exigirOutroAdministradorAtivo($usuario, ['perfil' => null, 'ativo' => SimNao::NAO]);
        $usuario->delete();
        // Sessões abertas do usuário excluído deixam de valer.
        DB::table('sessions')->where('user_id', $usuario->id)->delete();
    }

    /** O sistema nunca fica sem um Administrador ativo. */
    private function exigirOutroAdministradorAtivo(User $usuario, array $dados): void
    {
        if (! $usuario->hasRole('Administrador')) {
            return;
        }

        $continuaAdmin = ($dados['perfil'] ?? null) === 'Administrador'
            && (int) ($dados['ativo'] ?? $usuario->ativo) === SimNao::SIM;
        if ($continuaAdmin) {
            return;
        }

        $outros = User::role('Administrador')->where('ativo', SimNao::SIM)->where('id', '!=', $usuario->id)->count();
        if ($outros === 0) {
            throw ValidationException::withMessages(['perfil' => 'O sistema precisa de pelo menos um Administrador ativo.']);
        }
    }
}
