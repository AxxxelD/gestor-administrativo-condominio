<?php

namespace App\Models;

use Database\Factories\PagoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['cuenta_bancaria_id', 'fecha_pago', 'importe_centimos_bs', 'tasa_millonesimas', 'fuente_tasa', 'fecha_referencia_tasa', 'importe_centavos_usd', 'referencia', 'clave_idempotencia', 'huella_solicitud', 'estado', 'creado_por', 'anulado_por', 'fecha_anulacion', 'motivo_anulacion'])]
class Pago extends Model
{
    protected $table = 'pagos';

    /** @use HasFactory<PagoFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fecha_pago' => 'date:Y-m-d',
            'importe_centimos_bs' => 'integer',
            'tasa_millonesimas' => 'integer',
            'fecha_referencia_tasa' => 'date:Y-m-d',
            'importe_centavos_usd' => 'integer',
            'fecha_anulacion' => 'datetime',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(CuentaBancaria::class, 'cuenta_bancaria_id');
    }

    public function credits(): HasMany
    {
        return $this->hasMany(CreditoInmueble::class, 'pago_id');
    }
}
