<?php

namespace Database\Factories;

use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Persona> */
class PersonaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nombre' => fake()->name(),
            'numero_identidad' => fake()->unique()->numerify('V-########'),
            'email' => fake()->safeEmail(),
            'telefono' => '04140000000',
        ];
    }
}
