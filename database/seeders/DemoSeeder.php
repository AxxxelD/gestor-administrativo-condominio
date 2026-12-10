<?php

namespace Database\Seeders;

use App\Models\Configuracion;
use App\Models\CuentaBancaria;
use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\PartidaPeriodo;
use App\Models\PeriodoFinanciero;
use App\Models\Persona;
use App\Models\PlantillaGasto;
use App\Models\TasaCambio;
use App\Models\Usuario;
use App\Services\ServicioFinanciero;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException('Los datos de demostración se crean únicamente en local o pruebas.');
        }
        if (Inmueble::exists()) {
            $this->command?->warn('Ya existen inmuebles. Se conservaron los datos actuales.');

            return;
        }
        $password = Str::random(20);
        DB::transaction(function () use ($password): void {
            $finanzas = app(ServicioFinanciero::class);
            $start = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
            $paid = now()->subMonthNoOverflow()->startOfMonth()->addDays(5)->toDateString();
            $hoy = now()->toDateString();
            $admin = Usuario::firstOrCreate(['email' => 'admin@condominio.test'], ['nombre' => 'Administradora de demostración', 'password' => $password, 'rol' => 'admin', 'activo' => true]);
            Usuario::firstOrCreate(['email' => 'super@condominio.test'], ['nombre' => 'Superusuario de demostración', 'password' => $password, 'rol' => 'superuser', 'activo' => true]);
            Configuracion::firstOrCreate(['clave_configuracion' => 'condominium_name'], ['valor' => 'Terrazas del Atlántico · Sector C']);
            Configuracion::updateOrCreate(['clave_configuracion' => 'demo'], ['valor' => true]);
            Configuracion::updateOrCreate(['clave_configuracion' => 'bank_instructions'], ['valor' => 'Datos de demostración. Registra la cuenta bancaria real antes de emitir documentos para uso operativo.']);
            $cuenta = CuentaBancaria::create(['nombre' => 'Banco Caroní · Demostración', 'saldo_inicial_centimos_bs' => 75000000, 'fecha_apertura' => $start, 'activo' => true]);
            $finanzas->establecerAperturaFondo('reserve', 50000, $start, $admin->id);
            $finanzas->establecerAperturaFondo('provision', 36000, $start, $admin->id);
            $inmuebles = collect();
            for ($index = 1; $index <= 90; $index++) {
                $codigo = str_pad((string) $index, 3, '0', STR_PAD_LEFT);
                $inmueble = Inmueble::create(['codigo' => 'TH DEMO-'.$codigo, 'estado_ocupacion' => $index % 8 === 0 ? 'rented' : 'occupied', 'activo' => true]);
                $inmuebles->push($inmueble);
                $persona = Persona::create(['nombre' => 'Propietario de prueba '.$codigo, 'numero_identidad' => 'DEMO-'.$codigo, 'email' => 'vecino'.$codigo.'@example.test', 'telefono' => '']);
                Ocupacion::create(['inmueble_id' => $inmueble->id, 'persona_id' => $persona->id, 'vinculo' => 'owner', 'fecha_inicio' => $start]);
                if ($index % 8 !== 0) {
                    Ocupacion::create(['inmueble_id' => $inmueble->id, 'persona_id' => $persona->id, 'vinculo' => 'resident', 'fecha_inicio' => $start]);
                }
            }
            $finanzas->establecerSaldoInicial($inmuebles[0], 3000, $start, $admin->id);
            $finanzas->establecerSaldoInicial($inmuebles[1], -2000, $start, $admin->id);
            Usuario::firstOrCreate(['email' => 'vecino@condominio.test'], ['nombre' => 'Vecino de demostración', 'password' => $password, 'rol' => 'resident', 'activo' => true, 'ids_inmuebles' => [$inmuebles[0]->id]]);
            $anterior = PeriodoFinanciero::create(['mes' => substr($start, 0, 7), 'estado' => 'draft', 'reserva_puntos_basicos' => 1000]);
            PartidaPeriodo::create(['periodo_financiero_id' => $anterior->id, 'descripcion' => 'Servicios del período · ejemplo', 'categoria' => 'sector_fixed', 'importe_centavos_usd' => 90000, 'es_provision' => false]);
            $finanzas->emitirPeriodo($anterior, $admin->id);
            $finanzas->registrarPago(['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => $paid, 'importe_centimos_bs' => 250000, 'tasa_millonesimas' => 100000000, 'referencia' => 'DEMO-TRANSFERENCIA-001', 'clave_idempotencia' => (string) Str::uuid(), 'splits' => [['inmueble_id' => $inmuebles[0]->id, 'importe_centavos_usd' => 2500]]], $admin->id);
            $finanzas->registrarGasto(['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => $paid, 'importe_centimos_bs' => 1200000, 'tasa_millonesimas' => 100000000, 'descripcion' => 'Mantenimiento de áreas verdes · ejemplo', 'fondo' => 'operating', 'clave_idempotencia' => (string) Str::uuid()], $admin->id);
            foreach ([$paid, $hoy] as $date) {
                TasaCambio::create(['fecha' => $date, 'tasa_millonesimas' => 100000000, 'fecha_referencia' => $date, 'fuente' => 'Demostración · tasa ficticia', 'fecha_consulta' => now()]);
            }
            $periodo = PeriodoFinanciero::create(['mes' => now()->format('Y-m'), 'estado' => 'draft', 'reserva_puntos_basicos' => 1000]);
            $items = [
                ['sector_fixed', 'Mantenimiento áreas verdes y calles internas', 12000],
                ['sector_fixed', 'Gestión administrativa', 15000],
                ['sector_fixed', 'Comisiones bancarias', 4172],
                ['sector_fixed', 'Intereses bancarios', -235],
                ['sector_variable', 'Instalación de 4 lámparas Capri', 4000],
                ['sector_variable', 'Montar acrílicos y tapas en 3 postes', 1500],
                ['sector_variable', 'Provisión cabezales de luminarias · cuota 1/4', -18000, true],
                ['sector_variable', 'Provisión cabezales de luminarias · cuota 2/4', -18000, true],
                ['sector_variable', '2 cabezales de luminarias · cuota 1/4', 21152],
                ['sector_variable', '2 cabezales de luminarias · cuota 2/4', 21153],
                ['sector_variable', 'Flete de un cabezal', 938],
                ['sector_variable', 'Flete de tres cabezales', 2334],
                ['sector_variable', 'Brochas de pintura', 450],
                ['sector_variable', 'Materiales y pintura azul', 4400],
                ['sector_variable', 'Pintura blanca', 10914],
                ['common_fixed', 'Servicio de vigilancia', 57663],
                ['common_fixed', 'Mantenimiento entrada principal', 580],
                ['common_fixed', 'Mantenimiento piscina', 4644],
                ['common_fixed', 'Mantenimiento parque', 6540],
                ['common_fixed', 'Mantenimiento terreno y cancha', 7547],
                ['common_fixed', 'Servicio privado de aseo domiciliario', 16989],
                ['common_fixed', 'Hidrobolívar', 1296],
                ['common_fixed', 'Corpoelec', 329],
                ['common_fixed', 'Recarga telefónica portón de entrada', 140],
                ['common_fixed', 'Recarga telefónica portón de salida', 140],
                ['common_fixed', 'Recarga telefónica garita principal', 18],
                ['common_fixed', 'Recolección de maleza', 3096],
            ];
            foreach ($items as $item) {
                $plantilla = PlantillaGasto::create(['categoria' => $item[0], 'descripcion' => $item[1], 'importe_centavos_usd' => $item[2], 'es_provision' => $item[3] ?? false, 'recurrente' => str_ends_with($item[0], '_fixed'), 'activo' => true]);
                PartidaPeriodo::create($plantilla->only(['categoria', 'descripcion', 'importe_centavos_usd', 'es_provision']) + ['periodo_financiero_id' => $periodo->id, 'plantilla_gasto_id' => $plantilla->id, 'fecha_servicio' => $start]);
            }
        });
        $this->command?->info('Demostración creada. Cuentas: super@condominio.test, admin@condominio.test, vecino@condominio.test');
        $this->command?->info('Contraseña inicial de las cuentas nuevas: '.$password);
    }
}
