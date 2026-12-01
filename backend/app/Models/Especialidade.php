<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Especialidade extends Model
{
    protected $table = 'especialidades';

    /** ativo: 0 = Não, 1 = Sim */
    protected $fillable = ['nome', 'descricao', 'ativo'];

    protected function casts(): array
    {
        return ['ativo' => 'integer'];
    }

    public function salas()
    {
        return $this->hasMany(SurgicalRoom::class, 'especialidade_id');
    }

    public function funcionarios()
    {
        return $this->hasMany(Funcionario::class, 'especialidade_id');
    }
}
