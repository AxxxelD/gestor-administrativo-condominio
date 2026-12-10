<?php

namespace App\Models;

use Database\Factories\GastoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['cuenta_bancaria_id', 'partida_periodo_id', 'descripcion', 'fecha_pago', 'importe_centimos_bs', 'tasa_millonesimas', 'fuente_tasa', 'fecha_referencia_tasa', 'referencia', 'importe_centavos_usd', 'fondo', 'clave_idempotencia', 'huella_solicitud', 'estado', 'creado_por', 'anulado_por', 'fecha_anulacion', 'motivo_anulacion'])]
class Gasto extends Model
{
    protected $table = 'gastos';

    /** @use HasFactory<GastoFactory> */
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

    public function periodItem(): BelongsTo
    {
        return $this->belongsTo(PartidaPeriodo::class, 'partida_periodo_id');
    }
}
