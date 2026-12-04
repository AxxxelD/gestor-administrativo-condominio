@extends('documents.layout', ['title' => 'Recibo de pago'])
@section('content')
<h2>Recibo de pago {{ str_pad($credit->id, 6, '0', STR_PAD_LEFT) }} · {{ $credit->property->code }}</h2>
<p>Fecha de transferencia {{ $credit->payment->paid_on->format('d/m/Y') }} · Referencia bancaria {{ $credit->payment->reference }}</p>
<p>Tasa aplicada {{ number_format($credit->payment->rate_micros / 1000000, 6, ',', '.') }} Bs/USD
    @if($credit->payment->rate_source) · {{ $credit->payment->rate_source }} ({{ $credit->payment->rate_reference_date?->format('d/m/Y') }}) @endif
</p>
@if($credit->payment->credits()->count() === 1)
<p>Importe transferido Bs {{ number_format($credit->payment->amount_bs_cents / 100, 2, ',', '.') }}</p>
@endif
<p>Abono al TH <strong>USD {{ number_format($credit->amount_usd_cents / 100, 2, ',', '.') }}</strong></p>
<p>Estado {{ $credit->payment->status === 'posted' ? 'Acreditado' : 'Anulado' }}</p>
@endsection
