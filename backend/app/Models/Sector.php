<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sector extends Model
{
    protected $table = 'sectors';

    public const TIPOS = ['internacao', 'cirurgico', 'uti', 'apoio'];

    /** ativo: 0 = Não, 1 = Sim */
    protected $fillable = ['floor_id', 'nome', 'sigla', 'tipo', 'capacidade_leitos', 'ativo'];

    protected function casts(): array
    {
        return ['capacidade_leitos' => 'integer', 'ativo' => 'integer'];
    }

    public function floor()
    {
        return $this->belongsTo(Floor::class, 'floor_id');
    }

    public function beds()
    {
        return $this->hasMany(Bed::class, 'sector_id');
    }

    public function surgicalRooms()
    {
        return $this->hasMany(SurgicalRoom::class, 'sector_id');
    }
}
