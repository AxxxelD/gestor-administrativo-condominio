<?php

namespace App\Services;

use App\Models\AperturaFondo;
use App\Models\AplicacionCredito;
use App\Models\Configuracion;
use App\Models\CuentaBancaria;
use App\Models\Gasto;
use App\Models\Inmueble;
use App\Models\Pago;
use App\Models\PeriodoFinanciero;
use App\Models\UsoFondo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ServicioFinanciero
{
    public const CATEGORIES = ['sector_fixed', 'sector_variable', 'common_fixed', 'common_variable'];

    public const MAX_AMOUNT = 9000000000000;

    public function establecerSaldoInicial(Inmueble $inmueble, int $centavosUsdConSigno, string $date, int $idResponsable): void
    {
        Validator::make(['fecha' => $date, 'centavosUsdConSigno' => $centavosUsdConSigno], [
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'centavosUsdConSigno' => ['integer', 'between:-'.self::MAX_AMOUNT.','.self::MAX_AMOUNT],
        ])->validate();

        DB::transaction(function () use ($inmueble, $centavosUsdConSigno, $date, $idResponsable): void {
            $this->bloquearFondos();
            $inmueble = Inmueble::query()->lockForUpdate()->findOrFail($inmueble->id);
            if ($inmueble->fecha_apertura !== null || $inmueble->charges()->exists() || $inmueble->credits()->exists()) {
                $this->fail('opening_balance', 'El saldo de apertura ya fue registrado o existen movimientos.');
            }
            $inmueble->update(['fecha_apertura' => $date]);
            if ($centavosUsdConSigno > 0) {
                $inmueble->charges()->create([
                    'clase' => 'opening', 'descripcion' => 'Saldo deudor inicial',
                    'fecha_cargo' => $date, 'fecha_vencimiento' => null,
                    'capital_centavos_usd' => $centavosUsdConSigno, 'creado_por' => $idResponsable,
                ]);
            }
            if ($centavosUsdConSigno < 0) {
                $inmueble->credits()->create([
                    'clase' => 'opening', 'importe_centavos_usd' => -$centavosUsdConSigno,
                    'fecha_abono' => $date, 'creado_por' => $idResponsable,
                ]);
            }
        }, 3);
    }

    public function establecerAperturaFondo(string $type, int $centavosUsd, string $date, int $idResponsable): AperturaFondo
    {
        Validator::make(['tipo' => $type, 'centavosUsd' => $centavosUsd, 'fecha' => $date], [
            'tipo' => ['required', Rule::in(['reserve', 'provision'])],
            'centavosUsd' => ['required', 'integer', 'between:0,'.self::MAX_AMOUNT],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ])->validate();

        return DB::transaction(function () use ($type, $centavosUsd, $date, $idResponsable): AperturaFondo {
            $this->bloquearFondos();
            $opening = AperturaFondo::query()->where('tipo', $type)->firstOrFail();
            if ($opening->fecha !== null || AplicacionCredito::query()->exists() || UsoFondo::query()->exists() || Gasto::query()->where('fondo', $type)->exists()) {
                $this->fail('opening_balance', 'Registra la apertura del fondo una sola vez, antes de sus movimientos.');
            }
            $opening->update(['importe_centavos_usd' => $centavosUsd, 'fecha' => $date, 'responsable_id' => $idResponsable]);

            return $opening->refresh();
        }, 3);
    }

    public function emitirPeriodo(PeriodoFinanciero $periodo, int $idResponsable): PeriodoFinanciero
    {
        return DB::transaction(function () use ($periodo, $idResponsable): PeriodoFinanciero {
            $this->bloquearFondos();
            $periodo = PeriodoFinanciero::query()->lockForUpdate()->findOrFail($periodo->id);
            if ($periodo->estado === 'issued') {
                return $periodo->load('items', 'charges');
            }
            Validator::make($periodo->toArray(), [
                'mes' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')],
                'estado' => ['required', Rule::in(['draft'])],
                'reserva_puntos_basicos' => ['integer', 'between:0,10000'],
            ])->validate();
            $items = $periodo->items()->lockForUpdate()->get();
            if ($items->isEmpty()) {
                $this->fail('items', 'Agrega los conceptos del período antes de emitirlo.');
            }
            $net = 0;
            $provision = 0;
            $provisionUse = 0;
            foreach ($items as $item) {
                Validator::make($item->toArray(), [
                    'categoria' => ['required', Rule::in(self::CATEGORIES)],
                    'descripcion' => ['required', 'string', 'max:255'],
                    'importe_centavos_usd' => ['required', 'integer', 'between:-'.self::MAX_AMOUNT.','.self::MAX_AMOUNT],
                ])->validate();
                $net += $item->importe_centavos_usd;
                if ($item->es_provision) {
                    $provision += max(0, $item->importe_centavos_usd);
                    $provisionUse += max(0, -$item->importe_centavos_usd);
                }
            }
            if ($net < 0 || $provision > $net) {
                $this->fail('items', 'El neto debe ser positivo o cero y cubrir los aportes a provisiones. Revisa los créditos del período.');
            }
            if ($provisionUse > $this->saldoFondo('provision')) {
                $this->fail('items', 'El uso de provisiones supera el saldo disponible del fondo.');
            }
            $inmuebles = Inmueble::query()->where('activo', true)->orderBy('id')->lockForUpdate()->get();
            $units = (int) Configuracion::values()['units_count'];
            if ($inmuebles->count() !== $units) {
                $this->fail('properties', "La distribución requiere {$units} inmuebles activos según la configuración del condominio.");
            }
            $chargedOn = now()->toDateString();
            $dueOn = $periodo->fecha_vencimiento?->toDateString();
            if ($dueOn !== null && $dueOn < $chargedOn) {
                $this->fail('fecha_vencimiento', 'El vencimiento no puede ser anterior a la emisión.');
            }
            foreach ($inmuebles as $inmueble) {
                if ($inmueble->fecha_apertura !== null && $inmueble->fecha_apertura->toDateString() > $chargedOn) {
                    $this->fail('mes', 'El período es anterior a la apertura de uno de los inmuebles.');
                }
            }
            $reserve = Dinero::ratio($net, $periodo->reserva_puntos_basicos, 10000);
            $total = $net + $reserve;
            $unit = Dinero::ratio($total, 1, $units);
            $principalTotal = $unit * $units - $reserve;
            if ($principalTotal < 0 || $provision > $principalTotal) {
                $this->fail('items', 'El redondeo de la cuota reduciría la reserva o la provisión. Aumenta el importe operativo para absorber el ajuste antes de emitir.');
            }
            $baseReserve = intdiv($reserve, $units);
            $reserveRemainder = $reserve % $units;
            $baseProvision = intdiv($provision, $units);
            $provisionRemainder = $provision % $units;
            $periodo->update([
                'estado' => 'issued', 'neto_centavos_usd' => $net,
                'reserva_centavos_usd' => $reserve, 'total_centavos_usd' => $total,
                'cuota_unitaria_centavos_usd' => $unit,
                'ajuste_redondeo_centavos_usd' => $unit * $units - $total,
                'units_count' => $units, 'fecha_vencimiento' => $dueOn,
                'copia_partidas' => $items->map->only(['categoria', 'descripcion', 'importe_centavos_usd', 'es_provision'])->all(),
                'fecha_emision' => now(), 'emitido_por' => $idResponsable,
            ]);
            foreach ($items->where('es_provision', true)->where('importe_centavos_usd', '<', 0) as $item) {
                UsoFondo::query()->create([
                    'periodo_financiero_id' => $periodo->id, 'partida_periodo_id' => $item->id,
                    'tipo' => 'provision', 'importe_centavos_usd' => -$item->importe_centavos_usd,
                    'fecha_uso' => now()->toDateString(), 'responsable_id' => $idResponsable,
                ]);
            }
            foreach ($inmuebles as $index => $inmueble) {
                $unitReserve = $baseReserve + ($index < $reserveRemainder ? 1 : 0);
                $unitPrincipal = $unit - $unitReserve;
                $unitProvision = $baseProvision;
                if ($provisionRemainder > 0 && $unitProvision < $unitPrincipal) {
                    $unitProvision++;
                    $provisionRemainder--;
                }
                $inmueble->charges()->create([
                    'periodo_financiero_id' => $periodo->id, 'clase' => 'period',
                    'descripcion' => 'Cuota de condominio '.$periodo->mes,
                    'fecha_cargo' => $chargedOn, 'fecha_vencimiento' => $dueOn,
                    'capital_centavos_usd' => $unitPrincipal, 'reserva_centavos_usd' => $unitReserve,
                    'provision_centavos_usd' => $unitProvision, 'creado_por' => $idResponsable,
                ]);
                $this->aplicarCreditos($inmueble);
            }

            return $periodo->load('items', 'charges');
        }, 3);
    }

    /** @param array<string, mixed> $datos */
    public function registrarPago(array $datos, int $idResponsable): Pago
    {
        $datos = Validator::make($datos, $this->reglasMonetarias() + [
            'referencia' => ['required', 'string', 'max:255'],
            'splits' => ['required', 'array', 'min:1', 'max:'.Configuracion::values()['units_count']],
            'splits.*.inmueble_id' => ['required', 'integer', 'distinct', 'exists:inmuebles,id'],
            'splits.*.importe_centavos_usd' => ['required', 'integer', 'between:1,'.self::MAX_AMOUNT],
        ])->validate();
        $importeUsd = Dinero::bolivaresADolares((int) $datos['importe_centimos_bs'], (int) $datos['tasa_millonesimas']);
        if ($importeUsd <= 0 || array_sum(array_column($datos['splits'], 'importe_centavos_usd')) !== $importeUsd) {
            $this->fail('splits', 'La distribución entre inmuebles debe coincidir exactamente con el importe convertido a USD.');
        }
        usort($datos['splits'], fn (array $left, array $right): int => $left['inmueble_id'] <=> $right['inmueble_id']);
        $hash = $this->huellaSolicitud($datos);

        return DB::transaction(function () use ($datos, $idResponsable, $importeUsd, $hash): Pago {
            $this->bloquearFondos();
            $existing = Pago::query()->where('clave_idempotencia', $datos['clave_idempotencia'])->first();
            if ($existing !== null) {
                $this->validarReintento($existing->huella_solicitud, $hash);

                return $existing->load('credits.property');
            }
            $cuenta = CuentaBancaria::query()->lockForUpdate()->findOrFail($datos['cuenta_bancaria_id']);
            $this->validarFechaBancaria($cuenta, $datos['fecha_pago']);
            if (Pago::query()->where('estado', 'posted')->where('cuenta_bancaria_id', $cuenta->id)->whereDate('fecha_pago', $datos['fecha_pago'])->where('referencia', $datos['referencia'])->exists()) {
                $this->fail('referencia', 'La referencia ya fue registrada para esta cuenta y fecha.');
            }
            $inmuebles = Inmueble::query()->whereIn('id', array_column($datos['splits'], 'inmueble_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($inmuebles as $inmueble) {
                if (! $inmueble->activo || ($inmueble->fecha_apertura !== null && $datos['fecha_pago'] < $inmueble->fecha_apertura->toDateString())) {
                    $this->fail('fecha_pago', 'El pago requiere un inmueble activo y una fecha igual o posterior a su apertura.');
                }
            }
            $pago = Pago::query()->create([
                'cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => $datos['fecha_pago'],
                'importe_centimos_bs' => $datos['importe_centimos_bs'], 'tasa_millonesimas' => $datos['tasa_millonesimas'],
                'importe_centavos_usd' => $importeUsd, 'referencia' => $datos['referencia'],
                'fuente_tasa' => $datos['fuente_tasa'] ?? null,
                'fecha_referencia_tasa' => $datos['fecha_referencia_tasa'] ?? null,
                'clave_idempotencia' => $datos['clave_idempotencia'], 'huella_solicitud' => $hash,
                'creado_por' => $idResponsable, 'estado' => 'posted',
            ]);
            foreach ($datos['splits'] as $split) {
                $pago->credits()->create([
                    'inmueble_id' => $split['inmueble_id'], 'importe_centavos_usd' => $split['importe_centavos_usd'],
                    'fecha_abono' => $datos['fecha_pago'], 'clase' => 'payment', 'creado_por' => $idResponsable,
                ]);
                $this->aplicarCreditos($inmuebles[$split['inmueble_id']]);
            }

            return $pago->load('credits.property');
        }, 3);
    }

    public function anularPago(Pago $pago, string $motivo, int $idResponsable): Pago
    {
        $this->validarMotivo($motivo);

        return DB::transaction(function () use ($pago, $motivo, $idResponsable): Pago {
            $this->bloquearFondos();
            $pago = Pago::query()->lockForUpdate()->findOrFail($pago->id);
            if ($pago->estado === 'voided') {
                return $pago;
            }
            $cuenta = CuentaBancaria::query()->lockForUpdate()->findOrFail($pago->cuenta_bancaria_id);
            $creditos = $pago->credits()->lockForUpdate()->get();
            AplicacionCredito::query()->whereIn('credito_inmueble_id', $creditos->modelKeys())->whereNull('fecha_anulacion')->update(['fecha_anulacion' => now()]);
            $pago->credits()->update(['estado' => 'voided']);
            $pago->update(['estado' => 'voided', 'anulado_por' => $idResponsable, 'fecha_anulacion' => now(), 'motivo_anulacion' => $motivo]);
            foreach (Inmueble::query()->whereIn('id', $creditos->pluck('inmueble_id'))->orderBy('id')->lockForUpdate()->get() as $inmueble) {
                $this->aplicarCreditos($inmueble);
            }
            if ($this->saldoBancario($cuenta) < 0 || $this->saldoFondo('reserve') < 0 || $this->saldoFondo('provision') < 0) {
                $this->fail('payment', 'El dinero de este pago ya respalda egresos o uso de fondos. Corrige primero esos movimientos.');
            }
            $this->validarSaldosHistoricos($cuenta, $pago->fecha_pago->toDateString());

            return $pago->load('credits.property');
        }, 3);
    }

    /** @param array<string, mixed> $datos */
    public function registrarGasto(array $datos, int $idResponsable): Gasto
    {
        $datos = Validator::make($datos, $this->reglasMonetarias() + [
            'descripcion' => ['required', 'string', 'max:255'],
            'fondo' => ['required', Rule::in(['operating', 'reserve', 'provision'])],
            'partida_periodo_id' => ['nullable', 'integer', 'exists:partidas_periodo,id'],
            'referencia' => ['nullable', 'string', 'max:255'],
        ])->validate();
        $importeUsd = Dinero::bolivaresADolares((int) $datos['importe_centimos_bs'], (int) $datos['tasa_millonesimas']);
        if ($importeUsd < 1) {
            $this->fail('importe_centimos_bs', 'El importe convertido debe ser al menos un centavo de USD.');
        }
        $hash = $this->huellaSolicitud($datos);

        return DB::transaction(function () use ($datos, $idResponsable, $importeUsd, $hash): Gasto {
            $this->bloquearFondos();
            $existing = Gasto::query()->where('clave_idempotencia', $datos['clave_idempotencia'])->first();
            if ($existing !== null) {
                $this->validarReintento($existing->huella_solicitud, $hash);

                return $existing;
            }
            $cuenta = CuentaBancaria::query()->lockForUpdate()->findOrFail($datos['cuenta_bancaria_id']);
            $this->validarFechaBancaria($cuenta, $datos['fecha_pago']);
            if ($this->saldoBancario($cuenta, $datos['fecha_pago']) < $datos['importe_centimos_bs'] || $this->saldoBancario($cuenta) < $datos['importe_centimos_bs']) {
                $this->fail('importe_centimos_bs', 'La cuenta bancaria tiene saldo insuficiente para este egreso.');
            }
            if ($datos['fondo'] !== 'operating' && min($this->saldoFondo($datos['fondo']), $this->saldoFondo($datos['fondo'], $datos['fecha_pago'])) < $importeUsd) {
                $this->fail('fondo', 'El fondo seleccionado tiene saldo insuficiente para este egreso.');
            }
            if ($datos['fondo'] === 'provision' && ! empty($datos['partida_periodo_id']) && UsoFondo::query()->where('partida_periodo_id', $datos['partida_periodo_id'])->exists()) {
                $this->fail('fondo', 'La provisión de ese concepto ya fue utilizada al emitir. Registra su salida bancaria como gasto operativo.');
            }

            $gasto = Gasto::query()->create([
                'cuenta_bancaria_id' => $cuenta->id, 'partida_periodo_id' => $datos['partida_periodo_id'] ?? null,
                'descripcion' => $datos['descripcion'], 'fecha_pago' => $datos['fecha_pago'],
                'importe_centimos_bs' => $datos['importe_centimos_bs'], 'tasa_millonesimas' => $datos['tasa_millonesimas'],
                'importe_centavos_usd' => $importeUsd, 'fondo' => $datos['fondo'],
                'referencia' => $datos['referencia'] ?? null,
                'fuente_tasa' => $datos['fuente_tasa'] ?? null,
                'fecha_referencia_tasa' => $datos['fecha_referencia_tasa'] ?? null,
                'clave_idempotencia' => $datos['clave_idempotencia'], 'huella_solicitud' => $hash,
                'creado_por' => $idResponsable, 'estado' => 'posted',
            ]);
            $this->validarSaldosHistoricos($cuenta, $datos['fecha_pago']);

            return $gasto;
        }, 3);
    }

    public function anularGasto(Gasto $gasto, string $motivo, int $idResponsable): Gasto
    {
        $this->validarMotivo($motivo);

        return DB::transaction(function () use ($gasto, $motivo, $idResponsable): Gasto {
            $this->bloquearFondos();
            $gasto = Gasto::query()->lockForUpdate()->findOrFail($gasto->id);
            if ($gasto->estado !== 'voided') {
                $gasto->update(['estado' => 'voided', 'anulado_por' => $idResponsable, 'fecha_anulacion' => now(), 'motivo_anulacion' => $motivo]);
            }

            return $gasto;
        }, 3);
    }

    /** @return array<string, mixed> */
    public function estadoDeCuenta(Inmueble $inmueble): array
    {
        $cargos = $inmueble->charges()->with(['allocations' => fn ($query) => $query->whereNull('fecha_anulacion')])->orderBy('fecha_cargo')->orderBy('id')->get();
        $creditos = $inmueble->credits()->where('estado', 'active')->with(['allocations' => fn ($query) => $query->whereNull('fecha_anulacion'), 'payment'])->orderBy('fecha_abono')->orderBy('id')->get();
        $debt = 0;
        $overdue = 0;
        foreach ($cargos as $cargo) {
            $paid = (int) $cargo->allocations->sum('capital_centavos_usd') + (int) $cargo->allocations->sum('reserva_centavos_usd');
            $cargo->setAttribute('paid_usd_cents', $paid);
            $remaining = $cargo->capital_centavos_usd + $cargo->reserva_centavos_usd - $paid;
            $cargo->setAttribute('outstanding_usd_cents', $remaining);
            $debt += $remaining;
            if ($cargo->fecha_vencimiento !== null && $cargo->fecha_vencimiento->toDateString() < now()->toDateString()) {
                $overdue += $remaining;
            }
        }
        $available = 0;
        foreach ($creditos as $credito) {
            $remaining = $credito->importe_centavos_usd - (int) $credito->allocations->sum('capital_centavos_usd') - (int) $credito->allocations->sum('reserva_centavos_usd');
            $credito->setAttribute('available_usd_cents', $remaining);
            $available += $remaining;
        }

        return ['property' => $inmueble, 'charges' => $cargos, 'credits' => $creditos,
            'balance_usd_cents' => $debt - $available, 'debt_usd_cents' => $debt,
            'credit_usd_cents' => $available, 'overdue_usd_cents' => $overdue];
    }

    /** @return array<string, mixed> */
    public function dashboard(): array
    {
        $receivable = 0;
        $creditos = 0;
        $overdue = 0;
        foreach (Inmueble::query()->get() as $inmueble) {
            $statement = $this->estadoDeCuenta($inmueble);
            $receivable += $statement['debt_usd_cents'];
            $creditos += $statement['credit_usd_cents'];
            $overdue += $statement['overdue_usd_cents'];
        }
        $cuentas = CuentaBancaria::query()->get()->map(function (CuentaBancaria $cuentaBancaria): CuentaBancaria {
            $cuentaBancaria->setAttribute('balance_bs_cents', $this->saldoBancario($cuentaBancaria));

            return $cuentaBancaria;
        });
        $start = now()->startOfMonth()->toDateString();
        $end = now()->endOfMonth()->toDateString();

        return ['receivable_usd_cents' => $receivable, 'credits_usd_cents' => $creditos,
            'overdue_usd_cents' => $overdue,
            'reserva_centavos_usd' => $this->saldoFondo('reserve'),
            'provision_centavos_usd' => $this->saldoFondo('provision'),
            'bank_bs_cents' => (int) $cuentas->sum('balance_bs_cents'),
            'collected_month_bs_cents' => (int) Pago::query()->where('estado', 'posted')->whereBetween('fecha_pago', [$start, $end])->sum('importe_centimos_bs'),
            'spent_month_bs_cents' => (int) Gasto::query()->where('estado', 'posted')->whereBetween('fecha_pago', [$start, $end])->sum('importe_centimos_bs'),
            'accounts' => $cuentas];
    }

    public function saldoBancario(CuentaBancaria $cuenta, ?string $asOf = null): int
    {
        $date = $asOf ?? now()->toDateString();
        $opening = $cuenta->fecha_apertura === null || $cuenta->fecha_apertura->toDateString() <= $date ? $cuenta->saldo_inicial_centimos_bs : 0;

        return $opening
            + (int) $cuenta->payments()->where('estado', 'posted')->whereDate('fecha_pago', '<=', $date)->sum('importe_centimos_bs')
            - (int) $cuenta->expenses()->where('estado', 'posted')->whereDate('fecha_pago', '<=', $date)->sum('importe_centimos_bs');
    }

    public function saldoFondo(string $type, ?string $asOf = null): int
    {
        if (! in_array($type, ['reserve', 'provision'], true)) {
            $this->fail('fondo', 'Tipo de fondo inválido.');
        }
        $date = $asOf ?? now()->toDateString();
        $opening = AperturaFondo::query()->where('tipo', $type)->whereDate('fecha', '<=', $date)->value('importe_centavos_usd') ?? 0;

        return (int) $opening
            + (int) AplicacionCredito::query()->whereNull('fecha_anulacion')->whereDate('fecha_aplicacion', '<=', $date)->sum($type === 'reserve' ? 'reserva_centavos_usd' : 'provision_centavos_usd')
            - (int) Gasto::query()->where('estado', 'posted')->where('fondo', $type)->whereDate('fecha_pago', '<=', $date)->sum('importe_centavos_usd')
            - (int) UsoFondo::query()->where('tipo', $type)->whereDate('fecha_uso', '<=', $date)->sum('importe_centavos_usd');
    }

    private function aplicarCreditos(Inmueble $inmueble): void
    {
        $cargos = $inmueble->charges()->orderBy('fecha_cargo')->orderBy('id')->lockForUpdate()->get();
        $creditos = $inmueble->credits()->where('estado', 'active')->orderBy('fecha_abono')->orderBy('id')->lockForUpdate()->get();
        foreach ($creditos as $credito) {
            $applied = $credito->allocations()->whereNull('fecha_anulacion');
            $available = $credito->importe_centavos_usd - (int) (clone $applied)->sum('capital_centavos_usd') - (int) (clone $applied)->sum('reserva_centavos_usd');
            foreach ($cargos as $cargo) {
                if ($available <= 0) {
                    break;
                }
                $paid = $cargo->allocations()->whereNull('fecha_anulacion')->get();
                $principal = $cargo->capital_centavos_usd - (int) $paid->sum('capital_centavos_usd');
                $reserve = $cargo->reserva_centavos_usd - (int) $paid->sum('reserva_centavos_usd');
                $provision = $cargo->provision_centavos_usd - (int) $paid->sum('provision_centavos_usd');
                $remaining = $principal + $reserve;
                if ($remaining <= 0) {
                    continue;
                }
                $importe = min($available, $remaining);
                $allocatedReserve = Dinero::ratio($reserve, $importe, $remaining);
                $allocatedPrincipal = $importe - $allocatedReserve;
                $allocatedProvision = $principal > 0 ? Dinero::ratio($provision, $allocatedPrincipal, $principal) : 0;
                AplicacionCredito::query()->create([
                    'credito_inmueble_id' => $credito->id, 'cargo_id' => $cargo->id,
                    'capital_centavos_usd' => $allocatedPrincipal, 'reserva_centavos_usd' => $allocatedReserve,
                    'provision_centavos_usd' => $allocatedProvision,
                    'fecha_aplicacion' => max($credito->fecha_abono->toDateString(), $cargo->fecha_cargo->toDateString()),
                ]);
                $available -= $importe;
            }
        }
    }

    /** @return array<string, array<mixed>> */
    private function reglasMonetarias(): array
    {
        return [
            'cuenta_bancaria_id' => ['required', 'integer', 'exists:cuentas_bancarias,id'],
            'fecha_pago' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'importe_centimos_bs' => ['required', 'integer', 'between:1,'.self::MAX_AMOUNT],
            'tasa_millonesimas' => ['required', 'integer', 'between:1,'.self::MAX_AMOUNT],
            'fuente_tasa' => ['nullable', 'string', 'max:255'],
            'fecha_referencia_tasa' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:fecha_pago'],
            'clave_idempotencia' => ['required', 'string', 'max:255'],
        ];
    }

    private function validarFechaBancaria(CuentaBancaria $cuenta, string $date): void
    {
        if (! $cuenta->activo || ($cuenta->fecha_apertura !== null && $date < $cuenta->fecha_apertura->toDateString())) {
            $this->fail('cuenta_bancaria_id', 'Selecciona una cuenta activa y una fecha igual o posterior a su apertura.');
        }
    }

    private function validarSaldosHistoricos(CuentaBancaria $cuenta, string $since): void
    {
        $bankDates = $cuenta->expenses()->where('estado', 'posted')->whereDate('fecha_pago', '>=', $since)->pluck('fecha_pago');
        foreach ($bankDates->unique() as $date) {
            if ($this->saldoBancario($cuenta, Carbon::parse($date)->toDateString()) < 0) {
                $this->fail('fecha_pago', 'Este movimiento dejaría un saldo bancario negativo en una fecha con egresos ya registrados.');
            }
        }
        $fundDates = Gasto::query()->where('estado', 'posted')->whereIn('fondo', ['reserve', 'provision'])->whereDate('fecha_pago', '>=', $since)->pluck('fecha_pago')
            ->merge(UsoFondo::query()->whereDate('fecha_uso', '>=', $since)->pluck('fecha_uso'));
        foreach ($fundDates->unique() as $date) {
            $date = Carbon::parse($date)->toDateString();
            if ($this->saldoFondo('reserve', $date) < 0 || $this->saldoFondo('provision', $date) < 0) {
                $this->fail('fecha_pago', 'Este movimiento dejaría un fondo negativo en una fecha con usos ya registrados.');
            }
        }
    }

    private function validarMotivo(string $motivo): void
    {
        Validator::make(['motivo' => trim($motivo)], ['motivo' => ['required', 'string', 'min:3', 'max:2000']])->validate();
    }

    /** @param array<string, mixed> $datos */
    private function huellaSolicitud(array $datos): string
    {
        unset($datos['clave_idempotencia']);
        $datos = \App\Services\VocabularioApi::cambiarClaves($datos, array_flip(\App\Services\VocabularioApi::COLUMNAS));
        ksort($datos);

        return hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));
    }

    private function validarReintento(string $existingHash, string $hash): void
    {
        if (! hash_equals($existingHash, $hash)) {
            $this->fail('clave_idempotencia', 'Esta operación ya fue recibida con datos diferentes.');
        }
    }

    /** Serializes financial writes across accounts and periods to preserve allocations and fondo availability. */
    private function bloquearFondos(): void
    {
        AperturaFondo::query()->orderBy('id')->lockForUpdate()->get();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
