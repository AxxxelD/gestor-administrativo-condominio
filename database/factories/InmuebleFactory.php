<?php

namespace Database\Factories;

use App\Models\Inmueble;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Inmueble> */
class InmuebleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'codigo' => fake()->unique()->numerify('TH ##-###'),
            'estado_ocupacion' => 'occupied',
            'activo' => true,
        ];
    }
}
