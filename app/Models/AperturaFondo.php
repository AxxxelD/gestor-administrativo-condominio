<?php

namespace App\Models;

use Database\Factories\AperturaFondoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tipo', 'importe_centavos_usd', 'fecha', 'responsable_id'])]
class AperturaFondo extends Model
{
    protected $table = 'aperturas_fondo';

    /** @use HasFactory<AperturaFondoFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'importe_centavos_usd' => 'integer',
            'fecha' => 'date:Y-m-d',
        ];
    }
}
