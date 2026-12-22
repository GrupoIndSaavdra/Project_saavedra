<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $formato->nombre ?? 'Rechazo de Material' }}</title>
    <style>
        @page {
            size: letter portrait;
            margin: 6mm 9mm;
        }

        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 7.5pt;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            table-layout: fixed;
        }

        .rm-spacer {
            height: 18px;
        }

        .header-box {
            border: 1.2px solid #000000;
            border-bottom: none;
        }

        .header-box td {
            border-right: 1px solid #000000;
            vertical-align: middle;
            text-align: center;
            padding: 3px 4px;
        }

        .header-box td:last-child {
            border-right: none;
        }

        .logo-left img {
            width: 82px;
            height: auto;
        }

        .logo-right img {
            width: 86px;
            height: auto;
        }

        .rm-title {
            font-size: 12pt;
            font-weight: bold;
        }

        .meta-strip {
            border: 1.2px solid #000000;
        }

        .meta-strip th {
            background-color: #1f1f1f;
            color: #ffffff;
            border: 1px solid #000000;
            font-size: 6.8pt;
            font-weight: bold;
            text-align: center;
            padding: 2.5px 3px;
        }

        .meta-strip td {
            border: 1px solid #000000;
            font-size: 7.4pt;
            text-align: center;
            padding: 2.5px 3px;
            height: 13px;
        }

        .fields-table {
            margin-top: 6px;
            margin-bottom: 6px;
        }

        .fields-table td {
            font-size: 7.2pt;
            padding: 3px 3px 1px 0;
            vertical-align: bottom;
        }

        .f-line {
            border-bottom: 0.9px solid #000000;
            padding-left: 4px !important;
            font-weight: bold;
            font-size: 7.4pt;
            height: 12px;
            overflow: hidden;
        }

        .items-table {
            border: 1.2px solid #000000;
        }

        .items-table th {
            border: 1px solid #000000;
            font-size: 7pt;
            font-weight: bold;
            text-align: center;
            padding: 4px 3px;
            line-height: 1.15;
            background-color: #f8f8f8;
        }

        .items-table td {
            border: 1px solid #000000;
            height: 16.5px;
            padding: 1.5px 3px;
            font-size: 7pt;
            vertical-align: middle;
            overflow: hidden;
            word-wrap: break-word;
        }

        .c-center {
            text-align: center;
        }

        .c-left {
            text-align: left;
        }

        .signs-outer {
            margin-top: 10px;
        }

        .signs-outer > tbody > tr > td {
            padding: 0 7px;
            vertical-align: top;
        }

        .sign-card {
            border: 1px solid #000000;
        }

        .sign-card th {
            border-bottom: 1px solid #000000;
            font-size: 6.8pt;
            font-weight: normal;
            text-align: center;
            padding: 2px 2px;
        }

        .sign-card .sign-space {
            height: 24px;
            vertical-align: bottom;
            text-align: center;
            font-size: 6.8pt;
            font-weight: bold;
            padding: 2px 3px;
        }

        .sign-card .sign-role {
            border-top: 1px solid #000000;
            font-size: 6.8pt;
            text-align: center;
            padding: 2px 2px;
        }
    </style>
</head>
<body>
@php
    $datos            = is_array($datos ?? null) ? $datos : [];
    $bloques          = isset($datos['formatos']) && is_array($datos['formatos']) ? array_values($datos['formatos']) : [];
    $codigo           = trim((string) ($campos['codigo'] ?? $formato->codigo ?? '4ALM-18'));
    $fechaElaboracion = trim((string) ($campos['fecha_elaboracion'] ?? '29-dic-25'));
    $fechaRevision    = trim((string) ($campos['fecha_revision'] ?? '05-ene-26'));
    $fechaAprobacion  = trim((string) ($campos['fecha_aprobacion'] ?? '06-ene-26'));
    $nivelRevision    = trim((string) ($campos['nivel_revision'] ?? '0'));
    $logoLeft         = public_path('images/logos/lg_saavedra2.png');
    $logoRight        = public_path('images/logos/lg_saavedra.png');
@endphp

@for($b = 0; $b < 2; $b++)
    @php
        $blk = is_array($bloques[$b] ?? null) ? $bloques[$b] : [];
        $filas = isset($blk['filas']) && is_array($blk['filas']) ? array_values($blk['filas']) : [];
        $firmas = isset($blk['firmas']) && is_array($blk['firmas']) ? $blk['firmas'] : [];
    @endphp
    <div>
        {{-- Cabecera con ambos logos --}}
        <table class="header-box">
            <tr>
                <td style="width: 22%;" class="logo-left">
                    @if(file_exists($logoLeft))
                        <img src="{{ $logoLeft }}" alt="Maquinados y Fusiones">
                    @else
                        <strong>MAQUINADOS</strong>
                    @endif
                </td>
                <td style="width: 56%;" class="rm-title">Rechazo de Material</td>
                <td style="width: 22%;" class="logo-right">
                    @if(file_exists($logoRight))
                        <img src="{{ $logoRight }}" alt="Industrial Saavedra">
                    @else
                        <strong>SAAVEDRA</strong>
                    @endif
                </td>
            </tr>
        </table>

        {{-- Franja documental --}}
        <table class="meta-strip">
            <tr>
                <th style="width: 22%;">Fecha de Elaboración</th>
                <th style="width: 20%;">Fecha de Revisión</th>
                <th style="width: 21%;">Fecha de Aprobación</th>
                <th style="width: 19%;">Nivel de Revisión</th>
                <th style="width: 18%;">Código</th>
            </tr>
            <tr>
                <td>{{ $fechaElaboracion }}</td>
                <td>{{ $fechaRevision }}</td>
                <td>{{ $fechaAprobacion }}</td>
                <td>{{ $nivelRevision }}</td>
                <td><strong>{{ $codigo }}</strong></td>
            </tr>
        </table>

        {{-- Datos generales --}}
        <table class="fields-table">
            <tr>
                <td style="width: 10%;">Proveedor:</td>
                <td style="width: 59%;" class="f-line">{{ !empty($blk['proveedor']) ? $blk['proveedor'] : '' }}</td>
                <td style="width: 5%;">&nbsp;</td>
                <td style="width: 6%;">Folio:</td>
                <td style="width: 20%;" class="f-line">{{ !empty($blk['folio']) ? $blk['folio'] : '' }}</td>
            </tr>
            <tr>
                <td colspan="2" style="padding: 0;">
                    <table>
                        <tr>
                            <td style="width: 34%;">No. De Factura o Remisión:</td>
                            <td style="width: 34%;" class="f-line">{{ !empty($blk['factura']) ? $blk['factura'] : '' }}</td>
                            <td style="width: 4%;">&nbsp;</td>
                            <td style="width: 28%; text-align: right; padding-right: 4px;">Orden de Trabajo:</td>
                        </tr>
                    </table>
                </td>
                <td colspan="3" style="padding: 0;">
                    <table>
                        <tr>
                            <td style="width: 46%;" class="f-line">{{ !empty($blk['ot']) ? $blk['ot'] : '' }}</td>
                            <td style="width: 4%;">&nbsp;</td>
                            <td style="width: 14%;">Fecha:</td>
                            <td style="width: 36%;" class="f-line">{{ !empty($blk['fecha']) ? $blk['fecha'] : '' }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
            <tr>
                <td>Moldura:</td>
                <td colspan="4" class="f-line">{{ !empty($blk['moldura']) ? $blk['moldura'] : '' }}</td>
            </tr>
        </table>

        {{-- Tabla de 6 filas --}}
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 10%;">Cantidad<br>recibida</th>
                    <th style="width: 10%;">Cantidad<br>rechazada</th>
                    <th style="width: 12%;">Pieza</th>
                    <th style="width: 35%;">Motivo de rechazo</th>
                    <th style="width: 11%;">Se requiere<br>reposición</th>
                    <th style="width: 22%;">Operación donde se generó el<br>rechazo</th>
                </tr>
            </thead>
            <tbody>
                @for($i = 0; $i < 6; $i++)
                    @php $r = $filas[$i] ?? null; @endphp
                    <tr>
                        <td class="c-center">{{ isset($r['cant_recibida']) && $r['cant_recibida'] !== '' ? $r['cant_recibida'] : '' }}</td>
                        <td class="c-center">{{ isset($r['cant_rechazada']) && $r['cant_rechazada'] !== '' ? $r['cant_rechazada'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['pieza']) ? $r['pieza'] : '' }}</td>
                        <td class="c-left">{{ !empty($r['motivo']) ? $r['motivo'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['reposicion']) ? $r['reposicion'] : '' }}</td>
                        <td class="c-left">{{ !empty($r['operacion']) ? $r['operacion'] : '' }}</td>
                    </tr>
                @endfor
            </tbody>
        </table>

        {{-- 4 cajas de firma --}}
        <table class="signs-outer">
            <tbody>
                <tr>
                    <td style="width: 25%;">
                        <table class="sign-card">
                            <tr><th>Valida</th></tr>
                            <tr><td class="sign-space">{{ !empty($firmas['valida']) ? $firmas['valida'] : '' }}</td></tr>
                            <tr><td class="sign-role">Control de calidad</td></tr>
                        </table>
                    </td>
                    <td style="width: 25%;">
                        <table class="sign-card">
                            <tr><th>Autorizo</th></tr>
                            <tr><td class="sign-space">{{ !empty($firmas['autorizo']) ? $firmas['autorizo'] : '' }}</td></tr>
                            <tr><td class="sign-role">Supervisor</td></tr>
                        </table>
                    </td>
                    <td style="width: 25%;">
                        <table class="sign-card">
                            <tr><th>Recibio</th></tr>
                            <tr><td class="sign-space">{{ !empty($firmas['recibio']) ? $firmas['recibio'] : '' }}</td></tr>
                            <tr><td class="sign-role">Proveedor</td></tr>
                        </table>
                    </td>
                    <td style="width: 25%;">
                        <table class="sign-card">
                            <tr><th>Entrega</th></tr>
                            <tr><td class="sign-space">{{ !empty($firmas['entrega']) ? $firmas['entrega'] : '' }}</td></tr>
                            <tr><td class="sign-role">Almacén</td></tr>
                        </table>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    @if($b === 0)
        <div class="rm-spacer">&nbsp;</div>
    @endif
@endfor
</body>
</html>
