<?php

namespace Tests\Feature;

use App\Models\ClinicalRecord;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class ProntuariosTest extends TestCase
{
    use ComDadosDemo;

    public function test_sem_busca_nenhum_paciente_e_carregado(): void
    {
        $this->entrarComo('medico');

        $this->getJson('/api/clinical-records/patients')->assertOk()->assertExactJson([]);
        $this->getJson('/api/clinical-records/patients?busca=m')->assertOk()->assertExactJson([]);
    }

    public function test_busca_com_texto_traz_apenas_os_pacientes_encontrados(): void
    {
        $this->entrarComo('medico');

        $this->getJson('/api/clinical-records/patients?busca=Maria')
            ->assertOk()
            ->assertJsonPath('0.Nome', fn ($nome) => str_contains($nome, 'Maria'));
    }

    public function test_medico_edita_registro_clinico(): void
    {
        $registro = ClinicalRecord::firstOrFail();
        $this->entrarComo('medico');

        $this->putJson("/api/clinical-records/{$registro->id}", [
            'tipo_prontuario_id' => $registro->tipo_prontuario_id,
            'titulo' => 'Título revisado',
            'descricao' => 'Descrição revisada.',
        ])->assertOk()->assertJsonPath('Titulo', 'Título revisado');

        $this->assertDatabaseHas('prontuarios', ['id' => $registro->id, 'titulo' => 'Título revisado']);
    }

    public function test_enfermeiro_nao_edita_registro_clinico(): void
    {
        $registro = ClinicalRecord::firstOrFail();
        $this->entrarComo('enfermeiro');

        $this->putJson("/api/clinical-records/{$registro->id}", [
            'tipo_prontuario_id' => $registro->tipo_prontuario_id, 'titulo' => 'X', 'descricao' => 'Y',
        ])->assertForbidden();
    }

    public function test_edicao_valida_os_campos_obrigatorios(): void
    {
        $registro = ClinicalRecord::firstOrFail();
        $this->entrarComo('medico');

        $this->putJson("/api/clinical-records/{$registro->id}", ['titulo' => '', 'descricao' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['titulo', 'descricao', 'tipo_prontuario_id']);
    }
}
