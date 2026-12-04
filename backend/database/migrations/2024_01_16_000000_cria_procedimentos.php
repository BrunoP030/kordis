<?php

use App\Support\SimNao;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cadastro de procedimentos cirúrgicos: alimenta a lista da agenda do Centro Cirúrgico,
 * que antes era fixa no frontend. A cirurgia continua guardando o nome do procedimento
 * (assim o histórico não muda se o cadastro for renomeado).
 */
return new class extends Migration
{
    private const INICIAIS = [
        'Apendicectomia',
        'Artroplastia de joelho',
        'Cesariana',
        'Colecistectomia videolaparoscópica',
        'Herniorrafia',
        'Histerectomia',
        'Mamoplastia',
        'Osteossíntese',
    ];

    public function up(): void
    {
        Schema::create('procedimentos', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 120)->unique();
            $table->string('descricao')->nullable();
            $table->smallInteger('ativo')->default(SimNao::SIM);
            $table->timestamps();
        });
        SimNao::aplicar('procedimentos', 'ativo', 'Procedimento ativo');

        // Mantém o que já existia na tela e inclui os procedimentos já usados em cirurgias agendadas.
        $nomes = collect(self::INICIAIS)
            ->merge(DB::table('agendamentos_cirurgicos')->whereNotNull('procedimento')->distinct()->pluck('procedimento'))
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique(fn ($n) => mb_strtolower($n))
            ->sort()
            ->values();

        $agora = now();
        DB::table('procedimentos')->insert(
            $nomes->map(fn ($nome) => ['nome' => $nome, 'ativo' => SimNao::SIM, 'created_at' => $agora, 'updated_at' => $agora])->all()
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('procedimentos');
    }
};
