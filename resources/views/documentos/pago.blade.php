@extends('documentos.plantilla', ['title' => 'Comprobante de pago', 'documentId' => $payment->id])
@section('content')
@php $money = fn ($cents) => number_format($cents / 100, 2, ',', '.'); @endphp
<h2>Comprobante de pago #{{ str_pad($payment->id, 6, '0', STR_PAD_LEFT) }}</h2>

<table class="doc-meta">
    <tr>
        <td style="width: 18%;">
            <span class="meta-label">Identificación</span>
            <span class="meta-value">#{{ str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT) }}</span>
        </td>
        <td style="width: 22%;">
            <span class="meta-label">Fecha de transferencia</span>
            <span class="meta-value">{{ $payment->fecha_pago->format('d/m/Y') }}</span>
        </td>
        <td style="width: 24%;">
            <span class="meta-label">Referencia bancaria</span>
            <span class="meta-value">{{ $payment->referencia }}</span>
        </td>
        <td style="width: 18%;">
            <span class="meta-label">Estado</span>
            <span class="meta-value {{ $payment->estado === 'posted' ? 'status-ok' : 'status-void' }}">{{ $payment->estado === 'posted' ? 'Registrado' : 'Anulado' }}</span>
        </td>
        <td style="width: 18%;">
            <span class="meta-label">Tasa Bs/USD</span>
            <span class="meta-value">{{ number_format($payment->tasa_millonesimas / 1000000, 6, ',', '.') }}</span>
        </td>
    </tr>
    @if($payment->fuente_tasa)
    <tr>
        <td colspan="5">
            <span class="meta-label">Fuente y fecha de referencia de la tasa</span>
            <span class="meta-value">{{ $payment->fuente_tasa }} · Referencia del {{ $payment->fecha_referencia_tasa?->format('d/m/Y') }}</span>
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
            <td class="number">Bs {{ $money($payment->importe_centimos_bs) }}</td>
            <td class="number">{{ number_format($payment->tasa_millonesimas / 1000000, 6, ',', '.') }}</td>
            <td class="number">USD {{ $money($payment->importe_centavos_usd) }}</td>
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
            <td><strong>{{ $credit->property->codigo }}</strong></td>
            <td class="number status-ok">USD {{ $money($credit->importe_centavos_usd) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

@if($payment->estado === 'voided')
<div class="info-panel">
    <p class="status-void">Motivo de anulación: {{ $payment->motivo_anulacion }}</p>
</div>
@endif
<p class="footer">Documento emitido por la administración del condominio para constancia contable de la transferencia.</p>
@endsection
