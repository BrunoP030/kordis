<?php

namespace Tests\Feature;

use App\Services\SairAiService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Support\ComDadosDemo;
use Tests\TestCase;

class SairTest extends TestCase
{
    use ComDadosDemo;

    private function ligarIa(): void
    {
        config([
            'services.sair.enabled' => true, 'services.sair.provider' => 'anthropic',
            'services.sair.api_key' => 'chave-de-teste', 'services.sair.model' => 'claude-haiku-5-5',
            'services.sair.anthropic_url' => 'https://api.anthropic.com/v1/messages', 'services.sair.cache_ttl' => 0,
        ]);
        Cache::flush();
    }

    private function privado(string $metodo, ...$args)
    {
        $m = new \ReflectionMethod(SairAiService::class, $metodo);

        return $m->invoke(app(SairAiService::class), ...$args);
    }

    public function test_sem_chave_usa_as_regras_locais_e_nao_chama_a_api(): void
    {
        Http::fake();
        $this->entrarComo('enfermeiro');

        $r = $this->getJson('/api/sair/status')->assertOk();

        $r->assertJsonPath('meta.modo', 'simulacao_local');
        Http::assertNothingSent();
    }

    public function test_com_chave_envia_ao_claude_haiku_e_devolve_a_analise_dele(): void
    {
        $this->ligarIa();
        Http::fake(['api.anthropic.com/*' => Http::response([
            'model' => 'claude-haiku-5-5', 'stop_reason' => 'end_turn',
            'usage' => ['input_tokens' => 100, 'output_tokens' => 50],
            'content' => [
                ['type' => 'thinking', 'thinking' => ''],
                ['type' => 'text', 'text' => "```json\n{\"status_geral\":\"amarelo\",\"resumo_curto\":\"Atenção na Ala A\",\"alertas\":[{\"nivel\":\"amarelo\",\"andar\":\"3º Andar\",\"setor\":\"Internação Ala A\",\"problema\":\"Higienização parada\",\"acao_recomendada\":\"Reforçar a limpeza\"}]}\n```"],
            ],
        ])]);
        $this->entrarComo('enfermeiro');
        // Cria um sinal para as regras locais deixarem a IA ser consultada.
        \App\Models\Bed::where('status', 'disponivel')->orderBy('id')->first()->update(['status' => 'limpeza', 'updated_at' => now()->subDays(2)]);

        $r = $this->getJson('/api/sair/status')->assertOk();

        $r->assertJsonPath('meta.modo', 'api_real')->assertJsonPath('meta.provedor', 'anthropic')
            ->assertJsonPath('resumo_curto', 'Atenção na Ala A')->assertJsonPath('meta.tokens_utilizados', 150);
        Http::assertSent(fn ($req) => $req->hasHeader('x-api-key', 'chave-de-teste')
            && $req['model'] === 'claude-haiku-5-5' && ! isset($req['temperature']));
    }

    public function test_lgpd_o_que_vai_para_a_ia_nao_contem_dados_de_paciente(): void
    {
        $this->ligarIa();
        Http::fake(['api.anthropic.com/*' => Http::response(['stop_reason' => 'end_turn', 'usage' => [], 'content' => [['type' => 'text', 'text' => '{"status_geral":"verde","resumo_curto":"ok","alertas":[]}']]])]);
        $this->entrarComo('enfermeiro');
        \App\Models\Bed::where('status', 'disponivel')->orderBy('id')->first()->update(['status' => 'limpeza', 'updated_at' => now()->subDays(2)]);

        $this->getJson('/api/sair/status')->assertOk();

        Http::assertSent(function ($req) {
            $corpo = $req['messages'][0]['content'];
            foreach (\App\Models\Patient::all() as $paciente) {
                $this->assertStringNotContainsStringIgnoringCase($paciente->nome_completo, $corpo);
                $this->assertStringNotContainsString((string) $paciente->cpf, $corpo);
            }

            return true;
        });
    }

    public function test_o_sanitizador_descarta_campos_fora_da_lista_e_forca_numeros(): void
    {
        $limpo = $this->privado('sanitizarEntrada', [
            'limite_higienizacao_min' => 40, 'janela_cirurgia_h' => 6,
            'setores' => [[
                'andar' => '3º Andar', 'setor' => 'Ala A', 'tipo' => 'internacao', 'ocupados' => '4',
                'paciente' => 'Maria das Graças', 'cpf' => '123.456.789-00', 'leito_paciente' => 'Leito 201 — Maria',
            ]],
        ]);

        $this->assertSame(['andar' => '3º Andar', 'setor' => 'Ala A', 'tipo' => 'internacao', 'ocupados' => 4], $limpo['setores'][0]);
        $this->assertStringNotContainsString('Maria', json_encode($limpo));
    }

    public function test_falha_da_api_cai_nas_regras_locais_sem_erro_para_o_usuario(): void
    {
        $this->ligarIa();
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'sem crédito'], 400)]);
        $this->entrarComo('enfermeiro');
        \App\Models\Bed::where('status', 'disponivel')->orderBy('id')->first()->update(['status' => 'limpeza', 'updated_at' => now()->subDays(2)]);

        $this->getJson('/api/sair/status')->assertOk()->assertJsonPath('meta.modo', 'simulacao_local');
    }

    public function test_extrai_json_mesmo_com_texto_em_volta(): void
    {
        $this->assertSame(['a' => 1], $this->privado('extrairJson', "Claro!\n```json\n{\"a\":1}\n```\nQualquer coisa me avise."));
        $this->assertNull($this->privado('extrairJson', 'sem json aqui'));
    }
}
