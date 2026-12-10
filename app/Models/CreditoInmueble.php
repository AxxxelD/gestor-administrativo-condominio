<?php

namespace App\Models;

use Database\Factories\CreditoInmuebleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['inmueble_id', 'pago_id', 'importe_centavos_usd', 'fecha_abono', 'clase', 'estado', 'creado_por'])]
class CreditoInmueble extends Model
{
    protected $table = 'creditos_inmueble';

    /** @use HasFactory<CreditoInmuebleFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'importe_centavos_usd' => 'integer',
            'fecha_abono' => 'date:Y-m-d',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Inmueble::class, 'inmueble_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(AplicacionCredito::class, 'credito_inmueble_id');
    }
}
