@extends('documentos.plantilla', ['title' => 'Estado de cuenta', 'documentId' => $property->id])
@section('content')
@php $money = fn ($cents) => number_format($cents / 100, 2, ',', '.'); @endphp
<h2>Estado de cuenta #{{ str_pad((string) $property->id, 6, '0', STR_PAD_LEFT) }} · {{ $property->codigo }}</h2>
<table class="doc-meta">
    <tr>
        <td style="width: 30%;">
            <span class="meta-label">Identificación</span>
            <span class="meta-value">#{{ str_pad((string) $property->id, 6, '0', STR_PAD_LEFT) }}</span>
        </td>
        <td style="width: 35%;">
            <span class="meta-label">Inmueble</span>
            <span class="meta-value">{{ $property->codigo }}</span>
        </td>
        <td style="width: 35%;">
            <span class="meta-label">Fecha de emisión</span>
            <span class="meta-value">{{ now()->format('d/m/Y H:i') }}</span>
        </td>
    </tr>
</table>

<table class="summary-box">
    <tr>
        <td style="width: 34%;">
            <span class="summary-label">Deuda total pendiente</span>
            <span class="summary-value {{ $state['debt_usd_cents'] > 0 ? 'summary-due' : 'summary-ok' }}">USD {{ $money($state['debt_usd_cents']) }}</span>
        </td>
        <td style="width: 34%;">
            <span class="summary-label">Crédito disponible</span>
            <span class="summary-value summary-ok">USD {{ $money($state['credit_usd_cents']) }}</span>
        </td>
        <td style="width: 32%;">
            <span class="summary-label">Situación</span>
            <span class="summary-value {{ $state['debt_usd_cents'] > 0 ? 'summary-due' : 'summary-ok' }}">{{ $state['debt_usd_cents'] > 0 ? 'Saldo pendiente' : 'Solvente' }}</span>
        </td>
    </tr>
</table>

<h2>Cargos y cuotas</h2>
<table class="data-table">
    <thead>
        <tr>
            <th>Fecha</th>
            <th>Cargo</th>
            <th class="number">Importe USD</th>
            <th class="number">Aplicado USD</th>
            <th class="number">Pendiente USD</th>
        </tr>
    </thead>
    <tbody>
    @forelse($state['charges'] as $charge)
        <tr>
            <td>{{ $charge->fecha_cargo->format('d/m/Y') }}</td>
            <td>{{ $charge->descripcion }}</td>
            <td class="number">{{ $money($charge->capital_centavos_usd + $charge->reserva_centavos_usd) }}</td>
            <td class="number">{{ $money($charge->paid_usd_cents) }}</td>
            <td class="number {{ $charge->outstanding_usd_cents > 0 ? 'status-due' : 'status-ok' }}">{{ $money($charge->outstanding_usd_cents) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">Este inmueble aún no tiene cargos registrados.</td></tr>
    @endforelse
    @if($state['charges']->isNotEmpty())
        <tr class="total">
            <td colspan="4">Total pendiente de todos los cargos</td>
            <td class="number">USD {{ $money($state['debt_usd_cents']) }}</td>
        </tr>
    @endif
    </tbody>
</table>

<h2>Pagos y créditos</h2>
<table class="data-table">
    <thead>
        <tr>
            <th>Fecha</th>
            <th>Origen</th>
            <th class="number">Tasa Bs/USD</th>
            <th class="number">Abono USD</th>
            <th class="number">Disponible USD</th>
        </tr>
    </thead>
    <tbody>
    @forelse($state['credits'] as $credit)
        <tr>
            <td>{{ $credit->fecha_abono->format('d/m/Y') }}</td>
            <td>{{ $credit->payment?->referencia ?? 'Saldo inicial a favor' }}</td>
            <td class="number">{{ $credit->payment ? number_format($credit->payment->tasa_millonesimas / 1000000, 6, ',', '.') : '—' }}</td>
            <td class="number status-ok">{{ $money($credit->importe_centavos_usd) }}</td>
            <td class="number">{{ $money($credit->available_usd_cents) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">Aún no hay abonos acreditados.</td></tr>
    @endforelse
    </tbody>
</table>

<p class="footer">Cuentas y saldos expresados en dólares estadounidenses (USD). Los abonos provienen de transferencias verificadas a tasa BCV.</p>
@endsection
