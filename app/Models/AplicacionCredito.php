<?php

namespace App\Models;

use Database\Factories\AplicacionCreditoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['credito_inmueble_id', 'cargo_id', 'capital_centavos_usd', 'reserva_centavos_usd', 'provision_centavos_usd', 'fecha_aplicacion', 'fecha_anulacion'])]
class AplicacionCredito extends Model
{
    protected $table = 'aplicaciones_credito';

    /** @use HasFactory<AplicacionCreditoFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'capital_centavos_usd' => 'integer',
            'reserva_centavos_usd' => 'integer',
            'provision_centavos_usd' => 'integer',
            'fecha_aplicacion' => 'date:Y-m-d',
            'fecha_anulacion' => 'datetime',
        ];
    }

    public function credit(): BelongsTo
    {
        return $this->belongsTo(CreditoInmueble::class, 'credito_inmueble_id');
    }

    public function charge(): BelongsTo
    {
        return $this->belongsTo(Cargo::class, 'cargo_id');
    }
}
