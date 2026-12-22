<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $formato->nombre ?? 'Vale de Consumo' }}</title>
@php
    $datos            = is_array($datos ?? null) ? $datos : [];
    $valesData        = isset($datos['vales']) && is_array($datos['vales']) ? array_values($datos['vales']) : [];
    $codigo           = trim((string) ($campos['codigo'] ?? $formato->codigo ?? '4ALM-02'));
    $fechaElaboracion = trim((string) ($campos['fecha_elaboracion'] ?? '12-sep-25'));
    $fechaRevision    = trim((string) ($campos['fecha_revision'] ?? '12-sep-25'));
    $fechaAprobacion  = trim((string) ($campos['fecha_aprobacion'] ?? '14-oct-25'));
    $nivelRevision    = trim((string) ($campos['nivel_revision'] ?? '0'));
    $logoPath         = public_path('images/logos/lg_saavedra.png');

    // Autoajuste dinámico según densidad de los 4 vales para mantener los 4 en 1 sola página
    $maxRowLines = 7;
    $maxObsLen   = 0;
    for ($vi = 0; $vi < 4; $vi++) {
        $vv = is_array($valesData[$vi] ?? null) ? $valesData[$vi] : [];
        $maxObsLen = max($maxObsLen, mb_strlen((string) ($vv['observaciones'] ?? ''), 'UTF-8'));
        $parts = is_array($vv['partidas'] ?? null) ? array_values($vv['partidas']) : [];
        $lines = 0;
        for ($li = 0; $li < 7; $li++) {
            $it = $parts[$li] ?? null;
            if (! $it) {
                $lines += 1;
                continue;
            }
            $dLen = mb_strlen((string) ($it['descripcion'] ?? ''), 'UTF-8');
            $eLen = mb_strlen((string) ($it['estado_herramienta'] ?? ''), 'UTF-8');
            $lines += max(1, (int) ceil($dLen / 34), (int) ceil($eLen / 20));
        }
        $maxRowLines = max($maxRowLines, $lines);
    }

    $isDense     = ($maxRowLines > 9 || $maxObsLen > 95);
    $pageMargin  = $isDense ? '4mm 6mm' : '6mm 7mm';
    $gapRowH     = $isDense ? '8px' : '16px';
    $valePad     = $isDense ? '3.5px 5px 3px 5px' : '5px 6px 4px 6px';
    $itemFont    = $isDense ? '5.4pt' : '6.3pt';
    $itemH       = $isDense ? '10.5px' : '13.5px';
    $itemPad     = $isDense ? '0.5px 2px' : '1px 3px';
    $obsH        = $isDense ? '22px' : '30px';
    $obsFont     = $isDense ? '5.4pt' : '6.2pt';
    $signRolePb  = $isDense ? '5px' : '10px';
    $logoW       = $isDense ? '62px' : '70px';
@endphp
    <style>
        @page {
            size: letter landscape;
            margin: {{ $pageMargin }};
        }

        body {
            font-family: Helvetica, Arial, sans-serif;
            font-size: 6.8pt;
            color: #000000;
            margin: 0;
            padding: 0;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            table-layout: fixed;
        }

        .sheet-grid {
            width: 100%;
            border-collapse: collapse;
        }

        .sheet-cell {
            width: 48.6%;
            vertical-align: top;
            padding: 0;
        }

        .sheet-gap-col {
            width: 2.8%;
            padding: 0;
        }

        .sheet-gap-row td {
            height: {{ $gapRowH }};
            padding: 0;
        }

        .vale-box {
            border: 1px solid #000000;
            padding: {{ $valePad }};
        }

        .vale-top-table td {
            vertical-align: top;
            padding: 0;
        }

        .vale-title {
            text-align: center;
            font-size: {{ $isDense ? '8.5pt' : '9pt' }};
            font-weight: bold;
            letter-spacing: 0.3px;
            padding: 1px 0 2px 0;
        }

        .meta-table {
            border: 1px solid #000000;
        }

        .meta-table th {
            background-color: #1f1f1f;
            color: #ffffff;
            font-size: 5.6pt;
            font-weight: bold;
            text-align: center;
            border: 1px solid #000000;
            padding: 1.5px 2px;
        }

        .meta-table td {
            font-size: 6.3pt;
            text-align: center;
            border: 1px solid #000000;
            padding: 1.5px 2px;
            height: 11px;
        }

        .logo-code-table {
            border: 1px solid #000000;
        }

        .logo-code-table td {
            border: 1px solid #000000;
            text-align: center;
            vertical-align: middle;
        }

        .vale-logo-cell {
            padding: 2px 3px 1px 3px;
            height: {{ $isDense ? '18px' : '22px' }};
        }

        .vale-logo-cell img {
            width: {{ $logoW }};
            height: auto;
        }

        .vale-code-label {
            background-color: #1f1f1f;
            color: #ffffff;
            font-size: 5.6pt;
            font-weight: bold;
            padding: 1px 2px;
        }

        .vale-code-val {
            font-size: 6.5pt;
            font-weight: bold;
            padding: 1px 2px;
        }

        .info-fields-table {
            margin-top: {{ $isDense ? '2.5px' : '4px' }};
        }

        .info-fields-table td {
            font-size: 6.2pt;
            padding: 1.5px 2px 1px 0;
            vertical-align: bottom;
        }

        .field-line {
            border-bottom: 0.8px solid #000000;
            height: 10px;
            padding-left: 3px !important;
            font-weight: bold;
            font-size: 6.2pt;
            white-space: nowrap;
            overflow: hidden;
        }

        .areas-table {
            margin-top: {{ $isDense ? '2.5px' : '4px' }};
            margin-bottom: {{ $isDense ? '2.5px' : '4px' }};
        }

        .areas-table td {
            font-size: 6.2pt;
            vertical-align: middle;
            padding: 1px 2px;
        }

        .chk-box {
            display: inline-block;
            width: 10px;
            height: 10px;
            line-height: 10px;
            text-align: center;
            font-size: 7pt;
            font-weight: bold;
            border: 1px solid #000000;
            vertical-align: middle;
            margin-left: 3px;
        }

        .items-table {
            border: 1px solid #000000;
        }

        .items-table th {
            border: 1px solid #000000;
            background-color: #f2f2f2;
            font-size: 6pt;
            font-weight: bold;
            text-align: center;
            padding: 2px 2px;
            line-height: 1.08;
        }

        .items-table td {
            border: 1px solid #000000;
            height: {{ $itemH }};
            padding: {{ $itemPad }};
            font-size: {{ $itemFont }};
            line-height: 1.05;
            vertical-align: middle;
            overflow: hidden;
            word-wrap: break-word;
            word-break: break-word;
        }

        .it-center {
            text-align: center;
        }

        .it-left {
            text-align: left;
        }

        .obs-table {
            margin-top: {{ $isDense ? '2.5px' : '4px' }};
            border: 1px solid #000000;
        }

        .obs-table td {
            border: 1px solid #000000;
            height: {{ $obsH }};
            vertical-align: top;
            padding: 2px 4px;
            font-size: {{ $obsFont }};
            line-height: 1.12;
            word-wrap: break-word;
            word-break: break-word;
        }

        .obs-text {
            font-weight: normal;
            color: #000000;
        }

        .sign-table {
            margin-top: {{ $isDense ? '2.5px' : '4px' }};
        }

        .sign-table td {
            font-size: 6pt;
            padding: 0 6px;
            vertical-align: top;
        }

        .sign-role {
            text-align: left;
            padding-bottom: {{ $signRolePb }};
        }

        .sign-name {
            text-align: center;
            font-size: 6.2pt;
            font-weight: bold;
            min-height: 8px;
            line-height: 8px;
            padding-bottom: 1px;
        }

        .sign-line {
            border-top: 0.8px solid #000000;
            text-align: center;
            padding-top: 1.5px;
            font-size: 6pt;
        }
    </style>
</head>
<body>
<table class="sheet-grid">
    @for($row = 0; $row < 2; $row++)
        <tr>
            @for($col = 0; $col < 2; $col++)
                @php
                    $valeIdx = ($row * 2) + $col;
                    $v = is_array($valesData[$valeIdx] ?? null) ? $valesData[$valeIdx] : [];
                    $areas = is_array($v['areas'] ?? null) ? $v['areas'] : [];
                    $partidas = is_array($v['partidas'] ?? null) ? array_values($v['partidas']) : [];
                @endphp
                @if($col === 1)
                    <td class="sheet-gap-col">&nbsp;</td>
                @endif
                <td class="sheet-cell">
                    <div class="vale-box">
                        {{-- Cabecera del Vale --}}
                        <table class="vale-top-table">
                            <tr>
                                <td style="width: 74%; padding-right: 4px;">
                                    <div class="vale-title">VALE DE CONSUMO</div>
                                    <table class="meta-table">
                                        <tr>
                                            <th style="width: 26%;">Fecha de Elaboración</th>
                                            <th style="width: 25%;">Fecha de Revisión</th>
                                            <th style="width: 26%;">Fecha de Aprobación</th>
                                            <th style="width: 23%;">Nivel de Revisión</th>
                                        </tr>
                                        <tr>
                                            <td>{{ $fechaElaboracion }}</td>
                                            <td>{{ $fechaRevision }}</td>
                                            <td>{{ $fechaAprobacion }}</td>
                                            <td>{{ $nivelRevision }}</td>
                                        </tr>
                                    </table>
                                </td>
                                <td style="width: 26%;">
                                    <table class="logo-code-table">
                                        <tr>
                                            <td class="vale-logo-cell">
                                                @if(file_exists($logoPath))
                                                    <img src="{{ $logoPath }}" alt="Industrial Saavedra">
                                                @else
                                                    <strong>INDUSTRIAL SAAVEDRA</strong>
                                                @endif
                                            </td>
                                        </tr>
                                        <tr>
                                            <td class="vale-code-label">Código</td>
                                        </tr>
                                        <tr>
                                            <td class="vale-code-val">{{ $codigo }}</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </table>

                        {{-- Campos de captura de cabecera --}}
                        <table class="info-fields-table">
                            <tr>
                                <td style="width: 14%;">FECHA:</td>
                                <td style="width: 39%;" class="field-line">{{ !empty($v['fecha']) ? $v['fecha'] : '' }}</td>
                                <td style="width: 7%;">&nbsp;</td>
                                <td style="width: 11%;">O.T.</td>
                                <td style="width: 29%;" class="field-line">{{ !empty($v['ot']) ? $v['ot'] : '' }}</td>
                            </tr>
                            <tr>
                                <td>OPERACIÓN:</td>
                                <td class="field-line">{{ !empty($v['operacion']) ? $v['operacion'] : '' }}</td>
                                <td>&nbsp;</td>
                                <td>FOLIO</td>
                                <td class="field-line">{{ !empty($v['folio']) ? $v['folio'] : '' }}</td>
                            </tr>
                            <tr>
                                <td>MAQUINA:</td>
                                <td class="field-line">{{ !empty($v['maquina']) ? $v['maquina'] : '' }}</td>
                                <td colspan="3">&nbsp;</td>
                            </tr>
                        </table>

                        {{-- Casillas de selección de área --}}
                        <table class="areas-table">
                            <tr>
                                <td style="width: 34%;">Maquinados TEC <span class="chk-box">{{ !empty($areas['maquinados_tec']) ? 'X' : '' }}</span></td>
                                <td style="width: 34%; text-align: center;">Maquinados Mex <span class="chk-box">{{ !empty($areas['maquinados_mex']) ? 'X' : '' }}</span></td>
                                <td style="width: 32%; text-align: right;">Acabados Mex <span class="chk-box">{{ !empty($areas['acabados_mex']) ? 'X' : '' }}</span></td>
                            </tr>
                        </table>

                        {{-- Tabla de partidas (7 renglones) --}}
                        <table class="items-table">
                            <tr>
                                <th style="width: 10%;">Cantidad</th>
                                <th style="width: 42%;">Descripción</th>
                                <th style="width: 13%;">Código</th>
                                <th style="width: 10%;">A Cambio<br>S/N)</th>
                                <th style="width: 25%;">Estado de la Herramienta</th>
                            </tr>
                            @for($line = 0; $line < 7; $line++)
                                @php $item = $partidas[$line] ?? null; @endphp
                                <tr>
                                    <td class="it-center">{{ isset($item['cantidad']) && $item['cantidad'] !== '' ? $item['cantidad'] : '' }}</td>
                                    <td class="it-left">{{ !empty($item['descripcion']) ? $item['descripcion'] : '' }}</td>
                                    <td class="it-center">{{ !empty($item['codigo']) ? $item['codigo'] : '' }}</td>
                                    <td class="it-center">{{ !empty($item['a_cambio']) ? $item['a_cambio'] : '' }}</td>
                                    <td class="it-left">{{ !empty($item['estado_herramienta']) ? $item['estado_herramienta'] : '' }}</td>
                                </tr>
                            @endfor
                        </table>

                        {{-- Observaciones --}}
                        <table class="obs-table">
                            <tr>
                                <td>
                                    <strong>OBSERVACIONES:</strong>
                                    @if(!empty($v['observaciones']))
                                        <span class="obs-text"> {{ $v['observaciones'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        </table>

                        {{-- Firmas --}}
                        <table class="sign-table">
                            <tr>
                                <td style="width: 46%;">
                                    <div class="sign-role">Solicitante</div>
                                    <div class="sign-name">{{ !empty($v['solicitante']) ? $v['solicitante'] : '' }}</div>
                                    <div class="sign-line">Nombre y Firma</div>
                                </td>
                                <td style="width: 8%;">&nbsp;</td>
                                <td style="width: 46%;">
                                    <div class="sign-role">Supervisor</div>
                                    <div class="sign-name">{{ !empty($v['supervisor']) ? $v['supervisor'] : '' }}</div>
                                    <div class="sign-line">Nombre y Firma</div>
                                </td>
                            </tr>
                        </table>
                    </div>
                </td>
            @endfor
        </tr>
        @if($row === 0)
            <tr class="sheet-gap-row">
                <td colspan="3">&nbsp;</td>
            </tr>
        @endif
    @endfor
</table>
</body>
</html>
