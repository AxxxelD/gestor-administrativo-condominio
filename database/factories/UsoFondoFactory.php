<?php

namespace Database\Factories;

use App\Models\PartidaPeriodo;
use App\Models\PeriodoFinanciero;
use App\Models\UsoFondo;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UsoFondo> */
class UsoFondoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'periodo_financiero_id' => PeriodoFinanciero::factory(),
            'partida_periodo_id' => PartidaPeriodo::factory(),
            'tipo' => 'provision',
            'importe_centavos_usd' => 1000,
            'fecha_uso' => '2026-11-01',
            'responsable_id' => Usuario::factory(),
        ];
    }
}
