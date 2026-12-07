<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Grava o log de auditoria no destino escolhido em AUDITORIA_DESTINO (config services.auditoria.destino):
 *   arquivo (padrão) → storage/logs/auditoria-AAAA-MM-DD.log, enviado ao CloudWatch. Nada vai para o banco.
 *   banco            → tabela `auditoria` (somente inserção).
 *   ambos            → os dois.
 *
 * Regra de conteúdo: registra QUEM fez O QUÊ, em QUAL registro, QUANDO e DE ONDE.
 * Nunca grava o conteúdo clínico nem valores de campos: em alterações, só os nomes dos campos.
 */
class AuditoriaService
{
    public function registrar(
        string $acao,
        string $recurso,
        int|string|null $recursoId = null,
        ?int $pacienteId = null,
        array $detalhes = [],
        ?User $usuario = null,
    ): void {
        try {
            $usuario ??= Auth::user();
            $request = request();

            $dados = [
                'usuario_id' => $usuario?->id,
                'usuario_nome' => $usuario?->name,
                'perfil' => $usuario?->getRoleNames()->first(),
                'acao' => $acao,
                'recurso' => $recurso,
                'recurso_id' => $recursoId === null ? null : (string) $recursoId,
                'paciente_id' => $pacienteId,
                'detalhes' => $detalhes ?: null,
                'ip' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'criado_em' => now(),
            ];

            [$noBanco, $noArquivo] = match (config('services.auditoria.destino')) {
                'banco' => [true, false],
                'ambos' => [true, true],
                default => [false, true],
            };

            if ($noBanco) {
                // Savepoint: se a gravação falhar dentro de uma transação maior, só ela é desfeita.
                DB::transaction(fn () => Auditoria::create($dados));
            }

            if ($noArquivo) {
                // Só grava se a ação for confirmada no banco (rollback não deixa rastro falso).
                DB::afterCommit(fn () => Log::channel('auditoria')->info("{$acao} {$recurso}", [
                    ...$dados,
                    'criado_em' => $dados['criado_em']->toIso8601String(),
                ]));
            }
        } catch (\Throwable $e) {
            // Uma falha na auditoria é registrada, mas não derruba o atendimento.
            report($e);
        }
    }
}
