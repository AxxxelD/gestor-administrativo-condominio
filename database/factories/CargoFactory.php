<?php

namespace Database\Factories;

use App\Models\Cargo;
use App\Models\Inmueble;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Cargo> */
class CargoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'inmueble_id' => Inmueble::factory(),
            'clase' => 'opening',
            'descripcion' => 'Deuda inicial',
            'fecha_cargo' => '2026-01-01',
            'fecha_vencimiento' => '2026-01-01',
            'capital_centavos_usd' => 10000,
            'reserva_centavos_usd' => 0,
            'provision_centavos_usd' => 0,
        ];
    }
}
