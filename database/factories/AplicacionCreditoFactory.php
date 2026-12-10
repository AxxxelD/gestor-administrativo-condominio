<?php

namespace Database\Factories;

use App\Models\AplicacionCredito;
use App\Models\Cargo;
use App\Models\CreditoInmueble;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AplicacionCredito> */
class AplicacionCreditoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'credito_inmueble_id' => CreditoInmueble::factory(),
            'cargo_id' => Cargo::factory(),
            'capital_centavos_usd' => 1000,
            'reserva_centavos_usd' => 0,
            'provision_centavos_usd' => 0,
            'fecha_aplicacion' => '2026-11-01',
        ];
    }
}
