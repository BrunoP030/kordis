<?php

namespace Tests\Feature;

use App\Jobs\EnviarAviso;
use App\Models\Bed;
use App\Models\NursingTask;
use App\Models\SurgicalRoom;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class NotificacoesTest extends TestCase
{
    use ComDadosDemo;

    private function usuario(string $perfil): User
    {
        return User::where('email', "{$perfil}@kordis.com.br")->firstOrFail();
    }

    private function titulos(string $perfil): array
    {
        return $this->usuario($perfil)->notifications()->get()->pluck('data.titulo')->all();
    }

    private function leitoVagoSemPendencia(): Bed
    {
        return Bed::where('status', 'disponivel')->orderBy('id')->get()
            ->first(fn (Bed $l) => ! NursingTask::higienizacao()->where('leito_id', $l->id)->where('status', '!=', 'concluido')->exists());
    }

    private function cirurgia(array $extra = []): array
    {
        $dia = now()->addDays(20)->format('Y-m-d');

        return array_merge([
            'surgical_room_id' => SurgicalRoom::ativas()->orderBy('id')->value('id'),
            'procedimento' => 'Cesariana', 'cirurgiao' => 'Dra. Ana', 'paciente' => 'M.S. 1', 'tipo' => 'eletiva',
            'inicio_previsto' => "{$dia} 14:00:00", 'fim_previsto' => "{$dia} 15:00:00",
        ], $extra);
    }

    public function test_leito_para_limpeza_avisa_so_a_limpeza_e_concluir_avisa_a_enfermagem(): void
    {
        $leito = $this->leitoVagoSemPendencia();
        $this->entrarComo('enfermeiro');
        $this->putJson("/api/beds/{$leito->id}/status", ['status' => 'limpeza'])->assertOk();

        $this->assertSame(['Leito aguardando higienização'], $this->titulos('limpeza'));
        $this->assertSame([], $this->titulos('enfermeiro'));

        $tarefa = NursingTask::higienizacao()->where('leito_id', $leito->id)->where('status', '!=', 'concluido')->firstOrFail();
        $this->entrarComo('limpeza');
        $this->putJson("/api/nursing-tasks/{$tarefa->id}/status", ['status' => 'concluido'])->assertOk();

        $this->assertSame(['Higienização concluída'], $this->titulos('enfermeiro'));
    }

    public function test_cirurgia_agendada_alterada_e_cancelada_avisam_quem_gerencia_menos_o_autor(): void
    {
        $this->entrarComo('medico');
        $id = $this->postJson('/api/surgical-bookings', $this->cirurgia())->assertCreated()->json('Id');
        $this->putJson("/api/surgical-bookings/{$id}", $this->cirurgia(['procedimento' => 'Herniorrafia']))->assertOk();
        $this->postJson("/api/surgical-bookings/{$id}/cancelar", ['motivo' => 'Paciente com febre'])->assertOk();

        $titulos = $this->titulos('admin');
        sort($titulos);
        $this->assertSame(['Cirurgia agendada', 'Cirurgia alterada', 'Cirurgia cancelada'], $titulos);
        $this->assertSame([], $this->titulos('medico'));

        $textos = $this->usuario('admin')->notifications()->get()->pluck('data.mensagem')->implode(' ');
        $this->assertStringNotContainsString('M.S.', $textos);
        $this->assertStringNotContainsString('febre', $textos);
    }

    public function test_cada_usuario_ve_e_marca_somente_as_proprias_notificacoes(): void
    {
        $this->entrarComo('medico');
        $this->postJson('/api/surgical-bookings', $this->cirurgia())->assertCreated();

        $this->entrarComo('admin');
        $id = $this->getJson('/api/notificacoes')->assertOk()->assertJsonPath('NaoLidas', 1)->json('Itens.0.Id');

        $this->entrarComo('enfermeiro');
        $this->getJson('/api/notificacoes')->assertJsonPath('NaoLidas', 0);
        $this->postJson("/api/notificacoes/{$id}/lida")->assertNotFound();

        $this->entrarComo('admin');
        $this->postJson("/api/notificacoes/{$id}/lida")->assertOk();
        $this->getJson('/api/notificacoes')->assertJsonPath('NaoLidas', 0);
    }

    public function test_com_fila_configurada_o_aviso_vai_para_a_fila(): void
    {
        Queue::fake();
        config(['services.notificacoes.fila' => 'database']);

        $this->entrarComo('medico');
        $this->postJson('/api/surgical-bookings', $this->cirurgia())->assertCreated();

        Queue::assertPushed(EnviarAviso::class);
    }
}
