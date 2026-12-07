<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class AutenticacaoTest extends TestCase
{
    use ComDadosDemo;

    /** O login é por sessão (Sanctum SPA): a requisição precisa vir de um domínio "stateful", como o do Vue. */
    private function login(string $email, string $senha): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/login'])
            ->postJson('/api/login', ['email' => $email, 'password' => $senha]);
    }

    public function test_login_com_credenciais_validas_devolve_perfil_e_permissoes(): void
    {
        $this->login('admin@kordis.com.br', 'password')
            ->assertOk()
            ->assertJsonPath('usuario.email', 'admin@kordis.com.br')
            ->assertJsonFragment(['tarefas.excluir']);
    }

    public function test_login_com_senha_errada_e_recusado(): void
    {
        $this->login('admin@kordis.com.br', 'errada')
            ->assertStatus(422);
    }

    public function test_apos_cinco_erros_o_login_da_conta_e_bloqueado_por_um_minuto(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->login('admin@kordis.com.br', 'errada')->assertStatus(422);
        }

        // Nem a senha certa entra durante o bloqueio; maiúsculas no e-mail não contornam.
        $this->login('ADMIN@kordis.com.br', 'password')->assertStatus(429)->assertHeader('Retry-After');

        $this->travel(61)->seconds();
        $this->login('admin@kordis.com.br', 'password')->assertOk();
    }

    public function test_testar_muitos_emails_do_mesmo_ip_tambem_e_bloqueado(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->login("alguem{$i}@kordis.com.br", 'errada')->assertStatus(422);
        }

        $this->login('medico@kordis.com.br', 'password')->assertStatus(429);
    }

    public function test_usuario_inativo_nao_consegue_entrar(): void
    {
        User::where('email', 'medico@kordis.com.br')->update(['ativo' => 0]);

        $this->login('medico@kordis.com.br', 'password')
            ->assertStatus(422);
    }

    public function test_usuario_inativado_com_sessao_aberta_perde_o_acesso(): void
    {
        $usuario = $this->entrarComo('enfermeiro');
        $usuario->update(['ativo' => 0]);

        $this->getJson('/api/me')->assertStatus(401);
    }

    public function test_rotas_da_api_exigem_autenticacao(): void
    {
        $this->getJson('/api/beds')->assertStatus(401);
    }
}
