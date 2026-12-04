@extends('documents.layout', ['title' => 'Estado de cuenta'])
@section('content')
@php $money = fn ($cents) => number_format($cents / 100, 2, ',', '.'); @endphp
<h2>Estado de cuenta · {{ $property->code }}</h2>
<p class="muted">Consulta emitida el {{ now()->format('d/m/Y H:i') }}</p>

<table class="summary-box">
    <tr>
        <td style="width: 34%;">
            <span class="summary-label">Deuda pendiente</span>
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
            <td>{{ $charge->charged_on->format('d/m/Y') }}</td>
            <td>{{ $charge->description }}</td>
            <td class="number">{{ $money($charge->principal_usd_cents + $charge->reserve_usd_cents) }}</td>
            <td class="number">{{ $money($charge->paid_usd_cents) }}</td>
            <td class="number {{ $charge->outstanding_usd_cents > 0 ? 'status-due' : 'status-ok' }}">{{ $money($charge->outstanding_usd_cents) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">Este inmueble aún no tiene cargos registrados.</td></tr>
    @endforelse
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
            <td>{{ $credit->credited_on->format('d/m/Y') }}</td>
            <td>{{ $credit->payment?->reference ?? 'Saldo inicial a favor' }}</td>
            <td class="number">{{ $credit->payment ? number_format($credit->payment->rate_micros / 1000000, 6, ',', '.') : '—' }}</td>
            <td class="number status-ok">{{ $money($credit->amount_usd_cents) }}</td>
            <td class="number">{{ $money($credit->available_usd_cents) }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="muted">Aún no hay abonos acreditados.</td></tr>
    @endforelse
    </tbody>
</table>

<p class="footer">Cuentas y saldos expresados en dólares estadounidenses (USD). Los abonos provienen de transferencias verificadas a tasa BCV.</p>
@endsection
