<?php

use App\Support\SimNao;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Especialidades ganham o indicador ativo (0 = Não, 1 = Sim) e o funcionário passa a ter
 * uma especialidade (FK para especialidades).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('especialidades', function (Blueprint $table) {
            $table->smallInteger('ativo')->default(SimNao::SIM)->after('descricao');
        });
        SimNao::aplicar('especialidades', 'ativo', 'Especialidade ativa');

        Schema::table('funcionarios', function (Blueprint $table) {
            $table->foreignId('especialidade_id')->nullable()->after('cargo_id')
                ->constrained('especialidades')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('funcionarios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('especialidade_id');
        });
        DB::statement('ALTER TABLE especialidades DROP CONSTRAINT IF EXISTS especialidades_ativo_sim_nao');
        Schema::table('especialidades', function (Blueprint $table) {
            $table->dropColumn('ativo');
        });
    }
};
