<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $formato->nombre ?? 'Control de Tiempo Extra' }}</title>
@php
    $datos         = is_array($datos ?? null) ? $datos : [];
    $bloques       = isset($datos['formatos']) && is_array($datos['formatos']) ? array_values($datos['formatos']) : [];
    $codigo        = trim((string) ($campos['codigo'] ?? $formato->codigo ?? 'F-REH-CTE'));
    $version       = trim((string) ($campos['version'] ?? '3'));
    $fechaRevision = trim((string) ($campos['fecha_revision'] ?? '27/10/2020'));
    $logoPath      = public_path('images/logos/lg_saavedra.png');

    // Autoajuste dinámico si hay motivos o nombres extensos para mantener los 2 formatos en 1 sola hoja
    $totalLinesBoth = 0;
    for ($bi = 0; $bi < 2; $bi++) {
        $blk = is_array($bloques[$bi] ?? null) ? $bloques[$bi] : [];
        $rows = is_array($blk['filas'] ?? null) ? array_values($blk['filas']) : [];
        for ($ri = 0; $ri < 9; $ri++) {
            $r = $rows[$ri] ?? null;
            if (! $r) {
                $totalLinesBoth += 1;
                continue;
            }
            $mLen = mb_strlen((string) ($r['motivo'] ?? ''), 'UTF-8');
            $tLen = mb_strlen((string) ($r['trabajador'] ?? ''), 'UTF-8');
            $totalLinesBoth += max(1, (int) ceil($mLen / 64), (int) ceil($tLen / 36));
        }
    }

    $isDense     = $totalLinesBoth > 21;
    $pageMargin  = $isDense ? '4mm 6mm' : '5mm 7mm';
    $spacerH     = $isDense ? '7px' : '12px';
    $rowFont     = $isDense ? '5.8pt' : '6.8pt';
    $rowH        = $isDense ? '10.5px' : '13.5px';
    $rowPad      = $isDense ? '0.5px 3px' : '1px 4px';
    $signMt      = $isDense ? '7px' : '12px';
    $logoW       = $isDense ? '74px' : '82px';
@endphp
    <style>
        @page {
            size: letter landscape;
            margin: {{ $pageMargin }};
        }

        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 7pt;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            table-layout: fixed;
        }

        .cte-box {
            border: 1.2px solid #000000;
            padding: {{ $isDense ? '3px 5px 4px 5px' : '4px 5px 5px 5px' }};
        }

        .cte-spacer {
            height: {{ $spacerH }};
        }

        .head-table td {
            vertical-align: middle;
            padding: 1px 2px;
        }

        .logo-cell {
            text-align: center;
        }

        .logo-cell img {
            width: {{ $logoW }};
            height: auto;
        }

        .cte-title {
            text-align: center;
            font-size: {{ $isDense ? '10.5pt' : '11.5pt' }};
            font-weight: bold;
            letter-spacing: 0.3px;
            padding-bottom: {{ $isDense ? '2px' : '4px' }};
        }

        .fecha-table {
            margin-top: 1px;
        }

        .fecha-table td {
            font-size: 7.2pt;
            font-weight: bold;
            padding: 1px 2px;
        }

        .fecha-val {
            border-bottom: 1px solid #000000;
            text-align: center;
            font-weight: bold;
            font-size: 7.5pt;
            height: 12px;
        }

        .meta-box {
            border: 1px solid #000000;
        }

        .meta-box td {
            border: 1px solid #000000;
            padding: 1.5px 3px;
            font-size: 6pt;
            font-weight: bold;
            text-align: center;
        }

        .meta-box .meta-val {
            font-weight: normal;
            font-size: 6.5pt;
        }

        .semana-wrap {
            text-align: center;
            font-size: 6.6pt;
            font-weight: bold;
        }

        .semana-box {
            display: inline-block;
            border: 1.2px solid #000000;
            border-radius: 5px;
            min-width: 34px;
            height: 16px;
            line-height: 16px;
            text-align: center;
            font-size: 8.2pt;
            font-weight: bold;
            padding: 0 4px;
            vertical-align: middle;
            margin-left: 3px;
        }

        .note-strip {
            margin-top: 2px;
            border: 1px solid #000000;
            border-bottom: none;
            font-size: 5.4pt;
            font-weight: bold;
            text-align: center;
            padding: 1.5px 4px;
            background-color: #f8f8f8;
        }

        .items-table {
            border: 1px solid #000000;
        }

        .items-table th {
            border: 1px solid #000000;
            background-color: #d9d9d9;
            font-size: 6.2pt;
            font-weight: bold;
            text-align: center;
            padding: 2.5px 2px;
            line-height: 1.08;
        }

        .items-table td {
            border: 1px solid #000000;
            height: {{ $rowH }};
            padding: {{ $rowPad }};
            font-size: {{ $rowFont }};
            line-height: 1.04;
            vertical-align: middle;
            overflow: hidden;
            word-wrap: break-word;
            word-break: break-word;
        }

        .c-center {
            text-align: center;
        }

        .c-left {
            text-align: left;
        }

        .obs-row-table {
            margin-top: 2px;
        }

        .obs-row-table td {
            vertical-align: middle;
            padding: 1.5px 3px;
        }

        .obs-notice {
            font-size: 6pt;
            font-weight: bold;
            text-align: center;
        }

        .total-box-label {
            font-size: 6.4pt;
            font-weight: bold;
            text-align: right;
            padding-right: 4px !important;
        }

        .total-box-val {
            border: 1.2px solid #000000;
            text-align: center;
            font-size: 8.2pt;
            font-weight: bold;
            height: 16px;
        }

        .signs-table {
            margin-top: {{ $signMt }};
        }

        .signs-table td {
            padding: 0 12px;
            text-align: center;
            vertical-align: bottom;
        }

        .sign-name {
            font-size: 6.6pt;
            font-weight: bold;
            min-height: 8px;
            line-height: 8px;
            padding-bottom: 1px;
        }

        .sign-line {
            border-top: 1px solid #000000;
            padding-top: 1.5px;
            font-size: 6.3pt;
            font-weight: bold;
        }
    </style>
</head>
<body>
@for($b = 0; $b < 2; $b++)
    @php
        $blk = is_array($bloques[$b] ?? null) ? $bloques[$b] : [];
        $filas = isset($blk['filas']) && is_array($blk['filas']) ? array_values($blk['filas']) : [];
        $firmas = isset($blk['firmas']) && is_array($blk['firmas']) ? $blk['firmas'] : [];
    @endphp
    <div class="cte-box">
        {{-- Cabecera --}}
        <table class="head-table">
            <tr>
                <td style="width: 17%;" class="logo-cell">
                    @if(file_exists($logoPath))
                        <img src="{{ $logoPath }}" alt="Industrial Saavedra">
                    @else
                        <strong>INDUSTRIAL SAAVEDRA</strong>
                    @endif
                </td>
                <td style="width: 39%;">
                    <div class="cte-title">CONTROL DE TIEMPO EXTRA</div>
                    <table class="fecha-table">
                        <tr>
                            <td style="width: 24%;">FECHA:</td>
                            <td style="width: 76%;" class="fecha-val">{{ !empty($blk['fecha']) ? $blk['fecha'] : '' }}</td>
                        </tr>
                    </table>
                </td>
                <td style="width: 23%;">
                    <table class="meta-box">
                        <tr>
                            <td style="width: 48%;">CODIGO:</td>
                            <td style="width: 52%;" class="meta-val">{{ $codigo }}</td>
                        </tr>
                        <tr>
                            <td>VERSION:</td>
                            <td class="meta-val">{{ $version }}</td>
                        </tr>
                        <tr>
                            <td>FECHA DE REVISION:</td>
                            <td class="meta-val">{{ $fechaRevision }}</td>
                        </tr>
                    </table>
                </td>
                <td style="width: 21%;" class="semana-wrap">
                    No. DE SEMANA:
                    <span class="semana-box">{{ !empty($blk['no_semana']) ? $blk['no_semana'] : '' }}</span>
                </td>
            </tr>
        </table>

        <div class="note-strip">
            EL FORMATO DE LLENADO TENDRÁ QUE CONTENER EL NOMBRE DE LA MÁQUINA OCUPADA POR EL OPERADOR, OPERACIÓN A REALIZAR Y ORDEN ASIGNADA.
        </div>

        {{-- Tabla de 9 trabajadores --}}
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 3.5%;">No.</th>
                    <th style="width: 24.5%;">NOMBRE DEL TRABAJADOR</th>
                    <th style="width: 8%;">HORA DE<br>ENTRADA</th>
                    <th style="width: 8%;">HORA DE<br>SALIDA</th>
                    <th style="width: 8.5%;">TOTAL HORAS<br>EXTRAS</th>
                    <th style="width: 39.5%;">MOTIVO DEL TIEMPO EXTRA</th>
                    <th style="width: 8%;">No. DE MAQS.</th>
                </tr>
            </thead>
            <tbody>
                @for($i = 0; $i < 9; $i++)
                    @php $r = $filas[$i] ?? null; @endphp
                    <tr>
                        <td class="c-center">{{ $i + 1 }}</td>
                        <td class="c-left">{{ !empty($r['trabajador']) ? $r['trabajador'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['hora_entrada']) ? $r['hora_entrada'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['hora_salida']) ? $r['hora_salida'] : '' }}</td>
                        <td class="c-center">{{ isset($r['horas_extras']) && $r['horas_extras'] !== '' ? $r['horas_extras'] : '' }}</td>
                        <td class="c-left">{{ !empty($r['motivo']) ? $r['motivo'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['no_maqs']) ? $r['no_maqs'] : '' }}</td>
                    </tr>
                @endfor
            </tbody>
        </table>

        {{-- Observaciones y Total Horas --}}
        <table class="obs-row-table">
            <tr>
                <td style="width: 72%;" class="obs-notice">
                    OBSERVACIONES: NO SE CONSIDERARÁ EL TIEMPO EXTRA SIN LAS FIRMAS REQUERIDAS &nbsp;&middot;&nbsp; LLENAR CON FORMATO DE 24 HORAS.
                </td>
                <td style="width: 19%;" class="total-box-label">TOTAL DE HORAS EXTRAS:</td>
                <td style="width: 9%;" class="total-box-val">{{ isset($blk['total_horas']) && $blk['total_horas'] !== '' ? $blk['total_horas'] : '' }}</td>
            </tr>
        </table>

        {{-- Firmas --}}
        <table class="signs-table">
            <tr>
                <td style="width: 33.3%;">
                    <div class="sign-name">{{ !empty($firmas['jefe_area']) ? $firmas['jefe_area'] : '' }}</div>
                    <div class="sign-line">JEFE DE AREA</div>
                </td>
                <td style="width: 33.3%;">
                    <div class="sign-name">{{ !empty($firmas['supervisor']) ? $firmas['supervisor'] : '' }}</div>
                    <div class="sign-line">SUPERVISOR</div>
                </td>
                <td style="width: 33.4%;">
                    <div class="sign-name">{{ !empty($firmas['gerencia']) ? $firmas['gerencia'] : '' }}</div>
                    <div class="sign-line">GERENCIA ADMINISTRATIVA</div>
                </td>
            </tr>
        </table>
    </div>

    @if($b === 0)
        <div class="cte-spacer">&nbsp;</div>
    @endif
@endfor
</body>
</html>
