<?php

namespace Database\Seeders;

use App\Models\Bed;
use App\Models\Categoria;
use App\Models\NursingTask;
use App\Models\Prioridade;
use Illuminate\Database\Seeder;

class NursingTaskSeeder extends Seeder
{
    public function run(): void
    {
        $prioridade = fn (string $nome) => Prioridade::where('nome', $nome)->value('id');
        $categoria = fn (string $nome) => Categoria::idPorNome($nome);
        $leito = fn (string $codigo) => Bed::where('codigo', $codigo)->value('id');

        $higienizacao = fn (string $codigo, string $status, ?int $prioridade) => [
            'titulo' => "Higienização {$codigo}",
            'descricao' => $status === 'concluido' ? 'Finalizada' : 'Leito aguardando higienização',
            'status' => $status,
            'prioridade_id' => $prioridade,
            'categoria_id' => $categoria(Categoria::HIGIENIZACAO),
            'leito_id' => $leito($codigo),
            'concluido_em' => $status === 'concluido' ? now() : null,
        ];

        $tarefas = [
            ['titulo' => 'Emergência - Leito 201', 'descricao' => 'Atendimento imediato', 'status' => 'a_fazer', 'prioridade_id' => $prioridade('Crítica'), 'categoria_id' => $categoria('Assistência'), 'leito_id' => $leito('Leito 201')],
            ['titulo' => 'Administrar medicação — Leito 202', 'descricao' => 'Antibiótico às 14h', 'status' => 'a_fazer', 'prioridade_id' => $prioridade('Alta'), 'categoria_id' => $categoria('Assistência'), 'leito_id' => $leito('Leito 202')],
            ['titulo' => 'Triagem de Admissão', 'descricao' => 'Novos pacientes', 'status' => 'a_fazer', 'prioridade_id' => $prioridade('Média'), 'categoria_id' => $categoria('Geral')],
            ['titulo' => 'Monitoramento IoT', 'descricao' => 'Sinais vitais em acompanhamento', 'status' => 'em_andamento', 'prioridade_id' => $prioridade('Média'), 'categoria_id' => $categoria('Monitoramento'), 'leito_id' => $leito('UTI 01')],
            ['titulo' => 'Troca de curativo — Leito 301', 'descricao' => 'Curativo pós-operatório', 'status' => 'em_andamento', 'prioridade_id' => $prioridade('Alta'), 'categoria_id' => $categoria('Assistência'), 'leito_id' => $leito('Leito 301')],
            ['titulo' => 'Conferir estoque do posto', 'descricao' => 'Materiais de curativo e seringas', 'status' => 'a_fazer', 'prioridade_id' => $prioridade('Baixa'), 'categoria_id' => $categoria('Administrativa')],
            $higienizacao('Leito 205', 'a_fazer', $prioridade('Média')),
            $higienizacao('Leito 206', 'a_fazer', $prioridade('Alta')),
            $higienizacao('Leito 303', 'em_andamento', $prioridade('Média')),
            $higienizacao('UTI 03', 'a_fazer', $prioridade('Crítica')),
            $higienizacao('Leito 302', 'concluido', $prioridade('Baixa')),
        ];

        foreach ($tarefas as $tarefa) {
            NursingTask::updateOrCreate(['titulo' => $tarefa['titulo']], $tarefa);
        }
    }
}
