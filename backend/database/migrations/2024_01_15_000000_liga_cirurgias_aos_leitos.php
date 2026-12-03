<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Leito de onde o paciente sai para a cirurgia e leito que o recebe no pós-operatório.
        // Opcionais: cirurgia sem internação (ex.: ambulatorial) continua válida.
        Schema::table('agendamentos_cirurgicos', function (Blueprint $table) {
            $table->foreignId('leito_id')->nullable()->after('surgical_room_id')->constrained('leitos')->nullOnDelete();
            $table->foreignId('leito_destino_id')->nullable()->after('leito_id')->constrained('leitos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('agendamentos_cirurgicos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('leito_destino_id');
            $table->dropConstrainedForeignId('leito_id');
        });
    }
};
