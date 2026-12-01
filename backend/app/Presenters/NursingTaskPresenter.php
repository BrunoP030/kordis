<?php

namespace App\Presenters;

use App\Models\NursingTask;
use App\Models\Prioridade;
use Illuminate\Support\Collection;

class NursingTaskPresenter
{
    /** Cor do card por coluna (status). */
    private const CORES_STATUS = ['a_fazer' => '#2563EB', 'em_andamento' => '#F59E0B', 'concluido' => '#10B981'];

    private const NIVEIS = [
        Prioridade::CRITICA => 'critica',
        Prioridade::ALTA => 'alta',
        Prioridade::MEDIA => 'media',
        Prioridade::BAIXA => 'baixa',
    ];

    /**
     * Itens no formato esperado pelo ej2-vue-kanban (keyField = Status).
     *
     * @param array<string, Collection<int, NursingTask>> $agrupadas
     */
    public function paraQuadro(array $agrupadas): array
    {
        return collect($agrupadas)
            ->flatten(1)
            ->map(fn (NursingTask $t) => $this->paraCard($t))
            ->values()
            ->all();
    }

    public function paraCard(NursingTask $task): array
    {
        return [
            'Id' => $task->id,
            'Status' => $task->status,
            'Titulo' => $task->titulo,
            'Subtitulo' => $this->subtitulo($task),
            'Descricao' => $task->descricao,
            'CorBorda' => self::CORES_STATUS[$task->status] ?? self::CORES_STATUS['a_fazer'],
            'PrioridadeNivel' => self::NIVEIS[$task->prioridade?->nome] ?? 'media',
            'Setor' => $task->leito?->sector?->nome,
            'Andar' => $task->leito?->sector?->floor?->nome,
            'ResponsavelId' => $task->responsavel_id,
            'Responsavel' => $task->responsavel?->nome_completo,
            'Horario' => $task->updated_at?->format('d/m H:i'),
            'CategoriaId' => $task->categoria_id,
            'Categoria' => $task->categoria?->nome,
            'PrioridadeId' => $task->prioridade_id,
            'Prioridade' => $task->prioridade?->nome,
            'LeitoId' => $task->leito_id,
            'Leito' => $task->leito?->codigo,
            'PacienteId' => $task->paciente_id,
            'Paciente' => $task->paciente?->nome_completo,
            'Concluido' => $task->status === 'concluido',
        ];
    }

    private function subtitulo(NursingTask $task): string
    {
        $partes = array_filter([$task->paciente?->nome_completo, $task->descricao]);

        return $partes ? implode(' • ', $partes) : ($task->leito?->codigo ?? '');
    }
}
