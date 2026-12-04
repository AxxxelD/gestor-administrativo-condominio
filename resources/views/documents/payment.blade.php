@extends('documents.layout', ['title' => 'Comprobante de pago'])
@section('content')
@php $money = fn ($cents) => number_format($cents / 100, 2, ',', '.'); @endphp
<h2>Comprobante de pago #{{ str_pad($payment->id, 6, '0', STR_PAD_LEFT) }}</h2>

<table class="doc-meta">
    <tr>
        <td style="width: 25%;">
            <span class="meta-label">Fecha de transferencia</span>
            <span class="meta-value">{{ $payment->paid_on->format('d/m/Y') }}</span>
        </td>
        <td style="width: 30%;">
            <span class="meta-label">Referencia bancaria</span>
            <span class="meta-value">{{ $payment->reference }}</span>
        </td>
        <td style="width: 25%;">
            <span class="meta-label">Estado</span>
            <span class="meta-value {{ $payment->status === 'posted' ? 'status-ok' : 'status-void' }}">{{ $payment->status === 'posted' ? 'Registrado' : 'Anulado' }}</span>
        </td>
        <td style="width: 20%;">
            <span class="meta-label">Tasa Bs/USD</span>
            <span class="meta-value">{{ number_format($payment->rate_micros / 1000000, 6, ',', '.') }}</span>
        </td>
    </tr>
    @if($payment->rate_source)
    <tr>
        <td colspan="4">
            <span class="meta-label">Fuente y fecha de referencia de la tasa</span>
            <span class="meta-value">{{ $payment->rate_source }} · Referencia del {{ $payment->rate_reference_date?->format('d/m/Y') }}</span>
        </td>
    </tr>
    @endif
</table>

<table class="data-table">
    <thead>
        <tr>
            <th class="number">Recibido en bolívares</th>
            <th class="number">Tasa utilizada Bs / USD</th>
            <th class="number">Equivalente USD</th>
        </tr>
    </thead>
    <tbody>
        <tr class="total">
            <td class="number">Bs {{ $money($payment->amount_bs_cents) }}</td>
            <td class="number">{{ number_format($payment->rate_micros / 1000000, 6, ',', '.') }}</td>
            <td class="number">USD {{ $money($payment->amount_usd_cents) }}</td>
        </tr>
    </tbody>
</table>

<h2>Distribución entre inmuebles</h2>
<table class="data-table">
    <thead>
        <tr>
            <th>Inmueble</th>
            <th class="number">Abono aplicado USD</th>
        </tr>
    </thead>
    <tbody>
    @foreach($payment->credits as $credit)
        <tr>
            <td><strong>{{ $credit->property->code }}</strong></td>
            <td class="number status-ok">USD {{ $money($credit->amount_usd_cents) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

@if($payment->status === 'voided')
<div class="info-panel">
    <p class="status-void">Motivo de anulación: {{ $payment->void_reason }}</p>
</div>
@endif
<p class="footer">Documento emitido por la administración del condominio para constancia contable de la transferencia.</p>
@endsection
