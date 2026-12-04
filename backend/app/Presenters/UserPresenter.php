<?php

namespace App\Presenters;

use App\Models\User;
use App\Support\SimNao;
use Illuminate\Support\Collection;

class UserPresenter
{
    /** @param Collection<int, User> $usuarios */
    public function paraGrid(Collection $usuarios): array
    {
        return $usuarios->map(fn (User $u) => $this->paraLinha($u))->values()->all();
    }

    public function paraLinha(User $u): array
    {
        return [
            'Id' => $u->id,
            'Nome' => $u->name,
            'Email' => $u->email,
            'Perfil' => $u->roles->first()?->name,
            'FuncionarioId' => $u->funcionario_id,
            'Funcionario' => $u->funcionario?->nome_completo,
            'Cargo' => $u->funcionario?->cargo?->nome,
            'Ativo' => $u->ativo === SimNao::SIM,
        ];
    }
}
