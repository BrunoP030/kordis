<?php

namespace Tests\Feature;

use App\Models\Procedimento;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class ProcedimentosTest extends TestCase
{
    use ComDadosDemo;

    public function test_a_lista_de_procedimentos_da_agenda_vem_do_cadastro(): void
    {
        $this->entrarComo('medico');

        $nomes = collect($this->getJson('/api/opcoes')->assertOk()->json('Procedimentos'))->pluck('Nome');

        $this->assertTrue($nomes->contains('Cesariana'));
        $this->assertSame($nomes->sort()->values()->all(), $nomes->all(), 'A lista vem em ordem alfabética.');
    }

    public function test_admin_cadastra_um_procedimento_novo_e_ele_aparece_na_agenda(): void
    {
        $this->entrarComo('admin');

        $this->postJson('/api/cadastros/procedimentos', ['nome' => 'Ressecção de tumor', 'ativo' => 1])->assertCreated();

        $nomes = collect($this->getJson('/api/opcoes')->json('Procedimentos'))->pluck('Nome');
        $this->assertTrue($nomes->contains('Ressecção de tumor'));
    }

    public function test_procedimento_inativo_nao_aparece_na_agenda(): void
    {
        $this->entrarComo('admin');
        Procedimento::where('nome', 'Mamoplastia')->update(['ativo' => 0]);

        $nomes = collect($this->getJson('/api/opcoes')->json('Procedimentos'))->pluck('Nome');
        $this->assertFalse($nomes->contains('Mamoplastia'));
    }

    public function test_so_quem_gerencia_cadastros_cria_procedimentos(): void
    {
        $this->entrarComo('enfermeiro');

        $this->postJson('/api/cadastros/procedimentos', ['nome' => 'Teste', 'ativo' => 1])->assertForbidden();
    }
}
