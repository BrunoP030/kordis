<?php

namespace App\Http\Requests;

use App\Models\Bed;
use App\Models\Categoria;
use App\Models\Funcionario;
use App\Models\NursingTask;
use App\Models\Patient;
use App\Models\Prioridade;
use App\Support\SimNao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class NursingTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'titulo' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string', 'max:1000'],
            'status' => ['sometimes', Rule::in(NursingTask::STATUS)],
            'prioridade_id' => ['required', 'integer', Rule::exists(Prioridade::class, 'id')],
            'categoria_id' => ['required', 'integer', Rule::exists(Categoria::class, 'id')],
            'paciente_id' => ['nullable', 'integer', Rule::exists(Patient::class, 'id')->whereNull('deleted_at')],
            'leito_id' => ['nullable', 'integer', Rule::exists(Bed::class, 'id')],
            'responsavel_id' => ['nullable', 'integer', $this->regraResponsavel()],
        ];
    }

    /**
     * Responsável: funcionário ativo (1 = Sim) e não excluído. Na edição, manter o responsável que a
     * atividade já tinha é aceito mesmo que ele tenha sido inativado depois.
     */
    private function regraResponsavel()
    {
        $regra = Rule::exists(Funcionario::class, 'id')->whereNull('deleted_at');
        $atual = $this->route('nursingTask')?->responsavel_id;

        if ($atual === null || (int) $this->input('responsavel_id') !== (int) $atual) {
            $regra->where('ativo', SimNao::SIM);
        }

        return $regra;
    }

    public function messages(): array
    {
        return [
            'titulo.required' => 'Informe o título da tarefa.',
            'status.in' => 'Status inválido.',
            'prioridade_id.required' => 'Selecione a prioridade.',
            'prioridade_id.exists' => 'Prioridade inválida.',
            'categoria_id.required' => 'Selecione a categoria.',
            'categoria_id.exists' => 'Categoria inválida.',
            'paciente_id.exists' => 'Paciente não encontrado.',
            'leito_id.exists' => 'Leito não encontrado.',
            'responsavel_id.exists' => 'Selecione um funcionário ativo como responsável.',
        ];
    }
}
