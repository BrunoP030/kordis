<?php

namespace Tests\Feature;

use App\Models\ClinicalRecord;
use App\Models\NursingTask;
use App\Models\SurgicalBooking;
use App\Models\SurgicalRoom;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class PermissoesDeExclusaoTest extends TestCase
{
    use ComDadosDemo;

    public function test_so_o_administrador_exclui_atividade_da_enfermagem(): void
    {
        $tarefa = NursingTask::firstOrFail();

        $this->entrarComo('enfermeiro');
        $this->deleteJson("/api/nursing-tasks/{$tarefa->id}")->assertForbidden();
        $this->assertDatabaseHas('tarefas_enfermagem', ['id' => $tarefa->id]);

        $this->entrarComo('admin');
        $this->deleteJson("/api/nursing-tasks/{$tarefa->id}")->assertNoContent();
        $this->assertDatabaseMissing('tarefas_enfermagem', ['id' => $tarefa->id]);
    }

    public function test_so_o_administrador_exclui_agendamento_cirurgico(): void
    {
        $cirurgia = SurgicalBooking::create([
            'surgical_room_id' => SurgicalRoom::firstOrFail()->id,
            'procedimento' => 'Teste', 'cirurgiao' => 'Dr. X', 'paciente' => 'A.B. · Pront. 1', 'status' => 'agendado',
            'inicio_previsto' => now()->addHour(), 'fim_previsto' => now()->addHours(2),
        ]);

        $this->entrarComo('medico'); // gerencia a agenda, mas não exclui
        $this->deleteJson("/api/surgical-bookings/{$cirurgia->id}")->assertForbidden();

        $this->entrarComo('admin');
        $this->deleteJson("/api/surgical-bookings/{$cirurgia->id}")->assertNoContent();
        $this->assertDatabaseMissing('agendamentos_cirurgicos', ['id' => $cirurgia->id]);
    }

    public function test_so_o_administrador_exclui_registro_clinico(): void
    {
        $registro = ClinicalRecord::firstOrFail();

        $this->entrarComo('medico');
        $this->deleteJson("/api/clinical-records/{$registro->id}")->assertForbidden();

        $this->entrarComo('admin');
        $this->deleteJson("/api/clinical-records/{$registro->id}")->assertNoContent();
        $this->assertDatabaseMissing('prontuarios', ['id' => $registro->id]);
    }
}
