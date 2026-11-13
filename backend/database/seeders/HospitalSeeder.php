<?php

namespace Database\Seeders;

use App\Models\Floor;
use App\Models\Sector;
use App\Models\SurgicalRoom;
use App\Support\SimNao;
use Illuminate\Database\Seeder;

/** Hospital padrão de 3 andares (idempotente: pode rodar mais de uma vez). */
class HospitalSeeder extends Seeder
{
    public const ESTRUTURA = [
        1 => ['1º Andar', [
            ['Pronto Atendimento / Triagem', 'PA', 'apoio', 6],
            ['Observação Clínica', 'OBS', 'internacao', 8],
        ]],
        2 => ['2º Andar', [
            ['Centro Cirúrgico', 'CC', 'cirurgico', 4],
            ['UTI Adulto', 'UTI', 'uti', 6],
            ['CME', 'CME', 'apoio', 0], // Central de Material e Esterilização
        ]],
        3 => ['3º Andar', [
            ['Internação Ala A', 'ALA-A', 'internacao', 10],
            ['Internação Ala B', 'ALA-B', 'internacao', 10],
        ]],
    ];

    public function run(): void
    {
        foreach (self::ESTRUTURA as $numero => [$nome, $setores]) {
            $andar = Floor::updateOrCreate(['numero_andar' => $numero], ['nome' => $nome, 'ativo' => SimNao::SIM]);

            foreach ($setores as [$setorNome, $sigla, $tipo, $capacidade]) {
                Sector::updateOrCreate(
                    ['floor_id' => $andar->id, 'nome' => $setorNome],
                    ['sigla' => $sigla, 'tipo' => $tipo, 'capacidade_leitos' => $capacidade, 'ativo' => SimNao::SIM]
                );
            }
        }

        // Salas cirúrgicas já cadastradas passam a pertencer ao setor Centro Cirúrgico.
        $centro = Sector::where('sigla', 'CC')->value('id');
        SurgicalRoom::whereNull('sector_id')->update(['sector_id' => $centro]);
    }
}
