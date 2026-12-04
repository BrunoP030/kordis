<?php

namespace Tests\Feature;

use App\Models\Bed;
use App\Models\NursingTask;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class HigienizacaoTest extends TestCase
{
    use ComDadosDemo;

    /** Leito vago, sem atividade de higienização aberta (a demonstração tem algumas atividades soltas). */
    private function leitoVagoSemPendencia(): Bed
    {
        return Bed::where('status', 'disponivel')
            ->whereNotIn('id', NursingTask::higienizacao()->where('status', '!=', 'concluido')->pluck('leito_id'))
            ->orderBy('id')->firstOrFail();
    }

    public function test_atividade_de_higienizacao_ja_nasce_com_a_equipe_de_limpeza_como_responsavel(): void
    {
        $this->entrarComo('enfermeiro');
        $leito = $this->leitoVagoSemPendencia();

        $this->putJson("/api/beds/{$leito->id}/status", ['status' => 'limpeza'])->assertOk();

        $tarefa = NursingTask::higienizacao()->where('leito_id', $leito->id)->firstOrFail();
        $this->assertNotNull($tarefa->responsavel_id);
        $this->assertSame('Equipe de Limpeza', $tarefa->responsavel->nome_completo);
    }

    public function test_concluir_a_higienizacao_libera_o_leito(): void
    {
        $this->entrarComo('enfermeiro');
        $leito = $this->leitoVagoSemPendencia();
        $this->putJson("/api/beds/{$leito->id}/status", ['status' => 'limpeza'])->assertOk();
        $tarefa = NursingTask::higienizacao()->where('leito_id', $leito->id)->firstOrFail();

        $this->putJson("/api/nursing-tasks/{$tarefa->id}/status", ['status' => 'concluido'])->assertOk();

        $this->assertSame('disponivel', $leito->fresh()->status);
    }

    public function test_equipe_de_limpeza_so_ve_cards_de_higienizacao(): void
    {
        $this->entrarComo('limpeza');

        $categorias = collect($this->getJson('/api/nursing-tasks')->assertOk()->json())->pluck('Categoria')->unique();

        $this->assertSame(['Higienização'], $categorias->values()->all());
    }

    public function test_editar_o_responsavel_da_atividade_persiste(): void
    {
        $this->entrarComo('enfermeiro');
        $tarefa = NursingTask::whereNull('responsavel_id')->firstOrFail();
        $funcionarioId = \App\Models\Funcionario::where('nome_completo', 'Enfermeiro Chefe')->value('id');

        $this->putJson("/api/nursing-tasks/{$tarefa->id}", [
            'titulo' => $tarefa->titulo, 'prioridade_id' => $tarefa->prioridade_id,
            'categoria_id' => $tarefa->categoria_id, 'responsavel_id' => $funcionarioId,
        ])->assertOk()->assertJsonPath('ResponsavelId', $funcionarioId);
    }
}
