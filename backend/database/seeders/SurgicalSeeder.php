<?php

namespace Database\Seeders;

use App\Models\Sector;
use App\Models\SurgicalBooking;
use App\Models\SurgicalRoom;
use App\Models\User;
use App\Support\SimNao;
use Illuminate\Database\Seeder;

/** 4 salas do Centro Cirúrgico e algumas cirurgias do dia, para a demonstração do mapa cirúrgico. */
class SurgicalSeeder extends Seeder
{
    public function run(): void
    {
        $setor = Sector::where('sigla', 'CC')->value('id');
        $autor = User::where('email', 'medico@kordis.com.br')->first();
        $salas = [];

        foreach (['SALA 01', 'SALA 02', 'SALA 03', 'SALA 04'] as $nome) {
            $salas[$nome] = SurgicalRoom::updateOrCreate(
                ['nome' => $nome],
                ['sector_id' => $setor, 'status' => SimNao::SIM]
            )->id;
        }

        $hoje = fn (string $hora) => now()->setTimeFromTimeString($hora);

        // [sala, procedimento, paciente (iniciais), status, tipo, início, fim, início real, fim real]
        $cirurgias = [
            ['SALA 01', 'Colecistectomia videolaparoscópica', 'M.G.O.', 'concluido', 'eletiva', '08:00', '10:00', '08:05', '09:50'],
            ['SALA 01', 'Herniorrafia inguinal', 'J.C.F.', 'agendado', 'eletiva', '14:00', '16:00', null, null],
            ['SALA 02', 'Artroplastia de joelho', 'A.B.S.', 'em_andamento', 'eletiva', '09:00', '12:00', '09:10', null],
            ['SALA 03', 'Apendicectomia', 'C.E.L.', 'agendado', 'urgencia', '15:00', '16:30', null, null],
            ['SALA 04', 'Cesárea', 'F.R.C.', 'agendado', 'emergencia', '11:00', '12:30', null, null],
        ];

        foreach ($cirurgias as [$sala, $procedimento, $paciente, $status, $tipo, $inicio, $fim, $inicioReal, $fimReal]) {
            SurgicalBooking::updateOrCreate(
                ['surgical_room_id' => $salas[$sala], 'procedimento' => $procedimento, 'inicio_previsto' => $hoje($inicio)],
                [
                    'cirurgiao' => $autor?->name ?? 'Médico Cirurgião',
                    'paciente' => $paciente,
                    'status' => $status,
                    'tipo' => $tipo,
                    'fim_previsto' => $hoje($fim),
                    'inicio_real' => $inicioReal ? $hoje($inicioReal) : null,
                    'fim_real' => $fimReal ? $hoje($fimReal) : null,
                    'criado_por' => $autor?->id,
                ]
            );
        }
    }
}
