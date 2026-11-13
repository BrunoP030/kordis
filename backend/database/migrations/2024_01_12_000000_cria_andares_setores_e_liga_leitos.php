<?php

use App\Support\SimNao;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('floors', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 80);
            $table->smallInteger('numero_andar')->unique();
            $table->smallInteger('ativo')->default(SimNao::SIM);
            $table->timestamps();
        });
        SimNao::aplicar('floors', 'ativo', 'Andar ativo');

        Schema::create('sectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('floor_id')->constrained('floors');
            $table->string('nome', 100);
            $table->string('sigla', 20);
            $table->string('tipo', 20); // internacao|cirurgico|uti|apoio
            $table->unsignedSmallInteger('capacidade_leitos')->default(0);
            $table->smallInteger('ativo')->default(SimNao::SIM);
            $table->timestamps();
            $table->unique(['floor_id', 'nome']);
            $table->index('tipo');
        });
        SimNao::aplicar('sectors', 'ativo', 'Setor ativo');

        // Nullable: leitos e salas já cadastrados antes dos setores continuam válidos.
        Schema::table('leitos', function (Blueprint $table) {
            $table->foreignId('sector_id')->nullable()->after('codigo')->constrained('sectors');
        });

        Schema::table('salas_cirurgicas', function (Blueprint $table) {
            $table->foreignId('sector_id')->nullable()->after('nome')->constrained('sectors')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('salas_cirurgicas', fn (Blueprint $t) => $t->dropConstrainedForeignId('sector_id'));
        Schema::table('leitos', fn (Blueprint $t) => $t->dropConstrainedForeignId('sector_id'));
        Schema::dropIfExists('sectors');
        Schema::dropIfExists('floors');
    }
};
