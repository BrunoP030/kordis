<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bed;
use App\Models\Categoria;
use App\Models\Especialidade;
use App\Models\Funcionario;
use App\Models\Patient;
use App\Models\Prioridade;
use App\Models\TipoProntuario;
use App\Models\User;
use App\Support\SimNao;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Listas de apoio (cadastros) para preencher os seletores das telas. */
class OpcoesController extends Controller
{
    public function index(): JsonResponse
    {
        $opcao = fn ($m) => ['Id' => $m->id, 'Nome' => $m->nome];

        return response()->json([
            'Prioridades' => Prioridade::orderByRaw("case nome when 'Crítica' then 1 when 'Alta' then 2 when 'Média' then 3 when 'Baixa' then 4 else 5 end")->orderBy('id')->get()->map($opcao),
            'Categorias' => Categoria::orderBy('id')->get()->map($opcao),
            'Especialidades' => Especialidade::where('ativo', SimNao::SIM)->orderBy('nome')->get()->map($opcao),
            'TiposProntuario' => TipoProntuario::where('status', SimNao::SIM)->orderBy('id')->get()->map($opcao),
            'Medicos' => User::role('medico')->where('ativo', SimNao::SIM)->orderBy('name')->get()->map(fn (User $u) => ['Id' => $u->id, 'Nome' => $u->name]),
            'Leitos' => Bed::orderBy('codigo')->get()->map(fn (Bed $l) => ['Id' => $l->id, 'Nome' => $l->codigo, 'Status' => $l->status]),
            // Responsável das atividades: funcionários ativos (1 = Sim), com o cargo para diferenciar homônimos.
            'Funcionarios' => Funcionario::with('cargo')->where('ativo', SimNao::SIM)->orderBy('nome_completo')->get()
                ->map(fn (Funcionario $f) => [
                    'Id' => $f->id,
                    'Nome' => $f->nome_completo,
                    'Cargo' => $f->cargo?->nome,
                    // "Nome — Cargo"; sem repetir quando o cargo é igual ao nome (ex.: usuários de demonstração).
                    'Rotulo' => $f->cargo && $f->cargo->nome !== $f->nome_completo
                        ? "{$f->nome_completo} — {$f->cargo->nome}"
                        : $f->nome_completo,
                ]),
        ]);
    }

    /** Pacientes para os seletores de leito e de tarefa (busca opcional por nome ou CPF). */
    /** Situações de paciente considerado ativo (alta e óbito ficam de fora). */
    private const SITUACOES_ATIVAS = ['ativo', 'internado'];

    public function pacientes(Request $request): JsonResponse
    {
        $busca = trim((string) $request->query('busca', ''));
        // ?ativos=1: só pacientes ativos ou internados (usado na agenda cirúrgica).
        $somenteAtivos = $request->boolean('ativos');

        $pacientes = Patient::query()
            ->when($somenteAtivos, fn ($q) => $q->whereIn('status', self::SITUACOES_ATIVAS), fn ($q) => $q->whereNot('status', 'obito'))
            ->when($busca !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('nome_completo', 'ilike', "%{$busca}%")
                ->orWhere('cpf', 'like', "%{$busca}%")))
            ->orderBy('nome_completo')
            ->limit(100)
            ->get();

        return response()->json($pacientes->map(fn (Patient $p) => [
            'Id' => $p->id,
            'Nome' => $p->nome_completo,
            // LGPD: a agenda cirúrgica (vista por vários perfis) guarda só este identificador, nunca o nome.
            'Identificador' => self::identificador($p),
        ]));
    }

    /** "Maria das Graças Oliveira" (id 1) => "M.G.O. · Pront. 1" (sempre <= 30 caracteres). */
    private static function identificador(Patient $paciente): string
    {
        $iniciais = collect(preg_split('/\s+/u', trim($paciente->nome_completo)))
            ->reject(fn ($parte) => in_array(mb_strtolower($parte), ['da', 'das', 'de', 'do', 'dos', 'e'], true))
            ->map(fn ($parte) => mb_strtoupper(mb_substr($parte, 0, 1)) . '.')
            ->take(5)
            ->implode('');

        return mb_substr("{$iniciais} · Pront. {$paciente->id}", 0, 30);
    }
}
