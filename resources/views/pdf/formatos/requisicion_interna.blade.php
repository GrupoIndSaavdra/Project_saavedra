<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $formato->nombre ?? 'Requisición Interna' }}</title>
    <style>
        @page {
            size: letter landscape;
            margin: 7mm 9mm;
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

        .main-table {
            border: 1.2px solid #000000;
        }

        .main-table td,
        .main-table th {
            border: 1px solid #000000;
            padding: 3px 4px;
            vertical-align: middle;
        }

        .logo-cell {
            text-align: center;
            vertical-align: middle;
            padding: 4px 4px;
        }

        .logo-cell img {
            width: 102px;
            height: auto;
        }

        .doc-title {
            text-align: center;
            font-size: 10.5pt;
            font-weight: bold;
            letter-spacing: 0.2px;
            padding: 4px 6px;
        }

        .meta-inner-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .meta-inner-table td {
            border: none;
            border-right: 1px solid #000000;
            padding: 4px 6px;
            font-size: 8pt;
            text-align: left;
            vertical-align: middle;
        }

        .meta-inner-table td:last-child {
            border-right: none;
        }

        .sub-banner {
            text-align: center;
            font-size: 9pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            padding: 4px 6px;
        }

        .col-head {
            text-align: center;
            font-size: 7.8pt;
            font-weight: normal;
            line-height: 1.2;
            padding: 4px 3px;
        }

        .col-head-sm {
            text-align: center;
            font-size: 7pt;
            font-weight: normal;
            line-height: 1.15;
            padding: 3px 2px;
        }

        .data-row td {
            height: 19px;
            padding: 1.5px 3px;
            font-size: 7pt;
            line-height: 1.1;
            word-wrap: break-word;
            overflow: hidden;
        }

        .cell-center {
            text-align: center;
        }

        .cell-left {
            text-align: left;
        }

        .cell-prio {
            text-align: center;
            font-weight: bold;
            font-size: 8.5pt;
        }
    </style>
</head>
<body>
@php
    $datos         = is_array($datos ?? null) ? $datos : [];
    $codigo        = trim((string) ($campos['codigo'] ?? $formato->codigo ?? 'F-ALT-REI'));
    $version       = trim((string) ($campos['version'] ?? '3'));
    $fechaRevision = trim((string) ($campos['fecha_revision'] ?? '12 Febrero 2024'));
    $folioInput    = isset($datos['folio']) ? trim((string) $datos['folio']) : '';
    $folio         = $folioInput !== '' ? $folioInput : trim((string) ($campos['folio'] ?? ''));
    $filas         = isset($datos['filas']) && is_array($datos['filas']) ? array_values($datos['filas']) : [];
    $logoPath      = public_path('images/logos/lg_saavedra.png');
@endphp

<table class="main-table">
    <colgroup>
        <col style="width: 7%;">
        <col style="width: 6.5%;">
        <col style="width: 5%;">
        <col style="width: 28.5%;">
        <col style="width: 3.5%;">
        <col style="width: 3.5%;">
        <col style="width: 10%;">
        <col style="width: 14%;">
        <col style="width: 12%;">
        <col style="width: 10%;">
    </colgroup>

    {{-- Cabecera documental (3 filas) --}}
    <tr>
        <td colspan="3" rowspan="3" class="logo-cell">
            @if(file_exists($logoPath))
                <img src="{{ $logoPath }}" alt="Industrial Saavedra">
            @else
                <strong>INDUSTRIAL SAAVEDRA</strong>
            @endif
        </td>
        <td colspan="7" class="doc-title">
            REQUISICIÓN INTERNA INSUMOS, HERRAMIENTAS Y MATERIALES
        </td>
    </tr>
    <tr>
        <td colspan="7" style="padding: 0;">
            <table class="meta-inner-table">
                <tr>
                    <td style="width: 21%;">Código: {{ $codigo }}</td>
                    <td style="width: 14%;">Versión: {{ $version }}</td>
                    <td style="width: 34%;">Fecha de revisión: {{ $fechaRevision }}</td>
                    <td style="width: 31%;">Folio: {{ $folio }}</td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td colspan="7" class="sub-banner">
            ALMACEN TECAMAC
        </td>
    </tr>

    {{-- Encabezados de la tabla de captura (3 niveles) --}}
    <tr>
        <th rowspan="3" class="col-head">Fecha</th>
        <th rowspan="3" class="col-head">Cantidad</th>
        <th rowspan="3" class="col-head">Uds</th>
        <th rowspan="3" class="col-head">Descripción</th>
        <th colspan="5" class="col-head">Revisión de Datos con Jefes de Área</th>
        <th class="col-head-sm">Exclusivo<br>solicitud de<br>Modelos</th>
    </tr>
    <tr>
        <th colspan="2" class="col-head-sm">PRIORIDAD</th>
        <th rowspan="2" class="col-head-sm">Área Solicitante</th>
        <th rowspan="2" class="col-head-sm">Nombre del Solicitante</th>
        <th rowspan="2" class="col-head-sm">Autoriza</th>
        <th rowspan="2" class="col-head-sm">Recibe<br>Proveedor</th>
    </tr>
    <tr>
        <th class="col-head-sm">URG</th>
        <th class="col-head-sm">ORD</th>
    </tr>

    {{-- 18 renglones (llenos con los datos capturados + resto en blanco) --}}
    @for($i = 0; $i < 18; $i++)
        @php
            $fila = $filas[$i] ?? null;
            $prio = strtoupper(trim((string) ($fila['prioridad'] ?? '')));
        @endphp
        <tr class="data-row">
            <td class="cell-center">{{ !empty($fila['fecha']) ? $fila['fecha'] : '' }}</td>
            <td class="cell-center">{{ isset($fila['cantidad']) && $fila['cantidad'] !== '' ? $fila['cantidad'] : '' }}</td>
            <td class="cell-center">{{ !empty($fila['uds']) ? $fila['uds'] : '' }}</td>
            <td class="cell-left">{{ !empty($fila['descripcion']) ? $fila['descripcion'] : '' }}</td>
            <td class="cell-prio">{{ $prio === 'URG' ? 'X' : '' }}</td>
            <td class="cell-prio">{{ $prio === 'ORD' ? 'X' : '' }}</td>
            <td class="cell-center">{{ !empty($fila['area_solicitante']) ? $fila['area_solicitante'] : '' }}</td>
            <td class="cell-left">{{ !empty($fila['nombre_solicitante']) ? $fila['nombre_solicitante'] : '' }}</td>
            <td class="cell-left">{{ !empty($fila['autoriza']) ? $fila['autoriza'] : '' }}</td>
            <td class="cell-left">{{ !empty($fila['recibe_proveedor']) ? $fila['recibe_proveedor'] : '' }}</td>
        </tr>
    @endfor
</table>
</body>
</html>
