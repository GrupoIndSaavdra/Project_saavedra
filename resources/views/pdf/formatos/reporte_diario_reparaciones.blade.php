<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $formato->nombre ?? 'Reporte Diario de Reparaciones' }}</title>
    <style>
        @page {
            size: letter landscape;
            margin: 5mm 7mm;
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

        .rep-box {
            border: 1px solid #000000;
            padding: 4px 5px 5px 5px;
        }

        .rep-spacer {
            height: 12px;
        }

        .head-table td {
            vertical-align: middle;
            text-align: center;
            padding: 2px 3px;
        }

        .logo-left img {
            width: 78px;
            height: auto;
        }

        .logo-right img {
            width: 82px;
            height: auto;
        }

        .rep-title {
            font-size: 10.5pt;
            font-weight: bold;
            letter-spacing: 0.3px;
        }

        .meta-strip {
            border: 1px solid #000000;
            margin-top: 2px;
        }

        .meta-strip th {
            background-color: #1f1f1f;
            color: #ffffff;
            border: 1px solid #000000;
            font-size: 6.2pt;
            font-weight: bold;
            text-align: center;
            padding: 2px 2px;
        }

        .meta-strip td {
            border: 1px solid #000000;
            font-size: 6.8pt;
            text-align: center;
            padding: 2px 2px;
            height: 11px;
        }

        .info-table {
            margin-top: 5px;
        }

        .info-table td {
            font-size: 6.8pt;
            padding: 2.5px 2px 1px 0;
            vertical-align: bottom;
        }

        .f-line {
            border-bottom: 0.8px solid #000000;
            padding-left: 3px !important;
            font-weight: bold;
            font-size: 7pt;
            height: 11px;
            overflow: hidden;
        }

        .tipos-table {
            margin-top: 4px;
            margin-bottom: 5px;
        }

        .tipos-table td {
            font-size: 6.8pt;
            vertical-align: middle;
            padding: 1px 2px;
        }

        .tipo-mark {
            font-weight: bold;
            font-size: 7.2pt;
        }

        .items-table {
            border: 1px solid #000000;
        }

        .items-table th {
            border: 1px solid #000000;
            background-color: #f4f4f4;
            font-size: 6.3pt;
            font-weight: bold;
            text-align: center;
            padding: 3px 2px;
            line-height: 1.15;
        }

        .items-table td {
            border: 1px solid #000000;
            height: 16px;
            padding: 1.5px 4px;
            font-size: 6.8pt;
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

        .auth-wrap {
            margin-top: 5px;
        }

        .auth-box {
            border: 1px solid #000000;
        }

        .auth-space {
            height: 22px;
            vertical-align: bottom;
            text-align: center;
            font-size: 6.8pt;
            font-weight: bold;
            padding: 2px 4px;
        }

        .auth-label {
            border-top: 1px solid #000000;
            text-align: center;
            font-size: 6.4pt;
            padding: 2px 3px;
        }
    </style>
</head>
<body>
@php
    $datos            = is_array($datos ?? null) ? $datos : [];
    $bloques          = isset($datos['reportes']) && is_array($datos['reportes']) ? array_values($datos['reportes']) : [];
    $codigo           = trim((string) ($campos['codigo'] ?? $formato->codigo ?? '4PRT-02'));
    $fechaElaboracion = trim((string) ($campos['fecha_elaboracion'] ?? '28/11/2025'));
    $fechaRevision    = trim((string) ($campos['fecha_revision'] ?? '28/11/2025'));
    $fechaAprobacion  = trim((string) ($campos['fecha_aprobacion'] ?? '01/12/2025'));
    $nivelRevision    = trim((string) ($campos['nivel_revision'] ?? '0'));
    $logoLeft         = public_path('images/logos/lg_saavedra2.png');
    $logoRight        = public_path('images/logos/lg_saavedra.png');
@endphp

@for($b = 0; $b < 2; $b++)
    @php
        $blk = is_array($bloques[$b] ?? null) ? $bloques[$b] : [];
        $tipos = is_array($blk['tipos'] ?? null) ? $blk['tipos'] : [];
        $filas = isset($blk['filas']) && is_array($blk['filas']) ? array_values($blk['filas']) : [];
    @endphp
    <div class="rep-box">
        {{-- Cabecera --}}
        <table class="head-table">
            <tr>
                <td style="width: 21%;" class="logo-left">
                    @if(file_exists($logoLeft))
                        <img src="{{ $logoLeft }}" alt="Maquinados y Fusiones">
                    @else
                        <strong>MAQUINADOS</strong>
                    @endif
                </td>
                <td style="width: 58%;" class="rep-title">REPORTE DIARIO DE REPARACIONES</td>
                <td style="width: 21%;" class="logo-right">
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
        <table class="info-table">
            <tr>
                <td style="width: 7%;">Fecha:</td>
                <td style="width: 19%;" class="f-line">{{ !empty($blk['fecha']) ? $blk['fecha'] : '' }}</td>
                <td style="width: 2%;">&nbsp;</td>
                <td style="width: 17%;">Nombre de Moldura:</td>
                <td style="width: 26%;" class="f-line">{{ !empty($blk['moldura']) ? $blk['moldura'] : '' }}</td>
                <td style="width: 2%;">&nbsp;</td>
                <td style="width: 14%;">Orden de Trabajo:</td>
                <td style="width: 13%;" class="f-line">{{ !empty($blk['ot']) ? $blk['ot'] : '' }}</td>
            </tr>
            <tr>
                <td colspan="2">Nombre del operador:</td>
                <td colspan="6" class="f-line">{{ !empty($blk['operador']) ? $blk['operador'] : '' }}</td>
            </tr>
        </table>

        {{-- Tipos de pieza --}}
        <table class="tipos-table">
            <tr>
                <td style="width: 6%;"><strong>Tipo:</strong></td>
                <td style="width: 12%;">Corona (<span class="tipo-mark">{{ !empty($tipos['corona']) ? 'X' : ' ' }}</span>)</td>
                <td style="width: 11%;">Molde (<span class="tipo-mark">{{ !empty($tipos['molde']) ? 'X' : ' ' }}</span>)</td>
                <td style="width: 13%;">Bombillo (<span class="tipo-mark">{{ !empty($tipos['bombillo']) ? 'X' : ' ' }}</span>)</td>
                <td style="width: 14%;">Obturador (<span class="tipo-mark">{{ !empty($tipos['obturador']) ? 'X' : ' ' }}</span>)</td>
                <td style="width: 11%;">Fondo (<span class="tipo-mark">{{ !empty($tipos['fondo']) ? 'X' : ' ' }}</span>)</td>
                <td style="width: 17%;">Otro (Especifique):</td>
                <td style="width: 16%;" class="f-line">{{ !empty($blk['otro_especifique']) ? $blk['otro_especifique'] : '' }}</td>
            </tr>
        </table>

        {{-- Tabla de 5 partidas --}}
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 8%;"># Pieza</th>
                    <th style="width: 8%;">Peso x<br>Pieza</th>
                    <th style="width: 8%;">Peso x<br>Juego</th>
                    <th style="width: 12%;">Temperatura<br>de<br>precalentado</th>
                    <th style="width: 8%;">Tiempo<br>Total</th>
                    <th style="width: 13%;">Tipo de soldadura</th>
                    <th style="width: 20%;">Parte (lugar) en que se reparo</th>
                    <th style="width: 23%;">Observaciones</th>
                </tr>
            </thead>
            <tbody>
                @for($i = 0; $i < 5; $i++)
                    @php $r = $filas[$i] ?? null; @endphp
                    <tr>
                        <td class="c-center">{{ !empty($r['no_pieza']) ? $r['no_pieza'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['peso_pieza']) ? $r['peso_pieza'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['peso_juego']) ? $r['peso_juego'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['temperatura']) ? $r['temperatura'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['tiempo_total']) ? $r['tiempo_total'] : '' }}</td>
                        <td class="c-center">{{ !empty($r['tipo_soldadura']) ? $r['tipo_soldadura'] : '' }}</td>
                        <td class="c-left">{{ !empty($r['parte_reparada']) ? $r['parte_reparada'] : '' }}</td>
                        <td class="c-left">{{ !empty($r['observaciones']) ? $r['observaciones'] : '' }}</td>
                    </tr>
                @endfor
            </tbody>
        </table>

        {{-- Firma inferior derecha --}}
        <table class="auth-wrap">
            <tr>
                <td style="width: 68%;">&nbsp;</td>
                <td style="width: 32%;">
                    <table class="auth-box">
                        <tr>
                            <td class="auth-space">{{ !empty($blk['autoriza']) ? $blk['autoriza'] : '' }}</td>
                        </tr>
                        <tr>
                            <td class="auth-label">Nombre y firma quién autoriza</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    @if($b === 0)
        <div class="rep-spacer">&nbsp;</div>
    @endif
@endfor
</body>
</html>
