<?php

namespace App\Models;

use Database\Factories\PeriodoFinancieroFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['mes', 'estado', 'reserva_puntos_basicos', 'fecha_vencimiento', 'neto_centavos_usd', 'reserva_centavos_usd', 'total_centavos_usd', 'cuota_unitaria_centavos_usd', 'ajuste_redondeo_centavos_usd', 'units_count', 'copia_partidas', 'fecha_emision', 'emitido_por'])]
class PeriodoFinanciero extends Model
{
    protected $table = 'periodos_financieros';

    /** @use HasFactory<PeriodoFinancieroFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::updating(function (PeriodoFinanciero $periodo): void {
            if ($periodo->getOriginal('estado') === 'issued' && $periodo->isDirty()) {
                throw ValidationException::withMessages(['period' => 'Un período emitido conserva sus importes y conceptos originales.']);
            }
        });
        static::deleting(function (PeriodoFinanciero $periodo): void {
            if ($periodo->estado === 'issued') {
                throw ValidationException::withMessages(['period' => 'Un período emitido conserva su historial.']);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'reserva_puntos_basicos' => 'integer',
            'fecha_vencimiento' => 'date:Y-m-d',
            'neto_centavos_usd' => 'integer',
            'reserva_centavos_usd' => 'integer',
            'total_centavos_usd' => 'integer',
            'cuota_unitaria_centavos_usd' => 'integer',
            'ajuste_redondeo_centavos_usd' => 'integer',
            'units_count' => 'integer',
            'copia_partidas' => 'array',
            'fecha_emision' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PartidaPeriodo::class, 'periodo_financiero_id');
    }

    public function charges(): HasMany
    {
        return $this->hasMany(Cargo::class, 'periodo_financiero_id');
    }

    public function fundUses(): HasMany
    {
        return $this->hasMany(UsoFondo::class, 'periodo_financiero_id');
    }
}
