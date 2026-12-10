<?php

namespace App\Models;

use Database\Factories\ReportePagoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportePago extends Model
{
    protected $table = 'reportes_pago';

    public const EARLIEST_PAID_ON = '2026-01-01';

    /** @use HasFactory<ReportePagoFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['ruta_comprobante'];

    protected $appends = ['proof_available'];

    protected function casts(): array
    {
        return ['vencimiento_comprobante' => 'datetime', 'fecha_eliminacion_comprobante' => 'datetime'];
    }

    public function getProofAvailableAttribute(): bool
    {
        return $this->fecha_eliminacion_comprobante === null && ($this->vencimiento_comprobante === null || $this->vencimiento_comprobante->isFuture());
    }

    protected $attributes = ['estado' => 'pending'];

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id');
    }

    public function resident(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'reportado_por');
    }
}
