<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TasaCambio extends Model
{
    protected $table = 'tasas_cambio';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tasa_millonesimas' => 'integer', 'fecha_consulta' => 'datetime'];
    }
}
