<?php

namespace App\Models;

use Database\Factories\CargoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['inmueble_id', 'periodo_financiero_id', 'clase', 'descripcion', 'fecha_cargo', 'fecha_vencimiento', 'capital_centavos_usd', 'reserva_centavos_usd', 'provision_centavos_usd', 'creado_por'])]
class Cargo extends Model
{
    protected $table = 'cargos';

    /** @use HasFactory<CargoFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fecha_cargo' => 'date:Y-m-d',
            'fecha_vencimiento' => 'date:Y-m-d',
            'capital_centavos_usd' => 'integer',
            'reserva_centavos_usd' => 'integer',
            'provision_centavos_usd' => 'integer',
            'copia_documento' => 'array',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Inmueble::class, 'inmueble_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PeriodoFinanciero::class, 'periodo_financiero_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(AplicacionCredito::class, 'cargo_id');
    }
}
