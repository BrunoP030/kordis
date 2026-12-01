<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Perfis, permissões e os usuários do "Entrar como" (senha padrão: password).
        $this->call(UsuariosDemoSeeder::class);

        // Pacientes primeiro: leitos e tarefas referenciam pacientes.
        $this->call(PatientSeeder::class);
        $this->call(HospitalSeeder::class); // andares e setores antes dos leitos
        $this->call(BedSeeder::class);
        $this->call(NursingTaskSeeder::class);
        $this->call(SurgicalSeeder::class);
    }
}
