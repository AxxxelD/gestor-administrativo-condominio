@extends('documents.layout', ['title' => 'Aviso de cobro'])
@section('content')
@php
    $money = fn ($cents) => number_format($cents / 100, 2, ',', '.');
    $categories = ['sector_fixed' => 'Gastos fijos Sector C', 'sector_variable' => 'Gastos variables Sector C', 'common_fixed' => 'Gastos comunes fijos', 'common_variable' => 'Gastos comunes variables'];
    $units = $period?->units_count ?: 1;
@endphp
<h2>{{ $period ? 'Anticipo mensual · '.$period->month : 'Aviso de saldo inicial' }}</h2>
<table class="doc-meta">
    <tr>
        <td style="width: 22%;">
            <span class="meta-label">Documento</span>
            <span class="meta-value">#{{ str_pad($charge->id, 6, '0', STR_PAD_LEFT) }}</span>
        </td>
        <td style="width: 22%;">
            <span class="meta-label">Fecha de emisión</span>
            <span class="meta-value">{{ $charge->charged_on->format('d/m/Y') }}</span>
        </td>
        <td style="width: 22%;">
            <span class="meta-label">Inmueble</span>
            <span class="meta-value">TH {{ $code }}</span>
        </td>
        <td style="width: 34%;">
            <span class="meta-label">Propietario</span>
            <span class="meta-value">{{ $owners ?: '—' }}</span>
        </td>
    </tr>
</table>

<table class="data-table">
    <thead>
        <tr>
            <th>Concepto</th>
            <th class="number">Total USD</th>
            <th class="number">Por TH USD</th>
        </tr>
    </thead>
    <tbody>
    @foreach($categories as $key => $label)
        @php $group = collect($items)->where('category', $key); @endphp
        <tr class="category"><td colspan="3">{{ $label }}</td></tr>
        @foreach($group as $item)
        <tr>
            <td>{{ $item['description'] }}</td>
            <td class="number">{{ $money($item['amount_usd_cents']) }}</td>
            <td class="number">{{ $money(\App\Services\Money::ratio($item['amount_usd_cents'], 1, $units)) }}</td>
        </tr>
        @endforeach
        <tr class="subtotal">
            <td>Total {{ $label }}</td>
            <td class="number">{{ $money($group->sum('amount_usd_cents')) }}</td>
            <td class="number">{{ $money(\App\Services\Money::ratio((int) $group->sum('amount_usd_cents'), 1, $units)) }}</td>
        </tr>
    @endforeach
    @if($period)
    <tr>
        <td>Base neta</td>
        <td class="number">{{ $money($period->net_usd_cents) }}</td>
        <td class="number">{{ $money($charge->principal_usd_cents) }}</td>
    </tr>
    <tr>
        <td>Fondo de reserva {{ $period->reserve_basis_points / 100 }} %</td>
        <td class="number">{{ $money($period->reserve_usd_cents) }}</td>
        <td class="number">{{ $money($charge->reserve_usd_cents) }}</td>
    </tr>
    <tr>
        <td>Ajuste global de redondeo del reparto</td>
        <td class="number">{{ $money($period->rounding_adjustment_usd_cents) }}</td>
        <td></td>
    </tr>
    @endif
    <tr class="total">
        <td>{{ $period ? 'Total a distribuir / Alícuota por TH' : 'Saldo inicial' }}</td>
        <td class="number">{{ $period ? $money($period->total_usd_cents + $period->rounding_adjustment_usd_cents) : '' }}</td>
        <td class="number">USD {{ $money($charge->principal_usd_cents + $charge->reserve_usd_cents) }}</td>
    </tr>
    </tbody>
</table>

@if($balance !== null)
<table class="summary-box">
    <tr>
        <td>
            <span class="summary-label">{{ $balance < 0 ? 'Saldo a favor del inmueble' : 'Deuda total del TH al emitir este aviso' }}</span>
            <span class="summary-value {{ $balance < 0 ? 'summary-ok' : 'summary-due' }}">USD {{ $money(abs($balance)) }}</span>
        </td>
        <td style="text-align: right; width: 35%;">
            <span class="summary-label">Participación</span>
            <span class="summary-value">1 / {{ $units }}</span>
        </td>
    </tr>
</table>
@endif

@if(!empty($settings['bank_instructions']) || !empty($settings['notes']))
<div class="info-panel">
    @if(!empty($settings['bank_instructions']))<p class="notes" style="margin-top:0;"><strong>Instrucciones bancarias:</strong><br>{{ $settings['bank_instructions'] }}</p>@endif
    <p style="margin-top:6px;">La transferencia se realiza en bolívares a la tasa BCV aplicable en la fecha del pago. Conserva la referencia bancaria.</p>
    @if(!empty($settings['notes']))<p class="notes">{{ $settings['notes'] }}</p>@endif
</div>
@else
<p style="margin-top:10px;">La transferencia se realiza en bolívares a la tasa BCV aplicable en la fecha del pago. Conserva la referencia bancaria.</p>
@endif

<p class="footer">Participación de 1/{{ $units }}. Los valores por concepto se presentan redondeados. La cuota final y el ajuste del reparto conservan el total emitido.</p>
@endsection
