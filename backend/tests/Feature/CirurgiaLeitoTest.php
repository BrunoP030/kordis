<?php

namespace Tests\Feature;

use App\Events\LeitosAtualizados;
use App\Models\Bed;
use App\Models\NursingTask;
use App\Models\SurgicalBooking;
use App\Models\SurgicalRoom;
use Illuminate\Support\Facades\Event;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class CirurgiaLeitoTest extends TestCase
{
    use ComDadosDemo;

    private function dados(Bed $origem, ?Bed $destino): array
    {
        return [
            'surgical_room_id' => SurgicalRoom::firstOrFail()->id,
            'leito_id' => $origem->id,
            'leito_destino_id' => $destino?->id,
            'procedimento' => 'Colecistectomia',
            'cirurgiao' => 'Dra. Helena',
            'tipo' => 'eletiva',
            // Dia sem cirurgias da demonstração, para não bater em conflito de horário da sala.
            'inicio_previsto' => now()->addDays(20)->setTime(10, 0)->format('Y-m-d H:i:s'),
            'fim_previsto' => now()->addDays(20)->setTime(12, 0)->format('Y-m-d H:i:s'),
        ];
    }

    private function leitoOcupado(): Bed
    {
        return Bed::where('status', 'ocupado')->whereNotNull('paciente_id')->orderBy('id')->firstOrFail();
    }

    private function leitoVago(): Bed
    {
        return Bed::where('status', 'disponivel')->orderBy('id')->firstOrFail();
    }

    private function cirurgiaDoLeito(int $leitoId): ?array
    {
        return collect($this->getJson('/api/beds')->json())->firstWhere('Id', $leitoId)['Cirurgia'] ?? null;
    }

    public function test_agendar_com_leito_de_origem_guarda_so_o_identificador_do_paciente(): void
    {
        $this->entrarComo('medico');
        $origem = $this->leitoOcupado();

        $r = $this->postJson('/api/surgical-bookings', $this->dados($origem, $this->leitoVago()))->assertCreated();

        $this->assertStringContainsString('Pront.', $r->json('Paciente'));
        $this->assertStringNotContainsString($origem->paciente->nome_completo, $r->json('Paciente'));
        $r->assertJsonPath('Leito', $origem->codigo);
    }

    public function test_cirurgia_aparece_nos_dois_leitos_da_tela_de_leitos(): void
    {
        $this->entrarComo('medico');
        $origem = $this->leitoOcupado();
        $destino = $this->leitoVago();
        $id = $this->postJson('/api/surgical-bookings', $this->dados($origem, $destino))->json('Id');

        $this->entrarComo('enfermeiro');
        $this->assertSame('origem', $this->cirurgiaDoLeito($origem->id)['Papel']);
        $this->assertSame('agendado', $this->cirurgiaDoLeito($origem->id)['Estado']);
        $this->assertSame('destino', $this->cirurgiaDoLeito($destino->id)['Papel']);

        $this->entrarComo('medico');
        $this->postJson("/api/surgical-bookings/{$id}/iniciar")->assertOk();
        $this->entrarComo('enfermeiro');
        $this->assertSame('em_andamento', $this->cirurgiaDoLeito($origem->id)['Estado']);
    }

    public function test_leito_de_origem_precisa_ter_paciente_internado(): void
    {
        $this->entrarComo('medico');

        $this->postJson('/api/surgical-bookings', $this->dados($this->leitoVago(), null))
            ->assertStatus(422)
            ->assertJsonValidationErrors('leito_id');
    }

    public function test_leito_de_destino_ocupado_e_recusado(): void
    {
        $this->entrarComo('medico');
        $ocupados = Bed::where('status', 'ocupado')->whereNotNull('paciente_id')->orderBy('id')->take(2)->get();

        $this->postJson('/api/surgical-bookings', $this->dados($ocupados[0], $ocupados[1]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('leito_destino_id');
    }

    public function test_finalizar_move_o_paciente_e_manda_o_leito_de_origem_para_higienizacao(): void
    {
        $this->entrarComo('medico');
        $origem = $this->leitoOcupado();
        $pacienteId = $origem->paciente_id;
        $destino = $this->leitoVago();
        $id = $this->postJson('/api/surgical-bookings', $this->dados($origem, $destino))->json('Id');

        $this->postJson("/api/surgical-bookings/{$id}/iniciar")->assertOk();
        $this->postJson("/api/surgical-bookings/{$id}/finalizar")->assertOk();

        $this->assertSame('ocupado', $destino->fresh()->status);
        $this->assertSame($pacienteId, $destino->fresh()->paciente_id);
        $this->assertSame('limpeza', $origem->fresh()->status);
        $this->assertNull($origem->fresh()->paciente_id);
        // O leito de origem já abriu a atividade de higienização no Kanban.
        $this->assertTrue(NursingTask::higienizacao()->where('leito_id', $origem->id)->where('status', 'a_fazer')->exists());
    }

    public function test_sem_destino_o_paciente_volta_ao_mesmo_leito(): void
    {
        $this->entrarComo('medico');
        $origem = $this->leitoOcupado();
        $id = $this->postJson('/api/surgical-bookings', $this->dados($origem, null))->json('Id');

        $this->postJson("/api/surgical-bookings/{$id}/iniciar")->assertOk();
        $this->postJson("/api/surgical-bookings/{$id}/finalizar")->assertOk();

        $this->assertSame('ocupado', $origem->fresh()->status);
        $this->assertNotNull($origem->fresh()->paciente_id);
    }

    public function test_finalizar_e_bloqueado_se_o_destino_foi_ocupado_nesse_meio_tempo(): void
    {
        $this->entrarComo('medico');
        $origem = $this->leitoOcupado();
        $destino = $this->leitoVago();
        $id = $this->postJson('/api/surgical-bookings', $this->dados($origem, $destino))->json('Id');
        $this->postJson("/api/surgical-bookings/{$id}/iniciar")->assertOk();

        $destino->update(['status' => 'ocupado', 'paciente_id' => $origem->paciente_id]);

        $this->postJson("/api/surgical-bookings/{$id}/finalizar")->assertStatus(422)->assertJsonValidationErrors('status');
        $this->assertSame('em_andamento', SurgicalBooking::find($id)->status);
    }

    public function test_excluir_a_cirurgia_tira_a_marcacao_dos_leitos(): void
    {
        $this->entrarComo('medico');
        $origem = $this->leitoOcupado();
        $id = $this->postJson('/api/surgical-bookings', $this->dados($origem, $this->leitoVago()))->json('Id');

        $this->entrarComo('admin');
        $this->deleteJson("/api/surgical-bookings/{$id}")->assertNoContent();

        $this->assertNull($this->cirurgiaDoLeito($origem->id));
    }

    public function test_mudancas_nos_leitos_disparam_o_aviso_em_tempo_real_sem_dados_de_paciente(): void
    {
        Event::fake([LeitosAtualizados::class]);
        $this->entrarComo('enfermeiro');
        $leito = $this->leitoVago();

        $this->putJson("/api/beds/{$leito->id}/status", ['status' => 'limpeza'])->assertOk();

        Event::assertDispatched(LeitosAtualizados::class);
        // O aviso não carrega dados: as telas recarregam a lista pelo endpoint autenticado (LGPD).
        $this->assertSame(['socket'], array_keys(get_object_vars(new LeitosAtualizados)));
    }
}
