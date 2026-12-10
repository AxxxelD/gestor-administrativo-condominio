<?php

namespace Database\Factories;

use App\Models\CuentaBancaria;
use App\Models\Pago;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Pago> */
class PagoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'cuenta_bancaria_id' => CuentaBancaria::factory(),
            'fecha_pago' => '2026-11-01',
            'importe_centimos_bs' => 100000,
            'tasa_millonesimas' => 100000000,
            'importe_centavos_usd' => 1000,
            'referencia' => fake()->unique()->uuid(),
            'clave_idempotencia' => fake()->unique()->uuid(),
            'huella_solicitud' => str_repeat('a', 64),
            'estado' => 'posted',
            'creado_por' => Usuario::factory(),
        ];
    }
}
