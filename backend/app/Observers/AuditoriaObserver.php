<?php

namespace App\Observers;

use App\Models\ClinicalRecord;
use App\Models\PacienteAlergia;
use App\Models\Patient;
use App\Services\AuditoriaService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Audita criação, alteração e exclusão de dados de saúde, venha de onde vier
 * (tela de Pacientes, Prontuários ou Cadastro).
 *
 * Só registra ações de um usuário logado: seeders e comandos de manutenção não entram.
 * Em alterações guarda apenas os NOMES dos campos que mudaram, nunca os valores.
 */
class AuditoriaObserver
{
    /** Campos de controle que não interessam à auditoria. */
    private const IGNORADOS = ['created_at', 'updated_at', 'deleted_at'];

    public function __construct(private readonly AuditoriaService $auditoria) {}

    public function created(Model $modelo): void
    {
        $this->registrar('criou', $modelo);
    }

    public function updated(Model $modelo): void
    {
        $campos = array_values(array_diff(array_keys($modelo->getChanges()), self::IGNORADOS));

        if ($campos) {
            $this->registrar('alterou', $modelo, ['campos' => $campos]);
        }
    }

    public function deleted(Model $modelo): void
    {
        $definitiva = ! method_exists($modelo, 'isForceDeleting') || $modelo->isForceDeleting();

        $this->registrar('excluiu', $modelo, ['exclusao' => $definitiva ? 'definitiva' : 'logica']);
    }

    public function restored(Model $modelo): void
    {
        $this->registrar('restaurou', $modelo);
    }

    private function registrar(string $acao, Model $modelo, array $detalhes = []): void
    {
        if (! Auth::check()) {
            return;
        }

        [$recurso, $pacienteId] = match (true) {
            $modelo instanceof Patient => ['paciente', $modelo->getKey()],
            $modelo instanceof ClinicalRecord => ['prontuario', $modelo->paciente_id],
            $modelo instanceof PacienteAlergia => ['alergia_paciente', $modelo->paciente_id],
            default => [$modelo->getTable(), null],
        };

        $this->auditoria->registrar($acao, $recurso, $modelo->getKey(), $pacienteId, $detalhes);
    }
}
