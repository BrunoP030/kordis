<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SairAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SairController extends Controller
{
    public function __construct(private readonly SairAiService $service) {}

    /** ?atualizar=1 ignora o cache da análise (botão "Atualizar Análise"). */
    public function status(Request $request): JsonResponse
    {
        return response()->json($this->service->analisarGargalosHospitalares($request->boolean('atualizar')));
    }
}
