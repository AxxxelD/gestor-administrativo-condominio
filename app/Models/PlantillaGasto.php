<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlantillaGasto extends Model
{
    protected $table = 'plantillas_gasto';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['importe_centavos_usd' => 'integer', 'recurrente' => 'boolean', 'activo' => 'boolean', 'es_provision' => 'boolean'];
    }
}
