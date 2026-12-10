<?php

namespace App\Models;

use Database\Factories\OcupacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['inmueble_id', 'persona_id', 'vinculo', 'responsable_pago', 'fecha_inicio', 'fecha_fin'])]
class Ocupacion extends Model
{
    protected $table = 'ocupaciones';

    /** @use HasFactory<OcupacionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'responsable_pago' => 'boolean',
            'fecha_inicio' => 'date:Y-m-d',
            'fecha_fin' => 'date:Y-m-d',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Inmueble::class, 'inmueble_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id');
    }
}
