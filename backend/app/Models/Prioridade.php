<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prioridade extends Model
{
    protected $table = 'prioridades';

    // Usadas pelo sistema (cor da tag no card e prioridade padrão das tarefas automáticas).
    public const CRITICA = 'Crítica';
    public const ALTA = 'Alta';
    public const MEDIA = 'Média';
    public const BAIXA = 'Baixa';

    protected $fillable = ['nome'];
}
