<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Prioridades do Kanban: Crítica, Alta, Média, Baixa (Urgente e Normal foram renomeadas).
        DB::table('prioridades')->where('nome', 'Urgente')->update(['nome' => 'Crítica']);
        DB::table('prioridades')->where('nome', 'Normal')->update(['nome' => 'Média']);
        foreach (['Crítica', 'Alta', 'Média', 'Baixa'] as $nome) {
            DB::table('prioridades')->updateOrInsert(['nome' => $nome], ['created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('categorias')->updateOrInsert(['nome' => 'Monitoramento'], ['created_at' => now(), 'updated_at' => now()]);

        // Médico responsável pelo leito ocupado.
        Schema::table('leitos', function (Blueprint $table) {
            $table->foreignId('medico_id')->nullable()->after('paciente_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('leitos', fn (Blueprint $t) => $t->dropConstrainedForeignId('medico_id'));
        DB::table('prioridades')->where('nome', 'Alta')->delete();
        DB::table('prioridades')->where('nome', 'Crítica')->update(['nome' => 'Urgente']);
        DB::table('prioridades')->where('nome', 'Média')->update(['nome' => 'Normal']);
    }
};
