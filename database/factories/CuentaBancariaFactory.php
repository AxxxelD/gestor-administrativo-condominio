<?php

namespace Database\Factories;

use App\Models\CuentaBancaria;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CuentaBancaria> */
class CuentaBancariaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => fake()->company(),
            'saldo_inicial_centimos_bs' => 0,
            'activo' => true,
        ];
    }
}
