<?php

namespace Database\Factories;

use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\Persona;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Ocupacion> */
class OcupacionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'inmueble_id' => Inmueble::factory(),
            'persona_id' => Persona::factory(),
            'vinculo' => 'owner',
            'fecha_inicio' => '2026-01-01',
        ];
    }
}
