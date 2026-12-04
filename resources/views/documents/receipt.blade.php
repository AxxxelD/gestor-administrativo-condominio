@extends('documents.layout', ['title' => 'Recibo de pago'])
@section('content')
<h2>Recibo de pago #{{ str_pad($credit->id, 6, '0', STR_PAD_LEFT) }} · {{ $credit->property->code }}</h2>

<table class="doc-meta">
    <tr>
        <td style="width: 24%;">
            <span class="meta-label">Fecha de transferencia</span>
            <span class="meta-value">{{ $credit->payment->paid_on->format('d/m/Y') }}</span>
        </td>
        <td style="width: 30%;">
            <span class="meta-label">Referencia bancaria</span>
            <span class="meta-value">{{ $credit->payment->reference }}</span>
        </td>
        <td style="width: 24%;">
            <span class="meta-label">Tasa aplicada</span>
            <span class="meta-value">{{ number_format($credit->payment->rate_micros / 1000000, 6, ',', '.') }} Bs/USD</span>
        </td>
        <td style="width: 22%;">
            <span class="meta-label">Estado</span>
            <span class="meta-value {{ $credit->payment->status === 'posted' ? 'status-ok' : 'status-void' }}">{{ $credit->payment->status === 'posted' ? 'Acreditado' : 'Anulado' }}</span>
        </td>
    </tr>
    @if($credit->payment->rate_source)
    <tr>
        <td colspan="4">
            <span class="meta-label">Fuente de la tasa</span>
            <span class="meta-value">{{ $credit->payment->rate_source }} ({{ $credit->payment->rate_reference_date?->format('d/m/Y') }})</span>
        </td>
    </tr>
    @endif
</table>

<table class="summary-box">
    <tr>
        @if($credit->payment->credits()->count() === 1)
        <td style="width: 50%;">
            <span class="summary-label">Importe transferido en bolívares</span>
            <span class="summary-value">Bs {{ number_format($credit->payment->amount_bs_cents / 100, 2, ',', '.') }}</span>
        </td>
        @endif
        <td>
            <span class="summary-label">Abono acreditado al inmueble {{ $credit->property->code }}</span>
            <span class="summary-value summary-ok">USD {{ number_format($credit->amount_usd_cents / 100, 2, ',', '.') }}</span>
        </td>
    </tr>
</table>

<p class="footer">Este recibo respalda el abono aplicado a la cuenta del inmueble. Conserva tu referencia bancaria original.</p>
@endsection
