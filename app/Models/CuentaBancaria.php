<?php

namespace App\Models;

use Database\Factories\CuentaBancariaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['nombre', 'saldo_inicial_centimos_bs', 'fecha_apertura', 'activo'])]
class CuentaBancaria extends Model
{
    protected $table = 'cuentas_bancarias';

    /** @use HasFactory<CuentaBancariaFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'saldo_inicial_centimos_bs' => 'integer',
            'fecha_apertura' => 'date:Y-m-d',
            'activo' => 'boolean',
        ];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Pago::class, 'cuenta_bancaria_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Gasto::class, 'cuenta_bancaria_id');
    }
}
