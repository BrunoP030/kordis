<?php

namespace App\Http\Requests;

use App\Models\Funcionario;
use App\Support\SimNao;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $usuario = $this->route('user');
        $criando = $usuario === null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($usuario?->id)],
            // Na edição a senha só é trocada quando enviada.
            'password' => [$criando ? 'required' : 'nullable', 'string', 'min:8', 'max:72'],
            'perfil' => ['required', 'string', Rule::exists(Role::class, 'name')],
            'funcionario_id' => [
                'nullable', 'integer',
                Rule::exists(Funcionario::class, 'id')->whereNull('deleted_at'),
                Rule::unique('users', 'funcionario_id')->whereNull('deleted_at')->ignore($usuario?->id),
            ],
            'ativo' => ['sometimes', Rule::in([SimNao::NAO, SimNao::SIM])],
        ];
    }

    /** Proteções para não trancar o próprio sistema. */
    public function after(): array
    {
        return [function (Validator $validator) {
            $usuario = $this->route('user');
            if (! $usuario || $usuario->id !== $this->user()->id) {
                return;
            }
            if ($this->has('ativo') && (int) $this->input('ativo') === SimNao::NAO) {
                $validator->errors()->add('ativo', 'Você não pode inativar a sua própria conta.');
            }
            if ($usuario->hasRole('Administrador') && $this->input('perfil') !== 'Administrador') {
                $validator->errors()->add('perfil', 'Você não pode remover o seu próprio perfil de Administrador.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do usuário.',
            'email.required' => 'Informe o e-mail.',
            'email.email' => 'E-mail inválido.',
            'email.unique' => 'Já existe um usuário com este e-mail.',
            'password.required' => 'Informe uma senha para o novo usuário.',
            'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'perfil.required' => 'Selecione o perfil de acesso.',
            'perfil.exists' => 'Perfil inválido.',
            'funcionario_id.exists' => 'Funcionário não encontrado.',
            'funcionario_id.unique' => 'Este funcionário já tem um usuário.',
        ];
    }
}
