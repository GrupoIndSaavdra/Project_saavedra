<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $formato->nombre ?? 'Requisición Interna' }}</title>
@php
    $datos         = is_array($datos ?? null) ? $datos : [];
    $codigo        = trim((string) ($campos['codigo'] ?? $formato->codigo ?? 'F-ALT-REI'));
    $version       = trim((string) ($campos['version'] ?? '3'));
    $fechaRevision = trim((string) ($campos['fecha_revision'] ?? '12 Febrero 2024'));
    $folioInput    = isset($datos['folio']) ? trim((string) $datos['folio']) : '';
    $folio         = $folioInput !== '' ? $folioInput : trim((string) ($campos['folio'] ?? ''));
    $filas         = isset($datos['filas']) && is_array($datos['filas']) ? array_values($datos['filas']) : [];
    $logoPath      = public_path('images/logos/lg_saavedra.png');

    // Autoajuste dinámico según volumen de texto capturado para garantizar 1 sola página sin encimes
    $totalVisualLines = 0;
    for ($k = 0; $k < 18; $k++) {
        $f = $filas[$k] ?? null;
        if (! $f) {
            $totalVisualLines += 1;
            continue;
        }
        $descLen = mb_strlen((string) ($f['descripcion'] ?? ''), 'UTF-8');
        $solLen  = mb_strlen((string) ($f['nombre_solicitante'] ?? ''), 'UTF-8');
        $autLen  = mb_strlen((string) ($f['autoriza'] ?? ''), 'UTF-8');
        $provLen = mb_strlen((string) ($f['recibe_proveedor'] ?? ''), 'UTF-8');
        $rowLines = max(
            1,
            (int) ceil($descLen / 46),
            (int) ceil($solLen / 20),
            (int) ceil($autLen / 18),
            (int) ceil($provLen / 16)
        );
        $totalVisualLines += $rowLines;
    }

    $densityLevel = $totalVisualLines > 32 ? 2 : ($totalVisualLines > 22 ? 1 : 0);
    $pageMargin   = $densityLevel === 2 ? '5mm 7mm' : ($densityLevel === 1 ? '6mm 8mm' : '7mm 9mm');
    $rowFontSize  = $densityLevel === 2 ? '5.6pt' : ($densityLevel === 1 ? '6.3pt' : '7pt');
    $rowHeight    = $densityLevel === 2 ? '13px' : ($densityLevel === 1 ? '16px' : '19px');
    $rowPadding   = $densityLevel === 2 ? '1px 2.5px' : '1.5px 3px';
    $rowLineH     = $densityLevel === 2 ? '1.05' : '1.1';
    $logoWidth    = $densityLevel === 2 ? '88px' : '102px';
@endphp
    <style>
        @page {
            size: letter landscape;
            margin: {{ $pageMargin }};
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
            padding: 2.5px 3.5px;
            vertical-align: middle;
        }

        .logo-cell {
            text-align: center;
            vertical-align: middle;
            padding: 3px 4px;
        }

        .logo-cell img {
            width: {{ $logoWidth }};
            height: auto;
        }

        .doc-title {
            text-align: center;
            font-size: 10.5pt;
            font-weight: bold;
            letter-spacing: 0.2px;
            padding: 3.5px 6px;
        }

        .meta-inner-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .meta-inner-table td {
            border: none;
            border-right: 1px solid #000000;
            padding: 3.5px 6px;
            font-size: 8pt;
            text-align: left;
            vertical-align: middle;
        }

        .meta-inner-table td:last-child {
            border-right: none;
        }

        .sub-banner {
            text-align: center;
            font-size: 8.8pt;
            font-weight: bold;
            letter-spacing: 0.4px;
            padding: 3px 6px;
        }

        .col-head {
            text-align: center;
            font-size: 7.6pt;
            font-weight: normal;
            line-height: 1.15;
            padding: 3px 3px;
        }

        .col-head-sm {
            text-align: center;
            font-size: 6.8pt;
            font-weight: normal;
            line-height: 1.12;
            padding: 2.5px 2px;
        }

        .data-row td {
            height: {{ $rowHeight }};
            padding: {{ $rowPadding }};
            font-size: {{ $rowFontSize }};
            line-height: {{ $rowLineH }};
            word-wrap: break-word;
            word-break: break-word;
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
            font-size: 8pt;
        }
    </style>
</head>
<body>
<table class="main-table">
    <colgroup>
        <col style="width: 6.5%;">
        <col style="width: 5.5%;">
        <col style="width: 4.5%;">
        <col style="width: 32%;">
        <col style="width: 3%;">
        <col style="width: 3%;">
        <col style="width: 9.5%;">
        <col style="width: 13.5%;">
        <col style="width: 12%;">
        <col style="width: 10.5%;">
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
