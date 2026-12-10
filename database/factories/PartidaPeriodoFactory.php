<?php

namespace Database\Factories;

use App\Models\PartidaPeriodo;
use App\Models\PeriodoFinanciero;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PartidaPeriodo> */
class PartidaPeriodoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'periodo_financiero_id' => PeriodoFinanciero::factory(),
            'categoria' => 'sector_fixed',
            'descripcion' => 'Servicio de vigilancia',
            'importe_centavos_usd' => 90000,
            'es_provision' => false,
        ];
    }
}
