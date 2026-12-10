<?php

namespace Tests\Feature;

use App\Models\AplicacionCredito;
use App\Models\Cargo;
use App\Models\Configuracion;
use App\Models\CuentaBancaria;
use App\Models\Inmueble;
use App\Models\PartidaPeriodo;
use App\Models\PeriodoFinanciero;
use App\Models\UsoFondo;
use App\Models\Usuario;
use App\Services\ServicioFinanciero;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServicioFinancieroTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_initial_debt_and_credit_are_separate_from_bank_cash(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $debt = Inmueble::factory()->create();
        $credito = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create(['saldo_inicial_centimos_bs' => 400000]);
        $finanzas = app(ServicioFinanciero::class);

        $finanzas->establecerSaldoInicial($debt, 5000, '2026-01-01', $usuario->id);
        $finanzas->establecerSaldoInicial($credito, -2000, '2026-01-01', $usuario->id);

        $this->assertSame(5000, $finanzas->estadoDeCuenta($debt)['debt_usd_cents']);
        $this->assertSame(2000, $finanzas->estadoDeCuenta($credito)['credit_usd_cents']);
        $this->assertSame(400000, $finanzas->saldoBancario($cuenta));
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_issues_equal_ninety_unit_charges_once_with_explicit_rounding_and_a_snapshot(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        Inmueble::factory()->count(90)->create();
        $periodo = PeriodoFinanciero::factory()->create();
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => 100001]);
        $finanzas = app(ServicioFinanciero::class);

        $issued = $finanzas->emitirPeriodo($periodo, $usuario->id);
        $finanzas->emitirPeriodo($periodo, $usuario->id);

        $this->assertSame(100001, $issued->neto_centavos_usd);
        $this->assertSame(10000, $issued->reserva_centavos_usd);
        $this->assertSame(1222, $issued->cuota_unitaria_centavos_usd);
        $this->assertSame(-21, $issued->ajuste_redondeo_centavos_usd);
        $this->assertSame(100001, $issued->copia_partidas[0]['importe_centavos_usd']);
        $this->assertDatabaseCount('cargos', 90);
        $this->assertSame(10000, (int) Cargo::query()->sum('reserva_centavos_usd'));
        $this->assertSame(10, Cargo::query()->where('reserva_centavos_usd', 112)->count());
        $this->assertSame(109980, (int) Cargo::query()->sum('capital_centavos_usd') + (int) Cargo::query()->sum('reserva_centavos_usd'));
        $this->assertSame(0, $finanzas->dashboard()['bank_bs_cents']);
    }

    public function test_issuance_uses_the_configured_property_count_and_preserves_it_on_the_period(): void
    {
        $usuario = Usuario::factory()->superuser()->create();
        $count = Configuracion::create(['clave_configuracion' => 'units_count', 'valor' => 3]);
        Inmueble::factory()->count(2)->create();
        $periodo = PeriodoFinanciero::factory()->create(['fecha_vencimiento' => null, 'reserva_puntos_basicos' => 1000]);
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => 3000]);

        $this->actingAs($usuario)->postJson('/api/periods/'.$periodo->id.'/issue')
            ->assertUnprocessable()->assertJsonValidationErrors('properties');
        $this->assertDatabaseCount('cargos', 0);
        Inmueble::factory()->create();
        $this->postJson('/api/periods/'.$periodo->id.'/issue')->assertOk();
        $count->update(['valor' => 4]);

        $this->assertSame(3, $periodo->refresh()->units_count);
        $this->assertSame(1100, $periodo->cuota_unitaria_centavos_usd);
        $this->assertDatabaseCount('cargos', 3);
        $this->assertSame(300, (int) $periodo->charges()->sum('reserva_centavos_usd'));
    }

    public function test_applies_a_multi_property_transfer_to_oldest_debt_and_keeps_an_advance(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmuebles = Inmueble::factory()->count(2)->create();
        $cuenta = CuentaBancaria::factory()->create();
        $finanzas = app(ServicioFinanciero::class);
        $finanzas->establecerSaldoInicial($inmuebles[0], 2000, '2026-01-01', $usuario->id);
        $cargo = Cargo::factory()->for($inmuebles[0], 'property')->create([
            'clase' => 'period', 'fecha_cargo' => '2026-11-01', 'fecha_vencimiento' => '2026-11-30',
            'capital_centavos_usd' => 1000, 'reserva_centavos_usd' => 100, 'provision_centavos_usd' => 200,
        ]);
        $datos = $this->paymentData($cuenta, [['inmueble_id' => $inmuebles[0]->id, 'importe_centavos_usd' => 2550], ['inmueble_id' => $inmuebles[1]->id, 'importe_centavos_usd' => 1000]], 355000);

        $pago = $finanzas->registrarPago($datos, $usuario->id);
        $retry = $finanzas->registrarPago($datos, $usuario->id);

        $this->assertSame($pago->id, $retry->id);
        $this->assertSame(550, $finanzas->estadoDeCuenta($inmuebles[0])['debt_usd_cents']);
        $this->assertSame(1000, $finanzas->estadoDeCuenta($inmuebles[1])['credit_usd_cents']);
        $this->assertSame(50, $finanzas->saldoFondo('reserve'));
        $this->assertSame(100, $finanzas->saldoFondo('provision'));
        $this->assertSame(355000, $finanzas->saldoBancario($cuenta));
        $this->assertSame(500, (int) $cargo->allocations()->sum('capital_centavos_usd'));
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('creditos_inmueble', 2);
    }

    public function test_issuance_creates_debt_on_actual_emission_without_an_invented_due_date(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmuebles = Inmueble::factory()->count(90)->create();
        $finanzas = app(ServicioFinanciero::class);
        $finanzas->establecerSaldoInicial($inmuebles[0], 2000, '2026-01-01', $usuario->id);
        $periodo = PeriodoFinanciero::factory()->create(['mes' => '2026-10', 'fecha_vencimiento' => null]);
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => 90000]);

        $this->assertSame(2000, $finanzas->estadoDeCuenta($inmuebles[0])['debt_usd_cents']);
        $finanzas->emitirPeriodo($periodo, $usuario->id);
        $cargo = $periodo->charges()->first();
        $this->assertSame('2026-11-12', $cargo->fecha_cargo->toDateString());
        $this->assertNull($cargo->fecha_vencimiento);
        $this->travelTo(now()->setDate(2027, 1, 12));
        $statement = $finanzas->estadoDeCuenta($inmuebles[0]);
        $this->assertSame(3100, $statement['debt_usd_cents']);
        $this->assertSame(0, $statement['overdue_usd_cents']);
    }

    public function test_transfers_keep_the_rate_reference_and_expense_bank_reference(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create(['saldo_inicial_centimos_bs' => 500000]);
        $finanzas = app(ServicioFinanciero::class);
        $metadata = ['fuente_tasa' => 'DolarApi', 'fecha_referencia_tasa' => '2026-11-09'];
        $pago = $finanzas->registrarPago($this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 1000]], 100000) + $metadata, $usuario->id);
        $gasto = $finanzas->registrarGasto($metadata + ['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => '2026-11-10', 'importe_centimos_bs' => 200000, 'tasa_millonesimas' => 100000000, 'referencia' => 'EGRESO-123', 'descripcion' => 'Jardinería', 'fondo' => 'operating', 'clave_idempotencia' => 'expense-metadata'], $usuario->id);

        $this->assertSame('DolarApi', $pago->refresh()->fuente_tasa);
        $this->assertSame('2026-11-09', $pago->fecha_referencia_tasa->toDateString());
        $this->assertSame('DolarApi', $gasto->refresh()->fuente_tasa);
        $this->assertSame('2026-11-09', $gasto->fecha_referencia_tasa->toDateString());
        $this->assertSame('EGRESO-123', $gasto->referencia);
    }

    public function test_advance_is_applied_once_to_future_period_and_void_restores_the_debt_and_funds(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmuebles = Inmueble::factory()->count(90)->create();
        $cuenta = CuentaBancaria::factory()->create();
        $finanzas = app(ServicioFinanciero::class);
        $pago = $finanzas->registrarPago($this->paymentData($cuenta, [['inmueble_id' => $inmuebles[0]->id, 'importe_centavos_usd' => 1500]], 150000), $usuario->id);
        $periodo = PeriodoFinanciero::factory()->create();
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => 90000]);

        $finanzas->emitirPeriodo($periodo, $usuario->id);
        $finanzas->emitirPeriodo($periodo, $usuario->id);

        $this->assertSame(400, $finanzas->estadoDeCuenta($inmuebles[0])['credit_usd_cents']);
        $this->assertSame(100, $finanzas->saldoFondo('reserve'));
        $finanzas->anularPago($pago, 'Transferencia registrada por error', $usuario->id);
        $finanzas->anularPago($pago, 'Transferencia registrada por error', $usuario->id);
        $this->assertSame(1100, $finanzas->estadoDeCuenta($inmuebles[0])['debt_usd_cents']);
        $this->assertSame(0, $finanzas->estadoDeCuenta($inmuebles[0])['credit_usd_cents']);
        $this->assertSame(0, $finanzas->saldoFondo('reserve'));
        $this->assertSame(0, $finanzas->saldoBancario($cuenta));
        $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'estado' => 'voided', 'anulado_por' => $usuario->id]);
        $this->assertSame(1, AplicacionCredito::query()->whereNotNull('fecha_anulacion')->count());
    }

    public function test_void_reapplies_other_available_credit_instead_of_leaving_artificial_debt(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create();
        $finanzas = app(ServicioFinanciero::class);
        $finanzas->establecerSaldoInicial($inmueble, 1000, '2026-01-01', $usuario->id);
        $first = $finanzas->registrarPago($this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 1000]], 100000), $usuario->id);
        $finanzas->registrarPago($this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 1000]], 100000, 'second'), $usuario->id);

        $finanzas->anularPago($first, 'Duplicado de comprobante', $usuario->id);

        $this->assertSame(0, $finanzas->estadoDeCuenta($inmueble)['balance_usd_cents']);
        $this->assertSame(0, $finanzas->estadoDeCuenta($inmueble)['credit_usd_cents']);
        $this->assertSame(100000, $finanzas->saldoBancario($cuenta));
    }

    public function test_negative_provision_line_uses_the_fund_without_moving_bank_cash(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        Inmueble::factory()->count(90)->create();
        $cuenta = CuentaBancaria::factory()->create(['saldo_inicial_centimos_bs' => 1000000]);
        $periodo = PeriodoFinanciero::factory()->create();
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => 90000]);
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => -9000, 'es_provision' => true]);
        $finanzas = app(ServicioFinanciero::class);
        $finanzas->establecerAperturaFondo('provision', 10000, '2026-01-01', $usuario->id);

        $issued = $finanzas->emitirPeriodo($periodo, $usuario->id);

        $this->assertSame(81000, $issued->neto_centavos_usd);
        $this->assertSame(1000, $finanzas->saldoFondo('provision'));
        $this->assertSame(1000000, $finanzas->saldoBancario($cuenta));
        $this->assertSame(9000, (int) UsoFondo::query()->sum('importe_centavos_usd'));
    }

    public function test_paying_an_actual_expense_changes_bank_and_reserve_once_and_can_be_voided(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $cuenta = CuentaBancaria::factory()->create(['saldo_inicial_centimos_bs' => 500000]);
        $finanzas = app(ServicioFinanciero::class);
        $finanzas->establecerAperturaFondo('reserve', 5000, '2026-01-01', $usuario->id);
        $datos = ['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => '2026-11-10', 'importe_centimos_bs' => 200000,
            'tasa_millonesimas' => 100000000, 'descripcion' => 'Reparación de portón', 'fondo' => 'reserve', 'clave_idempotencia' => 'expense-1'];

        $gasto = $finanzas->registrarGasto($datos, $usuario->id);
        $finanzas->registrarGasto($datos, $usuario->id);

        $this->assertSame(300000, $finanzas->saldoBancario($cuenta));
        $this->assertSame(3000, $finanzas->saldoFondo('reserve'));
        $this->assertDatabaseCount('gastos', 1);
        $finanzas->anularGasto($gasto, 'Comprobante incorrecto', $usuario->id);
        $this->assertSame(500000, $finanzas->saldoBancario($cuenta));
        $this->assertSame(5000, $finanzas->saldoFondo('reserve'));
    }

    public function test_rejects_a_split_mismatch_without_recording_cash(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create();
        try {
            app(ServicioFinanciero::class)->registrarPago($this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 999]], 100000), $usuario->id);
            $this->fail('La distribución incorrecta fue aceptada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('splits', $exception->errors());
        }

        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('creditos_inmueble', 0);
    }

    public function test_rejects_mutating_an_issued_period_item(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        Inmueble::factory()->count(90)->create();
        $periodo = PeriodoFinanciero::factory()->create();
        $item = PartidaPeriodo::factory()->for($periodo, 'period')->create();
        app(ServicioFinanciero::class)->emitirPeriodo($periodo, $usuario->id);

        $this->expectException(ValidationException::class);
        $item->update(['importe_centavos_usd' => 1]);
    }

    public function test_rejects_insufficient_provisions_and_rolls_back_period_issuance(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        Inmueble::factory()->count(90)->create();
        $periodo = PeriodoFinanciero::factory()->create();
        PartidaPeriodo::factory()->for($periodo, 'period')->create();
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => -1000, 'es_provision' => true]);
        try {
            app(ServicioFinanciero::class)->emitirPeriodo($periodo, $usuario->id);
            $this->fail('Se permitió usar un fondo sin saldo.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $this->assertSame('draft', $periodo->refresh()->estado);
        $this->assertDatabaseCount('cargos', 0);
        $this->assertDatabaseCount('usos_fondo', 0);
    }

    public function test_rejects_a_changed_idempotent_request_and_duplicate_bank_reference(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create();
        $finanzas = app(ServicioFinanciero::class);
        $datos = $this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 1000]], 100000);
        $finanzas->registrarPago($datos, $usuario->id);

        try {
            $finanzas->registrarPago(array_replace($datos, ['referencia' => 'changed']), $usuario->id);
            $this->fail('Se aceptó cambiar una solicitud previamente registrada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('clave_idempotencia', $exception->errors());
        }
        try {
            $finanzas->registrarPago(array_replace($datos, ['clave_idempotencia' => 'another-key']), $usuario->id);
            $this->fail('Se aceptó una referencia bancaria duplicada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('referencia', $exception->errors());
        }

        $this->assertDatabaseCount('pagos', 1);
        $this->assertSame(100000, $finanzas->saldoBancario($cuenta));
    }

    public function test_rejects_voiding_cash_already_spent_and_restores_the_payment_atomically(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create();
        $finanzas = app(ServicioFinanciero::class);
        $pago = $finanzas->registrarPago($this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 1000]], 100000), $usuario->id);
        $finanzas->registrarGasto(['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => '2026-11-10', 'importe_centimos_bs' => 80000,
            'tasa_millonesimas' => 100000000, 'descripcion' => 'Servicio pagado', 'fondo' => 'operating', 'clave_idempotencia' => 'expense-1'], $usuario->id);

        try {
            $finanzas->anularPago($pago, 'Comprobante equivocado', $usuario->id);
            $this->fail('Se anuló un pago que ya financió un egreso.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->assertSame('posted', $pago->refresh()->estado);
        $this->assertSame(20000, $finanzas->saldoBancario($cuenta));
        $this->assertSame(1000, $finanzas->estadoDeCuenta($inmueble)['credit_usd_cents']);
    }

    public function test_rejects_future_payments_and_payments_before_opening(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create(['fecha_apertura' => '2026-11-10']);
        $finanzas = app(ServicioFinanciero::class);
        $datos = $this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 1000]], 100000);
        try {
            $finanzas->registrarPago(array_replace($datos, ['fecha_pago' => '2026-11-13']), $usuario->id);
            $this->fail('Se registró un pago futuro.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fecha_pago', $exception->errors());
        }
        try {
            $finanzas->registrarPago(array_replace($datos, ['fecha_pago' => '2026-11-09']), $usuario->id);
            $this->fail('Se registró un pago anterior a la apertura bancaria.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cuenta_bancaria_id', $exception->errors());
        }

        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_backdated_expense_cannot_create_an_intermediate_negative_bank_balance(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create(['saldo_inicial_centimos_bs' => 100000]);
        $finanzas = app(ServicioFinanciero::class);
        $finanzas->registrarGasto(['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => '2026-11-05', 'importe_centimos_bs' => 80000,
            'tasa_millonesimas' => 100000000, 'descripcion' => 'Servicio pagado', 'fondo' => 'operating', 'clave_idempotencia' => 'expense-1'], $usuario->id);
        $finanzas->registrarPago($this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 1000]], 100000), $usuario->id);

        try {
            $finanzas->registrarGasto(['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => '2026-11-01', 'importe_centimos_bs' => 50000,
                'tasa_millonesimas' => 100000000, 'descripcion' => 'Egreso antiguo', 'fondo' => 'operating', 'clave_idempotencia' => 'expense-2'], $usuario->id);
            $this->fail('Se aceptó dejar negativo el saldo del 5 de noviembre.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('fecha_pago', $exception->errors());
        }

        $this->assertDatabaseCount('gastos', 1);
        $this->assertSame(120000, $finanzas->saldoBancario($cuenta));
    }

    public function test_distributes_reserve_and_provision_remainders_within_each_equal_charge(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmuebles = Inmueble::factory()->count(90)->create();
        $cuenta = CuentaBancaria::factory()->create();
        $periodo = PeriodoFinanciero::factory()->create();
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => 9]);
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => 9081, 'es_provision' => true]);
        $finanzas = app(ServicioFinanciero::class);

        $issued = $finanzas->emitirPeriodo($periodo, $usuario->id);
        $splits = $inmuebles->map(fn (Inmueble $inmueble): array => ['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 111])->all();
        $finanzas->registrarPago(array_replace($this->paymentData($cuenta, $splits, 999000), ['fecha_pago' => '2026-11-12']), $usuario->id);

        $this->assertSame(-9, $issued->ajuste_redondeo_centavos_usd);
        $this->assertSame(909, (int) $issued->charges->sum('reserva_centavos_usd'));
        $this->assertSame(9081, (int) $issued->charges->sum('provision_centavos_usd'));
        $this->assertSame(9, $issued->charges->where('capital_centavos_usd', 100)->count());
        $this->assertSame(81, $issued->charges->where('provision_centavos_usd', 101)->count());
        foreach ($issued->charges as $cargo) {
            $this->assertSame(111, $cargo->capital_centavos_usd + $cargo->reserva_centavos_usd);
            $this->assertLessThanOrEqual($cargo->capital_centavos_usd, $cargo->provision_centavos_usd);
        }
        $this->assertSame(909, $finanzas->saldoFondo('reserve'));
        $this->assertSame(9081, $finanzas->saldoFondo('provision'));
    }

    public function test_rejects_rounding_that_would_reduce_the_requested_provision(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        Inmueble::factory()->count(90)->create();
        $periodo = PeriodoFinanciero::factory()->create();
        PartidaPeriodo::factory()->for($periodo, 'period')->create(['importe_centavos_usd' => 9090, 'es_provision' => true]);

        try {
            app(ServicioFinanciero::class)->emitirPeriodo($periodo, $usuario->id);
            $this->fail('Se emitió una provisión reducida por redondeo.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Aumenta el importe operativo', $exception->errors()['items'][0]);
        }

        $this->assertSame('draft', $periodo->refresh()->estado);
        $this->assertDatabaseCount('cargos', 0);
        $this->assertDatabaseCount('usos_fondo', 0);
    }

    public function test_an_annulled_transfer_can_be_corrected_using_the_same_bank_reference(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 12));
        $usuario = Usuario::factory()->create();
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create();
        $finanzas = app(ServicioFinanciero::class);
        $datos = $this->paymentData($cuenta, [['inmueble_id' => $inmueble->id, 'importe_centavos_usd' => 1000]], 100000);
        $original = $finanzas->registrarPago($datos, $usuario->id);
        $finanzas->anularPago($original, 'Corregir distribución', $usuario->id);
        $datos['clave_idempotencia'] = 'correccion';
        $corrected = $finanzas->registrarPago($datos, $usuario->id);
        $this->assertNotSame($original->id, $corrected->id);
        $this->assertSame($corrected->id, $finanzas->registrarPago($datos, $usuario->id)->id);
        $this->assertSame(100000, $finanzas->saldoBancario($cuenta));
        $this->assertDatabaseCount('pagos', 2);
    }

    /** @param array<int, array{inmueble_id: int, importe_centavos_usd: int}> $splits */
    private function paymentData(CuentaBancaria $cuenta, array $splits, int $bsCents, string $key = 'payment-1'): array
    {
        return ['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => '2026-11-10', 'importe_centimos_bs' => $bsCents,
            'tasa_millonesimas' => 100000000, 'referencia' => $key, 'clave_idempotencia' => $key, 'splits' => $splits];
    }
}
