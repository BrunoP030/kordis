<?php

namespace App\Support;

use App\Models\Patient;

/** Identificador reduzido de paciente (LGPD): iniciais + prontuário, sem o nome completo. */
class Identificador
{
    /** "Maria das Graças Oliveira" (id 1) => "M.G.O. · Pront. 1" (sempre <= 30 caracteres). */
    public static function paciente(Patient $paciente): string
    {
        $iniciais = collect(preg_split('/\s+/u', trim($paciente->nome_completo)))
            ->reject(fn ($parte) => in_array(mb_strtolower($parte), ['da', 'das', 'de', 'do', 'dos', 'e'], true))
            ->map(fn ($parte) => mb_strtoupper(mb_substr($parte, 0, 1)) . '.')
            ->take(5)
            ->implode('');

        return mb_substr("{$iniciais} · Pront. {$paciente->id}", 0, 30);
    }
}
