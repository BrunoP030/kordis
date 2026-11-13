<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Floor extends Model
{
    protected $table = 'floors';

    /** ativo: 0 = Não, 1 = Sim */
    protected $fillable = ['nome', 'numero_andar', 'ativo'];

    protected function casts(): array
    {
        return ['numero_andar' => 'integer', 'ativo' => 'integer'];
    }

    public function sectors()
    {
        return $this->hasMany(Sector::class, 'floor_id');
    }
}
