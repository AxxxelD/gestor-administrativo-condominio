<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 28px 34px 36px; }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #1c2b23;
            font-size: 9.5px;
            line-height: 1.45;
            margin: 0;
        }
        h1 {
            font-family: 'DejaVu Serif', Georgia, serif;
            font-size: 18px;
            line-height: 1.15;
            margin: 0 0 3px;
            color: #183f36;
            font-weight: bold;
        }
        h2 {
            font-family: 'DejaVu Serif', Georgia, serif;
            font-size: 13.5px;
            line-height: 1.25;
            margin: 16px 0 8px;
            color: #183f36;
            font-weight: bold;
        }
        p { margin: 3px 0; }
        .muted { color: #536358; }
        .number { text-align: right; white-space: nowrap; }
        .demo {
            background: #fceee9;
            border: 1px solid #ebbdb0;
            color: #8f3021;
            font-weight: bold;
            font-size: 8.5px;
            padding: 5px 8px;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        table.doc-header {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 16px;
            border-bottom: 2px solid #183f36;
        }
        table.doc-header td {
            border: 0;
            padding: 0 0 12px;
            vertical-align: top;
        }
        .brand-accent {
            border-left: 4px solid #e7ec9d;
            padding-left: 10px;
        }
        .brand-meta {
            color: #536358;
            font-size: 8.5px;
            margin: 1px 0;
        }
        .doc-tag {
            display: inline-block;
            background: #e8f0ea;
            border: 1px solid #bfd9c4;
            color: #183f36;
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            padding: 4px 10px;
        }
        .doc-id {
            color: #183f36;
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 0.4px;
            margin: 5px 0 0;
        }
        .doc-subtitle {
            color: #536358;
            font-size: 8.5px;
            margin-top: 3px;
        }
        table.doc-meta {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 14px;
            background: #f6f7f2;
            border: 1px solid #d5dcd0;
        }
        table.doc-meta td {
            padding: 7px 10px;
            border-bottom: 1px solid #e5e9e1;
            border-right: 1px solid #e5e9e1;
            vertical-align: top;
        }
        table.doc-meta tr:last-child td { border-bottom: 0; }
        table.doc-meta td:last-child { border-right: 0; }
        .meta-label {
            display: block;
            font-size: 7.5px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #536358;
            margin-bottom: 2px;
        }
        .meta-value {
            font-size: 10px;
            font-weight: bold;
            color: #1c2b23;
        }
        table.summary-box {
            width: 100%;
            border-collapse: collapse;
            margin: 12px 0 14px;
            background: #fafbf7;
            border: 1px solid #cfd79a;
        }
        table.summary-box td {
            padding: 9px 12px;
            border: 0;
            border-right: 1px solid #e5e9e1;
            vertical-align: middle;
        }
        table.summary-box td:last-child { border-right: 0; }
        .summary-label {
            display: block;
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #536358;
            margin-bottom: 3px;
        }
        .summary-value {
            font-size: 13px;
            font-weight: bold;
            color: #183f36;
        }
        .summary-due { color: #8c471b; }
        .summary-ok { color: #1d5635; }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }
        table.data-table th {
            text-align: left;
            background: #e8f0ea;
            color: #183f36;
            padding: 7px 7px;
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border-top: 1px solid #bfd9c4;
            border-bottom: 1px solid #bfd9c4;
        }
        table.data-table th.number { text-align: right; }
        table.data-table td {
            padding: 5.5px 7px;
            border-bottom: 1px solid #e5e9e1;
        }
        table.data-table tr { page-break-inside: avoid; }
        .categoria td {
            background: #edf1cd;
            color: #183f36;
            font-weight: bold;
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding-top: 6px;
            padding-bottom: 6px;
        }
        .subtotal td {
            background: #fafbf7;
            color: #3b4d42;
            font-weight: bold;
            border-bottom: 1px solid #d5dcd0;
        }
        .total td {
            background: #183f36;
            color: #ffffff;
            font-weight: bold;
            padding: 7px;
            border-bottom: 0;
        }
        .status-ok { color: #1d5635; font-weight: bold; }
        .status-due { color: #8c471b; font-weight: bold; }
        .status-void { color: #8f3021; font-weight: bold; }
        .info-panel {
            background: #f6f7f2;
            border: 1px solid #e5e9e1;
            padding: 8px 10px;
            margin-top: 12px;
        }
        .notes { white-space: pre-line; margin-top: 8px; color: #3b4d42; }
        .footer {
            margin-top: 18px;
            padding-top: 8px;
            border-top: 1px solid #e5e9e1;
            color: #536358;
            font-size: 8.5px;
        }
    </style>
</head>
<body>
    @if($settings['demo'] ?? false)<p class="demo">DEMOSTRACIÓN · Datos ficticios</p>@endif
    <table class="doc-header">
        <tr>
            <td style="width: 66%;">
                <div class="brand-accent">
                    <h1>{{ $settings['condominium_name'] }}</h1>
                    @if(!empty($settings['rif']))<p class="brand-meta">{{ $settings['rif'] }}</p>@endif
                    @if(!empty($settings['contact_email']))<p class="brand-meta">{{ $settings['contact_email'] }}</p>@endif
                </div>
            </td>
            <td style="width: 34%; text-align: right;">
                <span class="doc-tag">{{ $title }}</span>
                @if(isset($documentId) && $documentId !== '')
                    <p class="doc-id">ID #{{ str_pad((string) $documentId, 6, '0', STR_PAD_LEFT) }}</p>
                @endif
                <p class="doc-subtitle">Administración del condominio</p>
            </td>
        </tr>
    </table>
    @yield('content')
</body>
</html>
