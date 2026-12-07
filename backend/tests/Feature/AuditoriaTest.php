<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\ClinicalRecord;
use App\Models\Patient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use ComDadosDemo;

    private function login(string $email, string $senha): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/login'])
            ->postJson('/api/login', ['email' => $email, 'password' => $senha]);
    }

    private function ultimo(): Auditoria
    {
        return Auditoria::orderByDesc('id')->firstOrFail();
    }

    public function test_dados_de_demonstracao_nao_geram_auditoria(): void
    {
        // Seeders rodam sem usuário logado: não são ações de ninguém.
        $this->assertSame(0, Auditoria::count());
    }

    public function test_abrir_o_historico_clinico_registra_quem_visualizou(): void
    {
        $paciente = Patient::firstOrFail();
        $medico = $this->entrarComo('medico');

        $this->getJson("/api/patients/{$paciente->id}/clinical-records")->assertOk();

        $registro = $this->ultimo();
        $this->assertSame('visualizou', $registro->acao);
        $this->assertSame('prontuario', $registro->recurso);
        $this->assertSame($paciente->id, $registro->paciente_id);
        $this->assertSame($medico->id, $registro->usuario_id);
        $this->assertSame($medico->name, $registro->usuario_nome);
        $this->assertSame('medico', $registro->perfil);
        $this->assertNotNull($registro->ip);
    }

    public function test_abrir_os_dados_do_paciente_registra_visualizacao(): void
    {
        $paciente = Patient::firstOrFail();
        $this->entrarComo('admin');

        $this->getJson("/api/patients/{$paciente->id}")->assertOk();

        $registro = $this->ultimo();
        $this->assertSame(['visualizou', 'paciente', (string) $paciente->id, $paciente->id],
            [$registro->acao, $registro->recurso, $registro->recurso_id, $registro->paciente_id]);
    }

    public function test_acesso_negado_nao_e_registrado_como_visualizacao(): void
    {
        $paciente = Patient::firstOrFail();
        $this->entrarComo('limpeza');

        $this->getJson("/api/patients/{$paciente->id}/clinical-records")->assertForbidden();

        $this->assertSame(0, Auditoria::count());
    }

    public function test_criar_prontuario_registra_a_criacao(): void
    {
        $paciente = Patient::firstOrFail();
        $tipo = ClinicalRecord::firstOrFail()->tipo_prontuario_id;
        $this->entrarComo('medico');

        $id = $this->postJson("/api/patients/{$paciente->id}/clinical-records", [
            'tipo_prontuario_id' => $tipo, 'titulo' => 'Evolução', 'descricao' => 'Paciente estável.',
        ])->assertCreated()->json('Id');

        $registro = Auditoria::where('acao', 'criou')->where('recurso', 'prontuario')->firstOrFail();
        $this->assertSame((string) $id, $registro->recurso_id);
        $this->assertSame($paciente->id, $registro->paciente_id);
    }

    public function test_editar_prontuario_registra_os_campos_alterados_sem_os_valores(): void
    {
        $prontuario = ClinicalRecord::firstOrFail();
        $this->entrarComo('medico');

        $this->putJson("/api/clinical-records/{$prontuario->id}", [
            'tipo_prontuario_id' => $prontuario->tipo_prontuario_id,
            'titulo' => 'Título sigiloso revisado',
            'descricao' => 'Conteúdo clínico sigiloso.',
        ])->assertOk();

        $registro = Auditoria::where('acao', 'alterou')->firstOrFail();
        $this->assertSame('prontuario', $registro->recurso);
        $this->assertSame((string) $prontuario->id, $registro->recurso_id);
        $this->assertSame($prontuario->paciente_id, $registro->paciente_id);
        $this->assertEqualsCanonicalizing(['titulo', 'descricao'], $registro->detalhes['campos']);

        // O conteúdo do prontuário nunca vai para a auditoria.
        $this->assertStringNotContainsString('sigiloso', json_encode($registro->getAttributes()));
    }

    public function test_excluir_prontuario_registra_a_exclusao(): void
    {
        $prontuario = ClinicalRecord::firstOrFail();
        $this->entrarComo('admin');

        $this->deleteJson("/api/clinical-records/{$prontuario->id}")->assertSuccessful();

        $registro = Auditoria::where('acao', 'excluiu')->firstOrFail();
        $this->assertSame(['prontuario', (string) $prontuario->id], [$registro->recurso, $registro->recurso_id]);
    }

    public function test_criar_usuario_registra_os_campos_sem_a_senha(): void
    {
        $this->entrarComo('admin');

        $id = $this->postJson('/api/users', [
            'name' => 'Maria Souza', 'email' => 'maria@kordis.com.br',
            'password' => 'senha-segura-1', 'perfil' => 'enfermeiro',
        ])->assertCreated()->json('Id');

        $registro = $this->ultimo();
        $this->assertSame(['criou', 'usuario', (string) $id], [$registro->acao, $registro->recurso, $registro->recurso_id]);
        $this->assertContains('password', $registro->detalhes['campos_enviados']);
        $this->assertStringNotContainsString('senha-segura-1', json_encode($registro->getAttributes()));
    }

    public function test_login_e_logout_sao_registrados(): void
    {
        $this->login('admin@kordis.com.br', 'password')->assertOk();

        $login = $this->ultimo();
        $this->assertSame(['login', 'autenticacao', 'Administrador'], [$login->acao, $login->recurso, $login->perfil]);

        $this->postJson('/api/logout')->assertOk();
        $this->assertSame('logout', $this->ultimo()->acao);
    }

    public function test_senha_errada_e_bloqueio_sao_registrados(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->login('ADMIN@kordis.com.br', 'errada')->assertStatus(422);
        }
        $this->login('admin@kordis.com.br', 'errada')->assertStatus(429);

        $this->assertSame(5, Auditoria::where('acao', 'login_falhou')->count());

        $bloqueio = $this->ultimo();
        $this->assertSame('login_bloqueado', $bloqueio->acao);
        $this->assertSame('admin@kordis.com.br', $bloqueio->detalhes['email']);
        $this->assertNotNull($bloqueio->recurso_id); // a conta visada é identificada
        $this->assertNull($bloqueio->usuario_id);    // ninguém estava logado
        $this->assertStringNotContainsString('errada', json_encode($bloqueio->getAttributes()));
    }

    /** Aponta o canal de auditoria para um arquivo temporário e devolve o caminho. */
    private function arquivoDeAuditoria(): string
    {
        $caminho = storage_path('framework/testing/auditoria-teste.log');
        @unlink($caminho);
        config(['logging.channels.auditoria' => ['driver' => 'single', 'path' => $caminho, 'level' => 'info']]);
        Log::forgetChannel('auditoria');

        return $caminho;
    }

    public function test_modo_arquivo_nao_grava_nada_no_banco(): void
    {
        config(['services.auditoria.destino' => 'arquivo']);
        $arquivo = $this->arquivoDeAuditoria();

        $this->login('admin@kordis.com.br', 'password')->assertOk();

        $this->assertSame(0, Auditoria::count());
        $linha = file_get_contents($arquivo);
        $this->assertStringContainsString('"acao":"login"', $linha);
        $this->assertStringContainsString('"perfil":"Administrador"', $linha);
        $this->assertStringNotContainsString('password', $linha);
        @unlink($arquivo);
    }

    public function test_modo_ambos_grava_no_banco_e_no_arquivo(): void
    {
        config(['services.auditoria.destino' => 'ambos']);
        $arquivo = $this->arquivoDeAuditoria();
        $paciente = Patient::firstOrFail();
        $this->entrarComo('medico');

        $this->getJson("/api/patients/{$paciente->id}/clinical-records")->assertOk();

        $this->assertSame('visualizou', $this->ultimo()->acao);
        $this->assertStringContainsString("\"paciente_id\":{$paciente->id}", file_get_contents($arquivo));
        @unlink($arquivo);
    }

    public function test_registros_de_auditoria_nao_podem_ser_alterados_nem_apagados(): void
    {
        $this->login('admin@kordis.com.br', 'password')->assertOk();
        $registro = $this->ultimo();

        // Pela aplicação.
        $this->assertThrows(fn () => $registro->update(['acao' => 'adulterado']), LogicException::class);
        $this->assertThrows(fn () => $registro->delete(), LogicException::class);

        // Direto no banco: a trigger recusa (savepoint para não abortar a transação do teste).
        foreach ([
            fn () => DB::table('auditoria')->update(['acao' => 'adulterado']),
            fn () => DB::table('auditoria')->delete(),
        ] as $comando) {
            $this->assertThrows(fn () => DB::transaction($comando), QueryException::class);
        }

        $this->assertSame('login', $registro->fresh()->acao);
    }
}
