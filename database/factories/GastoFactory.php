<?php

namespace Database\Factories;

use App\Models\CuentaBancaria;
use App\Models\Gasto;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Gasto> */
class GastoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cuenta_bancaria_id' => CuentaBancaria::factory(),
            'descripcion' => 'Pago de vigilancia',
            'fecha_pago' => '2026-11-01',
            'importe_centimos_bs' => 100000,
            'tasa_millonesimas' => 100000000,
            'importe_centavos_usd' => 1000,
            'fondo' => 'operating',
            'clave_idempotencia' => fake()->unique()->uuid(),
            'huella_solicitud' => str_repeat('a', 64),
            'estado' => 'posted',
            'creado_por' => Usuario::factory(),
        ];
    }
}
