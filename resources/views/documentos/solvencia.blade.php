@extends('documentos.plantilla', ['title' => 'Solvencia de pago', 'documentId' => $property->id])
@section('content')
<h2>Constancia de solvencia de pago #{{ str_pad((string) $property->id, 6, '0', STR_PAD_LEFT) }}</h2>
<table class="doc-meta">
    <tr>
        <td style="width: 24%;">
            <span class="meta-label">Identificación</span>
            <span class="meta-value">#{{ str_pad((string) $property->id, 6, '0', STR_PAD_LEFT) }}</span>
        </td>
        <td style="width: 24%;">
            <span class="meta-label">Inmueble</span>
            <span class="meta-value">{{ $property->codigo }}</span>
        </td>
        <td style="width: 28%;">
            <span class="meta-label">Fecha de emisión</span>
            <span class="meta-value">{{ $issuedAt->format('d/m/Y H:i') }}</span>
        </td>
        <td style="width: 24%;">
            <span class="meta-label">Emitida por</span>
            <span class="meta-value">{{ $issuer }}</span>
        </td>
    </tr>
</table>
<p>La administración de {{ $settings['condominium_name'] }} hace constar que el inmueble
    <strong>{{ $property->codigo }}</strong> se encuentra solvente por los cargos de condominio
    registrados a la fecha de emisión ({{ $issuedAt->format('d/m/Y H:i') }}, hora de Venezuela).</p>
<table class="summary-box">
    <tr><td><span class="summary-label">Deuda pendiente del inmueble</span>
        <span class="summary-value summary-ok">USD 0,00</span></td></tr>
</table>
<p>Emitida por {{ $issuer }} en representación de la administración.</p>
@endsection
