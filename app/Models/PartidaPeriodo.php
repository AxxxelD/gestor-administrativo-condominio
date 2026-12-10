<?php

namespace App\Models;

use Database\Factories\PartidaPeriodoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

#[Fillable(['periodo_financiero_id', 'categoria', 'descripcion', 'importe_centavos_usd', 'es_provision', 'plantilla_gasto_id', 'fecha_servicio', 'ruta_adjunto', 'nombre_adjunto'])]
class PartidaPeriodo extends Model
{
    protected $table = 'partidas_periodo';

    /** @use HasFactory<PartidaPeriodoFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        $checkPeriod = function (PartidaPeriodo $item): void {
            $periodIds = array_filter([$item->periodo_financiero_id, $item->getOriginal('periodo_financiero_id')]);
            if (PeriodoFinanciero::query()->whereIn('id', $periodIds)->where('estado', 'issued')->exists()) {
                throw ValidationException::withMessages(['items' => 'Los conceptos de un período emitido son inmutables.']);
            }
        };
        static::saving($checkPeriod);
        static::deleting($checkPeriod);
    }

    protected function casts(): array
    {
        return [
            'importe_centavos_usd' => 'integer',
            'es_provision' => 'boolean',
            'fecha_servicio' => 'date:Y-m-d',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PeriodoFinanciero::class, 'periodo_financiero_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Gasto::class, 'partida_periodo_id');
    }
}
