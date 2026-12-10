<?php

namespace App\Http\Controllers;

use App\Models\AperturaFondo;
use App\Models\Cargo;
use App\Models\Configuracion;
use App\Models\CuentaBancaria;
use App\Models\Envio;
use App\Models\Gasto;
use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\Pago;
use App\Models\PartidaPeriodo;
use App\Models\PeriodoFinanciero;
use App\Models\Persona;
use App\Models\PlantillaGasto;
use App\Models\RegistroAuditoria;
use App\Models\ReportePago;
use App\Models\TasaCambio;
use App\Services\ServicioFinanciero;
use App\Services\ServicioGmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ControladorPanel extends Controller
{
    public function __invoke(Request $request, ServicioFinanciero $finanzas, ServicioGmail $gmail): JsonResponse
    {
        $usuario = $request->user();
        abort_if($usuario->rol === 'resident', 403);
        $global = $usuario->tieneAccesoGlobalAInmuebles();
        $inmuebles = Inmueble::query()->when(! $global, fn ($query) => $query->whereIn('id', $usuario->ids_inmuebles ?? []))->orderBy('codigo')->get();
        Inmueble::asignarNombresResponsables($inmuebles);
        $ids = $inmuebles->modelKeys();
        $ocupaciones = Ocupacion::whereIn('inmueble_id', $ids)->get();
        $personas = Persona::query()->when(! $usuario->tienePermiso('comunidad.gestionar'), fn ($query) => $query->whereIn('id', $ocupaciones->pluck('persona_id')))->orderBy('nombre')->get();
        $dashboard = ['receivable_usd_cents' => 0, 'credits_usd_cents' => 0, 'reserva_centavos_usd' => 0, 'provision_centavos_usd' => 0, 'bank_bs_cents' => 0, 'collected_month_bs_cents' => 0, 'spent_month_bs_cents' => 0, 'accounts' => []];
        if ($usuario->tienePermiso('tesoreria.consultar')) {
            $dashboard = $finanzas->dashboard();
        }
        $dashboard['receivable_usd_cents'] = 0;
        $dashboard['credits_usd_cents'] = 0;
        foreach ($inmuebles as $inmueble) {
            if ($usuario->tienePermiso('finanzas.consultar')) {
                $statement = $finanzas->estadoDeCuenta($inmueble);
                $inmueble->setAttribute('balance_usd_cents', $statement['balance_usd_cents']);
                $inmueble->setAttribute('debt_usd_cents', $statement['debt_usd_cents']);
                $dashboard['receivable_usd_cents'] += $statement['debt_usd_cents'];
                $dashboard['credits_usd_cents'] += $statement['credit_usd_cents'];
            }
        }
        $canViewCommunity = $usuario->tienePermiso('comunidad.consultar');
        $canViewFinance = $usuario->tienePermiso('finanzas.consultar');
        $canViewReport = $usuario->tienePermiso('reportes.consultar');
        $periodos = PeriodoFinanciero::query()->when(! $usuario->tienePermiso('finanzas.gestionar'), fn ($query) => $query->where('estado', 'issued'))->orderByDesc('mes')->get();
        $items = PartidaPeriodo::whereIn('periodo_financiero_id', $periodos->modelKeys())->get()->makeHidden(['ruta_adjunto']);

        return response()->json([
            'user' => $usuario,
            'dashboard' => $dashboard,
            'properties' => $inmuebles,
            'people' => $canViewCommunity ? $personas : [],
            'occupancies' => $canViewCommunity ? $ocupaciones : [],
            'periods' => $canViewFinance || $canViewReport ? $periodos : [],
            'items' => $canViewFinance || $canViewReport ? $items : [],
            'templates' => $usuario->tienePermiso('finanzas.gestionar') ? PlantillaGasto::orderBy('descripcion')->get() : [],
            'banks' => $usuario->tienePermiso('tesoreria.consultar') ? CuentaBancaria::all() : ($usuario->tienePermiso('pagos.consultar') ? CuentaBancaria::all(['id', 'nombre', 'activo']) : []),
            'payments' => $usuario->tienePermiso('pagos.consultar') ? Pago::query()->when(! $global, fn ($query) => $query->has('credits')->whereDoesntHave('credits', fn ($creditos) => $creditos->whereNotIn('inmueble_id', $ids)))->latest('fecha_pago')->get() : [],
            'submissions' => $usuario->tienePermiso('pagos.consultar') ? ReportePago::whereIn('inmueble_id', $ids)->with(['payment:id,estado', 'resident:id,nombre'])->orderByRaw("CASE WHEN estado = 'pending' THEN 0 ELSE 1 END")->latest('id')->get() : [],
            'expenses' => $usuario->tienePermiso('tesoreria.consultar') ? Gasto::latest('fecha_pago')->get() : [],
            'charges' => $canViewFinance ? Cargo::whereIn('inmueble_id', $ids)->orderByDesc('fecha_cargo')->get() : [],
            'rates' => TasaCambio::orderByDesc('fecha')->limit(90)->get(),
            'settings' => Configuracion::values(),
            'deliveries' => $usuario->tienePermiso('comunicaciones.gestionar') ? Envio::query()->when(! $global, fn ($query) => $query->where('creado_por', $usuario->id))->latest()->limit(200)->get() : [],
            'fund_openings' => $usuario->tienePermiso('tesoreria.consultar') ? AperturaFondo::all() : [],
            'audit' => $usuario->tienePermiso('configuracion.gestionar') ? RegistroAuditoria::latest()->limit(50)->get() : [],
            'mail_mode' => $gmail->transporteActivo(),
            'gmail' => $usuario->tienePermiso('configuracion.gestionar') ? $gmail->status() : null,
            'flash' => $usuario->tienePermiso('configuracion.gestionar') ? $request->session()->pull('gmail_flash') : null,
        ]);
    }
}
