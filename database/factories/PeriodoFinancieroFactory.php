<?php

namespace Database\Factories;

use App\Models\PeriodoFinanciero;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PeriodoFinanciero> */
class PeriodoFinancieroFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mes' => '2026-11',
            'estado' => 'draft',
            'reserva_puntos_basicos' => 1000,
            'units_count' => 90,
        ];
    }
}
