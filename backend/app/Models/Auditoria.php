<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Registro do log de auditoria. Somente inserção (o banco também recusa UPDATE e DELETE). */
class Auditoria extends Model
{
    protected $table = 'auditoria';

    public $timestamps = false;

    protected $fillable = [
        'usuario_id', 'usuario_nome', 'perfil', 'acao', 'recurso', 'recurso_id',
        'paciente_id', 'detalhes', 'ip', 'user_agent', 'criado_em',
    ];

    protected function casts(): array
    {
        return ['detalhes' => 'array', 'criado_em' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Registros de auditoria não podem ser alterados.'));
        static::deleting(fn () => throw new LogicException('Registros de auditoria não podem ser apagados.'));
    }
}
