<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Bed;
use App\Models\Categoria;
use App\Models\Especialidade;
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
            'Especialidades' => Especialidade::orderBy('nome')->get()->map($opcao),
            'TiposProntuario' => TipoProntuario::where('status', SimNao::SIM)->orderBy('id')->get()->map($opcao),
            'Medicos' => User::role('medico')->where('ativo', SimNao::SIM)->orderBy('name')->get()->map(fn (User $u) => ['Id' => $u->id, 'Nome' => $u->name]),
            'Leitos' => Bed::orderBy('codigo')->get()->map(fn (Bed $l) => ['Id' => $l->id, 'Nome' => $l->codigo, 'Status' => $l->status]),
        ]);
    }

    /** Pacientes para os seletores de leito e de tarefa (busca opcional por nome ou CPF). */
    public function pacientes(Request $request): JsonResponse
    {
        $busca = trim((string) $request->query('busca', ''));

        $pacientes = Patient::query()
            ->whereNot('status', 'obito')
            ->when($busca !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('nome_completo', 'ilike', "%{$busca}%")
                ->orWhere('cpf', 'like', "%{$busca}%")))
            ->orderBy('nome_completo')
            ->limit(100)
            ->get();

        return response()->json($pacientes->map(fn (Patient $p) => ['Id' => $p->id, 'Nome' => $p->nome_completo]));
    }
}
