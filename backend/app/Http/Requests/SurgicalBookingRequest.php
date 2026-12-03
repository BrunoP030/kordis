<?php

namespace App\Http\Requests;

use App\Models\Bed;
use App\Models\SurgicalBooking;
use App\Models\SurgicalRoom;
use App\Services\SurgicalBookingService;
use App\Support\SimNao;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SurgicalBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'surgical_room_id' => ['required', 'integer', Rule::exists(SurgicalRoom::class, 'id')->where('status', SimNao::SIM)],
            'procedimento' => ['required', 'string', 'max:255'],
            'cirurgiao' => ['required', 'string', 'max:255'],
            // Com leito de origem, o identificador do paciente vem da internação (o serviço preenche).
            'paciente' => ['required_without:leito_id', 'nullable', 'string', 'max:30'],
            'leito_id' => ['nullable', 'integer', Rule::exists(Bed::class, 'id')],
            'leito_destino_id' => ['nullable', 'integer', 'different:leito_id', Rule::exists(Bed::class, 'id')],
            'inicio_previsto' => ['required', 'date'],
            'fim_previsto' => ['required', 'date', 'after:inicio_previsto'],
            'tipo' => ['required', Rule::in(SurgicalBooking::TIPOS)],
            'porte' => ['nullable', Rule::in(SurgicalBooking::PORTES)],
            'anestesia' => ['nullable', Rule::in(SurgicalBooking::ANESTESIAS)],
            'anestesista' => ['nullable', 'string', 'max:255'],
            'equipe_apoio' => ['nullable', 'string', 'max:1000'],
            'equipamentos' => ['nullable', 'string', 'max:1000'],
            'reserva_uti' => ['boolean'],
            'reserva_sangue' => ['boolean'],
            'observacoes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $origem = $this->filled('leito_id') ? Bed::find($this->input('leito_id')) : null;
            if ($origem && ($origem->status !== 'ocupado' || ! $origem->paciente_id)) {
                $validator->errors()->add('leito_id', "O {$origem->codigo} não tem paciente internado.");
            }

            $destino = $this->filled('leito_destino_id') ? Bed::find($this->input('leito_destino_id')) : null;
            if ($destino && $destino->status === 'ocupado') {
                $validator->errors()->add('leito_destino_id', "O {$destino->codigo} está ocupado. Escolha um leito vago ou em higienização.");
            }

            $conflito = app(SurgicalBookingService::class)->temConflito(
                (int) $this->input('surgical_room_id'),
                Carbon::parse($this->input('inicio_previsto')),
                Carbon::parse($this->input('fim_previsto')),
                $this->route('surgicalBooking')?->id,
            );

            if ($conflito) {
                $validator->errors()->add('inicio_previsto', 'Já existe uma cirurgia nesta sala neste horário.');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'surgical_room_id.required' => 'Selecione a sala.',
            'surgical_room_id.exists' => 'Sala inválida ou inativa.',
            'procedimento.required' => 'Informe o procedimento.',
            'cirurgiao.required' => 'Informe o cirurgião.',
            'paciente.required_without' => 'Informe o paciente ou selecione o leito de origem.',
            'leito_destino_id.different' => 'O leito de destino deve ser diferente do leito de origem.',
            'paciente.required' => 'Informe as iniciais ou o nº do prontuário do paciente.',
            'paciente.max' => 'Use apenas iniciais ou nº do prontuário (máx. 30 caracteres).',
            'inicio_previsto.required' => 'Informe o horário de início.',
            'fim_previsto.required' => 'Informe o horário de fim.',
            'fim_previsto.after' => 'O fim deve ser depois do início.',
            'tipo.required' => 'Selecione o caráter da cirurgia.',
            'tipo.in' => 'Caráter inválido.',
        ];
    }
}
