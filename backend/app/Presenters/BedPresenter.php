<?php

namespace App\Presenters;

use App\Models\Bed;
use Illuminate\Support\Collection;

class BedPresenter
{
    private const ROTULOS = [
        'ocupado' => 'Ocupado',
        'limpeza' => 'Aguardando Higienização',
        'disponivel' => 'Vago',
    ];

    /** @param Collection<int, Bed> $leitos Lista plana; o agrupamento é feito pelo Grid. */
    public function paraGrid(Collection $leitos): array
    {
        return $leitos->map(fn (Bed $l) => $this->paraLinhaGrid($l))->values()->all();
    }

    public function paraLinhaGrid(Bed $leito): array
    {
        return [
            'Id' => $leito->id,
            'Codigo' => $leito->codigo,
            'SetorId' => $leito->sector_id,
            'Setor' => $leito->sector?->nome,
            'Andar' => $leito->sector?->floor?->nome,
            'AndarNumero' => $leito->sector?->floor?->numero_andar,
            'Status' => $leito->status,
            'StatusLabel' => self::ROTULOS[$leito->status],
            'PacienteId' => $leito->paciente_id,
            'Paciente' => $leito->paciente?->nome_completo,
            'MedicoId' => $leito->medico_id,
            'Medico' => $leito->medico?->name,
            // Início do status atual: entrada do paciente; nos demais, o último registro de mudança.
            'DesdeEm' => ($leito->status === 'ocupado' ? ($leito->entrada_em ?? $leito->updated_at) : $leito->updated_at)?->toIso8601String(),
            'Entrada' => $leito->entrada_em?->format('d/m/Y H:i'),
            'PrevisaoAlta' => $leito->previsao_alta?->format('d/m/Y'),
            // Ligação com o Centro Cirúrgico (origem: paciente em cirurgia; destino: leito reservado).
            'Cirurgia' => $leito->getAttribute('cirurgia_info'),
            'Responsavel' => $leito->status === 'limpeza' ? $leito->responsavel?->name : null,
        ];
    }
}
