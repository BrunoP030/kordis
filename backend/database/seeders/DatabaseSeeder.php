<?php

namespace Database\Seeders;

use App\Models\Cargo;
use App\Models\Funcionario;
use App\Models\User;
use App\Support\SimNao;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /** Senha padrão dos usuários de demonstração. */
    public const SENHA_DEMO = 'password';

    /** [e-mail, nome, perfil Spatie, cargo, registro profissional] */
    private const USUARIOS = [
        ['admin@kordis.com.br', 'Administrador do Sistema', 'Administrador', 'Administrador', null],
        ['enfermeiro@kordis.com.br', 'Enfermeiro Chefe', 'enfermeiro', 'Enfermeiro Chefe', 'COREN-SP 123456'],
        ['medico@kordis.com.br', 'Médico Cirurgião', 'medico', 'Médico Cirurgião', 'CRM-SP 654321'],
        ['limpeza@kordis.com.br', 'Equipe de Limpeza', 'limpeza', 'Equipe de Limpeza', null],
    ];

    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        foreach (self::USUARIOS as [$email, $nome, $perfil, $nomeCargo, $registro]) {
            $cargo = Cargo::firstOrCreate(
                ['nome' => $nomeCargo],
                ['descricao' => "Cargo: {$nomeCargo}", 'ativo' => SimNao::SIM]
            );

            $funcionario = Funcionario::updateOrCreate(
                ['email' => $email],
                [
                    'nome_completo' => $nome,
                    'cargo_id' => $cargo->cargo_id,
                    'registro_profissional' => $registro,
                    'ativo' => SimNao::SIM,
                ]
            );

            $usuario = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $nome,
                    'password' => Hash::make(self::SENHA_DEMO),
                    'funcionario_id' => $funcionario->id,
                    'ativo' => SimNao::SIM,
                ]
            );
            $usuario->syncRoles([$perfil]);
        }

        // Pacientes primeiro: leitos e tarefas referenciam pacientes.
        $this->call(PatientSeeder::class);
        $this->call(HospitalSeeder::class); // andares e setores antes dos leitos
        $this->call(BedSeeder::class);
        $this->call(NursingTaskSeeder::class);
        $this->call(SurgicalSeeder::class);
    }
}
