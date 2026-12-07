<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Log de auditoria: quem visualizou, criou, alterou ou excluiu pacientes, prontuários e usuários,
 * e as entradas e saídas do sistema (LGPD).
 *
 * Só aceita INSERT: uma trigger recusa UPDATE, DELETE e TRUNCATE, então nem a aplicação apaga rastros.
 * Sem chave estrangeira para users de propósito: o registro guarda nome e perfil da época
 * e continua válido mesmo se o usuário for removido.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('usuario_nome')->nullable();
            $table->string('perfil', 60)->nullable();
            $table->string('acao', 40);       // visualizou, criou, alterou, excluiu, login, login_falhou, login_bloqueado, logout
            $table->string('recurso', 60);    // paciente, prontuario, alergia_paciente, usuario, autenticacao
            $table->string('recurso_id', 64)->nullable();
            $table->unsignedBigInteger('paciente_id')->nullable();
            $table->jsonb('detalhes')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestampTz('criado_em')->useCurrent();

            $table->index(['usuario_id', 'criado_em']);
            $table->index(['paciente_id', 'criado_em']);
            $table->index(['recurso', 'recurso_id']);
            $table->index('criado_em');
        });

        DB::statement("COMMENT ON TABLE auditoria IS 'Log de auditoria (somente inserção). UPDATE, DELETE e TRUNCATE são recusados por trigger.'");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION auditoria_somente_insercao() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'A tabela auditoria não permite %: os registros não podem ser alterados nem apagados.', TG_OP;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER auditoria_bloqueia_alteracao
                BEFORE UPDATE OR DELETE ON auditoria
                FOR EACH ROW EXECUTE FUNCTION auditoria_somente_insercao();

            CREATE TRIGGER auditoria_bloqueia_truncate
                BEFORE TRUNCATE ON auditoria
                FOR EACH STATEMENT EXECUTE FUNCTION auditoria_somente_insercao();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
        DB::unprepared('DROP FUNCTION IF EXISTS auditoria_somente_insercao()');
    }
};
