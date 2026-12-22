<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $formato->nombre ?? 'Salida de Material de Maquinados Tecámac' }}</title>
    <style>
        @page {
            size: letter portrait;
            margin: 12mm 13mm;
        }

        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 8.5pt;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            table-layout: fixed;
        }

        .header-table td {
            vertical-align: middle;
            padding: 2px;
        }

        .logo-cell {
            text-align: center;
        }

        .logo-cell img {
            width: 96px;
            height: auto;
        }

        .title-block {
            text-align: center;
            line-height: 1.35;
        }

        .title-company {
            font-size: 8.8pt;
            font-weight: bold;
        }

        .title-plant {
            font-size: 8.8pt;
            font-weight: bold;
        }

        .title-doc {
            font-size: 8.2pt;
            font-weight: bold;
        }

        .meta-box {
            border: 1px solid #000000;
        }

        .meta-box td {
            border: 1px solid #000000;
            padding: 3px 5px;
            font-size: 7.4pt;
            font-weight: bold;
        }

        .meta-val {
            font-weight: normal !important;
        }

        .info-row-table {
            margin-top: 12px;
            margin-bottom: 10px;
        }

        .info-row-table td {
            font-size: 8pt;
            font-weight: bold;
            vertical-align: bottom;
            padding: 2px 3px 2px 0;
        }

        .line-val {
            border-bottom: 1px solid #000000;
            font-weight: normal !important;
            padding-left: 4px !important;
            height: 14px;
        }

        .items-table {
            border: 1px solid #000000;
        }

        .items-table th {
            border: 1px solid #000000;
            font-size: 7.4pt;
            font-weight: bold;
            text-align: center;
            padding: 5px 3px;
            background-color: #f8f8f8;
        }

        .items-table td {
            border: 1px solid #000000;
            height: 24px;
            padding: 2px 4px;
            font-size: 7.5pt;
            vertical-align: middle;
            word-wrap: break-word;
            overflow: hidden;
        }

        .t-center {
            text-align: center;
        }

        .t-left {
            text-align: left;
        }

        .signs-table {
            margin-top: 26px;
        }

        .signs-table td {
            vertical-align: bottom;
            font-size: 7pt;
            padding: 0 4px;
        }

        .sign-inner-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
        }

        .sign-label {
            font-weight: bold;
            white-space: nowrap;
            padding: 0 4px 1px 0 !important;
        }

        .sign-line-cell {
            border-bottom: 1px solid #000000;
            text-align: center;
            font-size: 7.2pt;
            height: 15px;
            padding: 0 2px 1px 2px !important;
        }

        .sign-sub {
            text-align: center;
            font-size: 7pt;
            font-weight: bold;
            padding-top: 4px;
        }
    </style>
</head>
<body>
@php
    $datos         = is_array($datos ?? null) ? $datos : [];
    $codigo        = trim((string) ($campos['codigo'] ?? $formato->codigo ?? 'F-PRO-SMT'));
    $version       = trim((string) ($campos['version'] ?? '03'));
    $fechaRevision = trim((string) ($campos['fecha_revision'] ?? '07-07-23'));
    $fechaDoc      = trim((string) ($datos['fecha'] ?? ''));
    $folioDoc      = trim((string) ($datos['folio'] ?? ''));
    $filas         = isset($datos['filas']) && is_array($datos['filas']) ? array_values($datos['filas']) : [];
    $firmas        = isset($datos['firmas']) && is_array($datos['firmas']) ? $datos['firmas'] : [];
    $logoPath      = public_path('images/logos/lg_saavedra2.png');
@endphp

{{-- Cabecera oficial --}}
<table class="header-table">
    <tr>
        <td style="width: 20%;" class="logo-cell">
            @if(file_exists($logoPath))
                <img src="{{ $logoPath }}" alt="Maquinados y Fusiones Mexicanas">
            @else
                <strong>MAQUINADOS Y FUSIONES</strong>
            @endif
        </td>
        <td style="width: 52%;" class="title-block">
            <div class="title-company">MAQUINADOS Y FUSIONES MEXICANAS S. DE R.L. DE C.V.</div>
            <div class="title-plant">PLANTA MAQUINADOS TECAMAC</div>
            <div class="title-doc">SALIDA DE MATERIAL DE MAQUINADOS TECAMAC</div>
        </td>
        <td style="width: 28%;">
            <table class="meta-box">
                <tr>
                    <td style="width: 56%;">CODIGO:</td>
                    <td style="width: 44%;" class="meta-val">{{ $codigo }}</td>
                </tr>
                <tr>
                    <td>VERSION:</td>
                    <td class="meta-val">{{ $version }}</td>
                </tr>
                <tr>
                    <td>FECHA DE REVISION</td>
                    <td class="meta-val">{{ $fechaRevision }}</td>
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- Fecha y Folio --}}
<table class="info-row-table">
    <tr>
        <td style="width: 8%;">FECHA:</td>
        <td style="width: 26%;" class="line-val">{{ $fechaDoc }}</td>
        <td style="width: 32%;">&nbsp;</td>
        <td style="width: 8%;">FOLIO:</td>
        <td style="width: 26%;" class="line-val">{{ $folioDoc }}</td>
    </tr>
</table>

{{-- Tabla principal (7 filas) --}}
<table class="items-table">
    <thead>
        <tr>
            <th style="width: 10%;">CANTIDAD</th>
            <th style="width: 9%;">UNIDAD</th>
            <th style="width: 12%;">PIEZA</th>
            <th style="width: 13%;">PROVEEDOR</th>
            <th style="width: 25%;">MOLDURA</th>
            <th style="width: 9%;">OT</th>
            <th style="width: 22%;">OBSERVACIONES</th>
        </tr>
    </thead>
    <tbody>
        @for($i = 0; $i < 7; $i++)
            @php $f = $filas[$i] ?? null; @endphp
            <tr>
                <td class="t-center">{{ isset($f['cantidad']) && $f['cantidad'] !== '' ? $f['cantidad'] : '' }}</td>
                <td class="t-center">{{ !empty($f['unidad']) ? $f['unidad'] : '' }}</td>
                <td class="t-center">{{ !empty($f['pieza']) ? $f['pieza'] : '' }}</td>
                <td class="t-left">{{ !empty($f['proveedor']) ? $f['proveedor'] : '' }}</td>
                <td class="t-left">{{ !empty($f['moldura']) ? $f['moldura'] : '' }}</td>
                <td class="t-center">{{ !empty($f['ot']) ? $f['ot'] : '' }}</td>
                <td class="t-left">{{ !empty($f['observaciones']) ? $f['observaciones'] : '' }}</td>
            </tr>
        @endfor
    </tbody>
</table>

{{-- Bloques de firmas (4 columnas) --}}
<table class="signs-table">
    <tr>
        <td style="width: 25%;">
            <table class="sign-inner-table">
                <tr>
                    <td class="sign-label" style="width: 40%;">C.CALIDAD:</td>
                    <td class="sign-line-cell" style="width: 60%;">{{ !empty($firmas['c_calidad']) ? $firmas['c_calidad'] : '' }}</td>
                </tr>
                <tr>
                    <td colspan="2" class="sign-sub">Nombre y firma</td>
                </tr>
            </table>
        </td>
        <td style="width: 24%;">
            <table class="sign-inner-table">
                <tr>
                    <td class="sign-label" style="width: 28%;">ENVIA:</td>
                    <td class="sign-line-cell" style="width: 72%;">{{ !empty($firmas['envia']) ? $firmas['envia'] : '' }}</td>
                </tr>
                <tr>
                    <td colspan="2" class="sign-sub">Nombre y firma</td>
                </tr>
            </table>
        </td>
        <td style="width: 27%;">
            <table class="sign-inner-table">
                <tr>
                    <td class="sign-label" style="width: 46%;">TRANSPORTA:</td>
                    <td class="sign-line-cell" style="width: 54%;">{{ !empty($firmas['transporta']) ? $firmas['transporta'] : '' }}</td>
                </tr>
                <tr>
                    <td colspan="2" class="sign-sub">Nombre y firma</td>
                </tr>
            </table>
        </td>
        <td style="width: 24%;">
            <table class="sign-inner-table">
                <tr>
                    <td class="sign-label" style="width: 31%;">RECIBE:</td>
                    <td class="sign-line-cell" style="width: 69%;">{{ !empty($firmas['recibe']) ? $firmas['recibe'] : '' }}</td>
                </tr>
                <tr>
                    <td colspan="2" class="sign-sub">Nombre y firma</td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
