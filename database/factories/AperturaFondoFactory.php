<?php

namespace Database\Factories;

use App\Models\AperturaFondo;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AperturaFondo> */
class AperturaFondoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tipo' => 'reserve',
            'importe_centavos_usd' => 0,
            'fecha' => '2026-01-01',
            'responsable_id' => Usuario::factory(),
        ];
    }
}
