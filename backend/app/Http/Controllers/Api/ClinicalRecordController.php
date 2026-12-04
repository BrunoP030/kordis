<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClinicalRecordRequest;
use App\Models\ClinicalRecord;
use App\Models\Patient;
use App\Presenters\ClinicalRecordPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClinicalRecordController extends Controller
{
    public function __construct(private readonly ClinicalRecordPresenter $presenter) {}

    /** Pacientes para o seletor do prontuário (acessível a quem tem prontuarios.visualizar). */
    public function pacientes(Request $request): JsonResponse
    {
        $busca = trim((string) $request->query('busca', ''));

        // Sem busca não traz ninguém: a lista só é consultada conforme o que for pesquisado.
        if (mb_strlen($busca) < 2) {
            return response()->json([]);
        }

        $pacientes = Patient::query()
            ->where('nome_completo', 'ilike', "%{$busca}%")
            ->orderBy('nome_completo')
            ->with('pacienteAlergias.alergia')
            ->limit(50)
            ->get();

        return response()->json($this->presenter->paraPacientes($pacientes));
    }

    public function index(Patient $patient): JsonResponse
    {
        $patient->load('pacienteAlergias.alergia');
        $registros = $patient->clinicalRecords()->with(['autor', 'tipo'])->latest()->latest('id')->get();

        return response()->json([
            'Paciente' => $this->presenter->paraPaciente($patient),
            'Registros' => $this->presenter->paraHistorico($registros),
        ]);
    }

    public function update(ClinicalRecordRequest $request, ClinicalRecord $clinicalRecord): JsonResponse
    {
        $clinicalRecord->update($request->validated());

        return response()->json($this->presenter->paraRegistro($clinicalRecord->refresh()->load(['autor', 'tipo'])));
    }

    public function destroy(ClinicalRecord $clinicalRecord): JsonResponse
    {
        $clinicalRecord->delete();

        return response()->json(null, 204);
    }

    public function store(ClinicalRecordRequest $request, Patient $patient): JsonResponse
    {
        $registro = $patient->clinicalRecords()->create($request->validated() + ['autor_id' => $request->user()->id]);

        return response()->json($this->presenter->paraRegistro($registro->load(['autor', 'tipo'])), 201);
    }
}
