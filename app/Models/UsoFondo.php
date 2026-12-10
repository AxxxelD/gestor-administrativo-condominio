<?php

namespace App\Models;

use Database\Factories\UsoFondoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['periodo_financiero_id', 'partida_periodo_id', 'tipo', 'importe_centavos_usd', 'fecha_uso', 'responsable_id'])]
class UsoFondo extends Model
{
    protected $table = 'usos_fondo';

    /** @use HasFactory<UsoFondoFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'importe_centavos_usd' => 'integer',
            'fecha_uso' => 'date:Y-m-d',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PeriodoFinanciero::class, 'periodo_financiero_id');
    }

    public function periodItem(): BelongsTo
    {
        return $this->belongsTo(PartidaPeriodo::class, 'partida_periodo_id');
    }
}
