@extends('documentos.plantilla', ['title' => 'Recibo de pago', 'documentId' => $credit->id])
@section('content')
<h2>Recibo de pago #{{ str_pad($credit->id, 6, '0', STR_PAD_LEFT) }} · {{ $credit->property->codigo }}</h2>

<table class="doc-meta">
    <tr>
        <td style="width: 18%;">
            <span class="meta-label">Identificación</span>
            <span class="meta-value">#{{ str_pad((string) $credit->id, 6, '0', STR_PAD_LEFT) }}</span>
        </td>
        <td style="width: 20%;">
            <span class="meta-label">Fecha de transferencia</span>
            <span class="meta-value">{{ $credit->payment->fecha_pago->format('d/m/Y') }}</span>
        </td>
        <td style="width: 24%;">
            <span class="meta-label">Referencia bancaria</span>
            <span class="meta-value">{{ $credit->payment->referencia }}</span>
        </td>
        <td style="width: 20%;">
            <span class="meta-label">Tasa aplicada</span>
            <span class="meta-value">{{ number_format($credit->payment->tasa_millonesimas / 1000000, 6, ',', '.') }} Bs/USD</span>
        </td>
        <td style="width: 18%;">
            <span class="meta-label">Estado</span>
            <span class="meta-value {{ $credit->payment->estado === 'posted' ? 'status-ok' : 'status-void' }}">{{ $credit->payment->estado === 'posted' ? 'Acreditado' : 'Anulado' }}</span>
        </td>
    </tr>
    @if($credit->payment->fuente_tasa)
    <tr>
        <td colspan="5">
            <span class="meta-label">Fuente de la tasa</span>
            <span class="meta-value">{{ $credit->payment->fuente_tasa }} ({{ $credit->payment->fecha_referencia_tasa?->format('d/m/Y') }})</span>
        </td>
    </tr>
    @endif
</table>

<table class="summary-box">
    <tr>
        @if(($credit->payment->relationLoaded('credits') ? $credit->payment->credits->count() : $credit->payment->credits()->count()) === 1)
        <td style="width: 50%;">
            <span class="summary-label">Importe transferido en bolívares</span>
            <span class="summary-value">Bs {{ number_format($credit->payment->importe_centimos_bs / 100, 2, ',', '.') }}</span>
        </td>
        @endif
        <td>
            <span class="summary-label">Abono acreditado al inmueble {{ $credit->property->codigo }}</span>
            <span class="summary-value summary-ok">USD {{ number_format($credit->importe_centavos_usd / 100, 2, ',', '.') }}</span>
        </td>
    </tr>
</table>

<p class="footer">Este recibo respalda el abono aplicado a la cuenta del inmueble. Conserva tu referencia bancaria original.</p>
@endsection
