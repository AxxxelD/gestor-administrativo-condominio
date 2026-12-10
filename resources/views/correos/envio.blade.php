<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $delivery->asunto }}</title>
</head>
<body style="margin:0;padding:0;background-color:#f6f7f2;font-family:Arial,Helvetica,sans-serif;color:#1c2b23;">
    <table rol="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f6f7f2;padding:28px 14px;">
        <tr>
            <td align="center">
                <table rol="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background-color:#ffffff;border:1px solid #d5dcd0;border-radius:10px;overflow:hidden;">
                    <tr>
                        <td style="height:4px;background-color:#e7ec9d;font-size:0;line-height:0;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td style="background-color:#183f36;padding:22px 28px;">
                            <p style="margin:0;font-family:Georgia,'Times New Roman',serif;font-size:20px;line-height:1.2;font-weight:bold;color:#ffffff;">{{ $nombreCondominio }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:26px 28px 22px;">
                            @php
                                $kindLabel = match ($delivery->clase ?? '') {
                                    'notice' => 'Aviso de cobro',
                                    'receipt' => 'Recibo de pago',
                                    'payment_report' => !empty($delivery->credito_inmueble_id) ? 'Recibo de pago' : 'Reporte de pago',
                                    'test' => 'Prueba de conexión',
                                    default => 'Comunicado del condominio',
                                };
                            @endphp
                            <p style="margin:0 0 10px;">
                                <span style="display:inline-block;background-color:#edf1cd;color:#183f36;font-size:11px;font-weight:bold;text-transform:uppercase;letter-spacing:0.5px;padding:4px 10px;border-radius:4px;">{{ $kindLabel }}</span>
                            </p>
                            <h1 style="margin:0 0 16px;font-family:Georgia,'Times New Roman',serif;font-size:22px;line-height:1.25;color:#183f36;font-weight:bold;">{{ $delivery->asunto }}</h1>
                            <p style="margin:0 0 18px;font-size:14px;line-height:1.65;color:#1c2b23;white-space:pre-line;">{{ $delivery->cuerpoMensaje() }}</p>
                            @if($delivery->cargo_id || !empty($delivery->credito_inmueble_id))
                                <table rol="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#e8f0ea;border:1px solid #bfd9c4;border-radius:6px;margin-top:8px;">
                                    <tr>
                                        <td style="padding:12px 14px;font-size:13px;line-height:1.5;color:#1d5635;font-weight:bold;">
                                            @if($delivery->cargo_id)
                                                El aviso de cobro individual en formato PDF se adjunta a este correo.
                                            @else
                                                El recibo de pago en formato PDF se adjunta a este correo.
                                            @endif
                                        </td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#fafbf7;border-top:1px solid #e5e9e1;padding:16px 28px;font-size:12px;line-height:1.5;color:#536358;">
                            Administración · {{ $nombreCondominio }}
                            @if(!empty($contactEmail))
                                <br><span style="color:#183f36;">Contacto y respuestas: {{ $contactEmail }}</span>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
