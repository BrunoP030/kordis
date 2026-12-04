<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class UsuariosTest extends TestCase
{
    use ComDadosDemo;

    private function novo(array $extra = []): array
    {
        return array_merge([
            'name' => 'Maria Souza', 'email' => 'maria@kordis.com.br', 'password' => 'senha-segura-1', 'perfil' => 'enfermeiro',
        ], $extra);
    }

    public function test_so_quem_tem_a_permissao_acessa_o_cadastro_de_usuarios(): void
    {
        $this->entrarComo('enfermeiro');
        $this->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/users', $this->novo())->assertForbidden();

        $this->entrarComo('admin');
        $this->getJson('/api/users')->assertOk()->assertJsonCount(4);
    }

    public function test_admin_cria_usuario_com_perfil_e_o_novo_usuario_consegue_entrar(): void
    {
        $this->entrarComo('admin');

        $this->postJson('/api/users', $this->novo())
            ->assertCreated()
            ->assertJsonPath('Perfil', 'enfermeiro')
            ->assertJsonPath('Ativo', true);

        $usuario = User::where('email', 'maria@kordis.com.br')->firstOrFail();
        $this->assertTrue($usuario->hasRole('enfermeiro'));
        $this->assertNotSame('senha-segura-1', $usuario->password); // senha guardada com hash
        $this->assertTrue($usuario->can('leitos.gerenciar'));
        $this->assertFalse($usuario->can('tarefas.excluir'));
    }

    public function test_validacoes_do_cadastro(): void
    {
        $this->entrarComo('admin');

        $this->postJson('/api/users', $this->novo(['email' => 'admin@kordis.com.br']))->assertJsonValidationErrors('email');
        $this->postJson('/api/users', $this->novo(['password' => 'curta']))->assertJsonValidationErrors('password');
        $this->postJson('/api/users', $this->novo(['perfil' => 'inexistente']))->assertJsonValidationErrors('perfil');
        $this->postJson('/api/users', $this->novo(['password' => '']))->assertJsonValidationErrors('password');
    }

    public function test_um_funcionario_nao_pode_ter_dois_usuarios(): void
    {
        $this->entrarComo('admin');
        $funcionarioId = User::where('email', 'medico@kordis.com.br')->value('funcionario_id');

        $this->postJson('/api/users', $this->novo(['funcionario_id' => $funcionarioId]))->assertJsonValidationErrors('funcionario_id');
    }

    public function test_edicao_troca_perfil_e_mantem_a_senha_quando_nao_enviada(): void
    {
        $this->entrarComo('admin');
        $medico = User::where('email', 'medico@kordis.com.br')->firstOrFail();
        $hash = $medico->password;

        $this->putJson("/api/users/{$medico->id}", [
            'name' => $medico->name, 'email' => $medico->email, 'perfil' => 'enfermeiro', 'funcionario_id' => $medico->funcionario_id,
        ])->assertOk()->assertJsonPath('Perfil', 'enfermeiro');

        $this->assertSame($hash, $medico->fresh()->password);
        $this->assertTrue($medico->fresh()->hasRole('enfermeiro'));
        $this->assertFalse($medico->fresh()->hasRole('medico'));
    }

    public function test_administrador_nao_inativa_nem_exclui_a_propria_conta_nem_perde_o_perfil(): void
    {
        $admin = $this->entrarComo('admin');
        $base = ['name' => $admin->name, 'email' => $admin->email, 'funcionario_id' => $admin->funcionario_id];

        $this->putJson("/api/users/{$admin->id}", $base + ['perfil' => 'Administrador', 'ativo' => 0])->assertJsonValidationErrors('ativo');
        $this->putJson("/api/users/{$admin->id}", $base + ['perfil' => 'medico'])->assertJsonValidationErrors('perfil');
        $this->deleteJson("/api/users/{$admin->id}")->assertStatus(422);
        $this->assertTrue($admin->fresh()->hasRole('Administrador'));
    }

    public function test_o_sistema_nunca_fica_sem_administrador_ativo(): void
    {
        $this->entrarComo('admin');
        $segundo = User::create(['name' => 'Segundo Admin', 'email' => 'admin2@kordis.com.br', 'password' => 'senha-segura-1', 'ativo' => 1]);
        $segundo->assignRole('Administrador');

        // Com dois administradores, o segundo pode ser rebaixado...
        $this->putJson("/api/users/{$segundo->id}", ['name' => $segundo->name, 'email' => $segundo->email, 'perfil' => 'medico'])->assertOk();
        // ...mas sem outro administrador ativo, o último não pode ser removido por ninguém.
        $unico = User::where('email', 'admin@kordis.com.br')->firstOrFail();
        $service = app(\App\Services\UserService::class);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->excluir($unico);
    }

    public function test_excluir_usuario_remove_o_acesso(): void
    {
        $this->entrarComo('admin');
        $limpeza = User::where('email', 'limpeza@kordis.com.br')->firstOrFail();

        $this->deleteJson("/api/users/{$limpeza->id}")->assertNoContent();

        $this->assertSoftDeleted('users', ['id' => $limpeza->id]);
    }
}
