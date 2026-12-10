<?php

namespace Database\Factories;

use App\Models\CreditoInmueble;
use App\Models\Inmueble;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CreditoInmueble> */
class CreditoInmuebleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'inmueble_id' => Inmueble::factory(),
            'importe_centavos_usd' => 1000,
            'fecha_abono' => '2026-01-01',
            'clase' => 'opening',
            'estado' => 'active',
        ];
    }
}
