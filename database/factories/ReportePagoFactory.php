<?php

namespace Database\Factories;

use App\Models\CuentaBancaria;
use App\Models\Inmueble;
use App\Models\ReportePago;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReportePago>
 */
class ReportePagoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inmueble_id' => Inmueble::factory(),
            'reportado_por' => fn (array $attributes): int => Usuario::factory()->create(['rol' => 'resident', 'ids_inmuebles' => [$attributes['inmueble_id']]])->id,
            'cuenta_bancaria_id' => CuentaBancaria::factory(),
            'fecha_pago' => today()->toDateString(),
            'referencia' => fake()->unique()->uuid(),
            'importe_centimos_bs' => 100000,
            'tasa_millonesimas' => 100000000,
            'importe_centavos_usd' => 1000,
            'fuente_tasa' => 'BCV',
            'fecha_referencia_tasa' => today()->toDateString(),
            'ruta_comprobante' => 'payment-proofs/'.fake()->uuid().'.png',
        ];
    }
}
