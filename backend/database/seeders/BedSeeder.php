<?php

namespace Database\Seeders;

use App\Models\Bed;
use App\Models\Patient;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Leitos distribuídos nos setores do HospitalSeeder, com os 3 status (vago, ocupado, aguardando higienização). */
class BedSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('email', 'admin@kordis.com.br')->value('id');
        $medico = User::where('email', 'medico@kordis.com.br')->value('id');
        $paciente = fn (string $cpf) => Patient::where('cpf', $cpf)->value('id');
        $setor = fn (string $sigla) => Sector::where('sigla', $sigla)->value('id');

        // [código, sigla do setor, status, cpf do paciente, minutos aguardando higienização]
        $leitos = [
            // Internação Ala A: 2 leitos aguardando higienização há mais de 40 min (gera alerta na S.A.I.R.).
            ['Leito 201', 'ALA-A', 'ocupado', '111.444.777-35', null],
            ['Leito 202', 'ALA-A', 'ocupado', '222.555.888-46', null],
            ['Leito 203', 'ALA-A', 'disponivel', null, null],
            ['Leito 205', 'ALA-A', 'limpeza', null, 55],
            ['Leito 206', 'ALA-A', 'limpeza', null, 48],
            // Internação Ala B
            ['Leito 301', 'ALA-B', 'ocupado', '444.777.000-68', null],
            ['Leito 302', 'ALA-B', 'disponivel', null, null],
            ['Leito 303', 'ALA-B', 'limpeza', null, 5],
            // UTI Adulto
            ['UTI 01', 'UTI', 'ocupado', '333.666.999-57', null],
            ['UTI 02', 'UTI', 'disponivel', null, null],
            ['UTI 03', 'UTI', 'limpeza', null, 10],
            // Observação Clínica
            ['Obs 01', 'OBS', 'ocupado', '555.888.111-79', null],
            ['Obs 02', 'OBS', 'disponivel', null, null],
            // Pronto Atendimento / Triagem
            ['PA 01', 'PA', 'disponivel', null, null],
            ['PA 02', 'PA', 'disponivel', null, null],
        ];

        foreach ($leitos as [$codigo, $sigla, $status, $cpf, $minutosLimpeza]) {
            $ocupado = $status === 'ocupado';

            Bed::updateOrCreate(['codigo' => $codigo], [
                'sector_id' => $setor($sigla),
                'status' => $status,
                'paciente_id' => $cpf ? $paciente($cpf) : null,
                'medico_id' => $ocupado ? $medico : null,
                'entrada_em' => $ocupado ? now()->subHours(rand(10, 60)) : null,
                'previsao_alta' => $ocupado ? now()->addDays(rand(1, 5))->toDateString() : null,
                'responsavel_id' => $status === 'limpeza' ? $admin : null,
            ]);

            // updated_at marca quando o leito entrou em higienização (usado pela S.A.I.R. para medir a espera).
            if ($minutosLimpeza !== null) {
                DB::table('leitos')->where('codigo', $codigo)->update(['updated_at' => now()->subMinutes($minutosLimpeza)]);
            }
        }
    }
}
