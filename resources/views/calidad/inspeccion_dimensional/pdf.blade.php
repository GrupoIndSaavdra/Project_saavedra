<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Inspección Dimensional OT {{ $reporte->ot_id }} — {{ $reporte->clase }}</title>
    <style>
        @page {
            margin: 5mm 5mm 5mm 5mm;
            size: letter landscape;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', Arial, Helvetica, sans-serif;
            font-size: 8px;
            color: #000000;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }

        .main-container {
            width: 100%;
            border: 1.5px solid #000000;
            background: #ffffff;
            margin: 0;
            padding: 0;
        }

        /* ── Encabezado Principal ── */
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-table td {
            border: 1px solid #000000;
            padding: 4px;
            vertical-align: middle;
        }

        .title-cell {
            text-align: center;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 0.5px;
            padding: 6px 10px !important;
            background-color: #ffffff;
        }

        .logo-cell {
            width: 170px;
            text-align: center;
            padding: 4px !important;
            background-color: #ffffff;
        }

        .logo-img {
            max-height: 38px;
            max-width: 160px;
        }

        /* ── Barra de Metadatos ── */
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            text-align: center;
        }

        .meta-table th {
            background-color: #033966;
            color: #ffffff;
            font-size: 7.5px;
            font-weight: bold;
            padding: 3px 2px;
            border: 1px solid #000000;
            text-transform: uppercase;
        }

        .meta-table td {
            border: 1px solid #000000;
            padding: 3px 2px;
            font-size: 8px;
            font-weight: bold;
            background-color: #ffffff;
        }

        /* ── Secciones de Información ── */
        .section-header {
            background-color: #033966;
            color: #ffffff;
            font-size: 8px;
            font-weight: bold;
            text-align: center;
            padding: 2.5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-top: 1px solid #000000;
            border-bottom: 1px solid #000000;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table td {
            border: 1px solid #000000;
            padding: 3px 6px;
            font-size: 8px;
        }

        .lbl {
            font-weight: bold;
            color: #000000;
        }

        .val {
            font-weight: bold;
            color: #033966;
        }

        /* ── Cuerpo Principal: Tabla + Diagrama ── */
        .body-layout-table {
            width: 100%;
            border-collapse: collapse;
        }

        .body-layout-table > tbody > tr > td {
            vertical-align: top;
            padding: 0;
            border: none;
        }

        .table-side {
            width: 58%;
            border-right: 1.5px solid #000000;
        }

        .diagram-side {
            width: 42%;
            padding: 4px 6px !important;
            text-align: center;
        }

        /* ── Tabla de Mediciones ── */
        .banner-mediciones {
            background-color: #033966;
            color: #ffffff;
            font-size: 8px;
            font-weight: bold;
            text-align: center;
            padding: 2.5px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-top: 1px solid #000000;
            border-bottom: 1px solid #000000;
        }

        .medidas-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 7px;
        }

        .medidas-table th,
        .medidas-table td {
            border: 1px solid #000000;
            padding: 2px 1px;
            text-align: center;
        }

        .medidas-table th {
            background-color: #033966;
            color: #ffffff;
            font-weight: bold;
            font-size: 6.5px;
            text-transform: uppercase;
        }

        .medidas-table tr.row-nom td {
            background-color: #f1f5f9;
            font-weight: bold;
            color: #033966;
        }

        .medidas-table tr.row-tol td {
            background-color: #f8fafc;
            font-weight: bold;
            color: #334155;
        }

        .medidas-table tr.row-data:nth-child(even) td {
            background-color: #fbfcfe;
        }

        .td-num-val {
            font-weight: bold;
            background-color: #e2e8f0 !important;
            color: #033966;
            width: 18px;
        }

        .td-obs-val {
            text-align: left !important;
            padding-left: 3px !important;
            font-size: 6.5px;
        }

        /* ── Panel del Diagrama ── */
        .diagram-title {
            font-size: 9.5px;
            font-weight: bold;
            color: #033966;
            margin-bottom: 3px;
            text-transform: uppercase;
            border-bottom: 1px solid #033966;
            padding-bottom: 2px;
        }

        .diagram-img {
            width: 100%;
            height: 310px;
            border: 1px solid #cbd5e1;
            margin-bottom: 2px;
            display: block;
        }

        .legend-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 6.5px;
            text-align: left;
        }

        .legend-table td {
            padding: 1px 2px;
            border: none;
            color: #334155;
        }

        .legend-key {
            font-weight: bold;
            color: #033966;
            width: 32px;
        }

        /* ── Observaciones ── */
        .obs-container {
            border-top: 1.5px solid #000000;
            padding: 4px 6px;
            background-color: #ffffff;
        }

        .obs-label {
            font-size: 7.5px;
            font-weight: bold;
            color: #000000;
            text-transform: uppercase;
            margin-bottom: 2px;
        }

        .obs-text {
            font-size: 8px;
            color: #1e293b;
            min-height: 20px;
        }
    </style>
</head>
<body>

<div class="main-container">

    {{-- ═══ ENCABEZADO OFICIAL ═══ --}}
    <table class="header-table">
        <tr>
            <td class="title-cell">
                REPORTE DE INSPECCIÓN PARA {{ strtoupper($reporte->clase) }} (Reporte Dimensional)
            </td>
            <td class="logo-cell">
                @if(!empty($logoBase64))
                    <img src="{{ $logoBase64 }}" alt="Grupo Industrial Saavedra" class="logo-img">
                @else
                    <strong>GRUPO INDUSTRIAL SAAVEDRA</strong>
                @endif
            </td>
        </tr>
    </table>

    {{-- ═══ BARRA DE METADATOS ═══ --}}
    <table class="meta-table">
        <thead>
            <tr>
                <th style="width: 22%;">Fecha de Elaboración</th>
                <th style="width: 22%;">Fecha de Revisión</th>
                <th style="width: 22%;">Fecha de Aprobación</th>
                <th style="width: 17%;">Nivel de Revisión</th>
                <th style="width: 17%;">Código</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>19-nov-25</td>
                <td>19-nov-25</td>
                <td>20-nov-25</td>
                <td>0</td>
                <td style="color: #033966; font-size: 8.5px;">{{ $diagramaInfo['codigo_formato'] ?? \App\Models\RDimensional::resolverCodigoFormato($reporte->clase) }}</td>
            </tr>
        </tbody>
    </table>

    {{-- ═══ INFORMACIÓN GENERAL ═══ --}}
    <div class="section-header">INFORMACIÓN GENERAL</div>
    <table class="info-table">
        <tr>
            <td style="width: 25%;">
                <span class="lbl">FECHA:</span>
                <span class="val">{{ $reporte->fecha_elaboracion ? $reporte->fecha_elaboracion->format('d-M-y') : now()->format('d-M-y') }}</span>
            </td>
            <td style="width: 38%;">
                <span class="lbl">CLIENTE:</span>
                <span class="val">{{ $reporte->cliente ?: ($otData->cliente ?: '—') }}</span>
            </td>
            <td style="width: 37%;">
                <span class="lbl">INSPECCIONÓ:</span>
                <span class="val" style="color: #033966;">{{ $inspectorNombrePdf ?? $reporte->inspector_nombre_completo }}</span>
            </td>
        </tr>
        <tr>
            <td style="width: 25%;">
                <span class="lbl">OT:</span>
                <span class="val" style="font-size: 9px; color: #033966; font-weight: bold;">{{ $reporte->ot_id }}</span>
            </td>
            <td style="width: 38%;">
                <span class="lbl">CLASE:</span>
                <span class="val" style="font-weight: bold; color: #033966;">{{ $reporte->clase ?: '—' }}</span>
            </td>
            <td style="width: 37%;">
                <span class="lbl">MOLDURA:</span>
                <span class="val">{{ $reporte->nombre_moldura ?: ($otData->nombre_moldura ?: '—') }}</span>
            </td>
        </tr>
    </table>

    {{-- ═══ INFORMACIÓN DE ENTREGA ═══ --}}
    <div class="section-header">INFORMACIÓN DE ENTREGA</div>
    <table class="info-table">
        <tr>
            <td style="width: 25%;">
                <span class="lbl">PEDIDO:</span>
                <span class="val" style="font-weight: bold; color: #033966;">{{ $pedido ?: ($totalPiezas ?: '0') }} pzas</span>
            </td>
            <td style="width: 38%;">
                <span class="lbl">CONSIGNACIÓN:</span>
                <span class="val" style="font-weight: bold; {{ $consignacion > 0 ? 'color: #ea580c;' : '' }}">
                    {{ $consignacion > 0 ? $consignacion . ' pzas' : '0 pzas' }}
                </span>
                @if($totalPiezas > 0)
                    <span style="font-size: 7.5px; color: #475569; margin-left: 6px;">(Total Lote: <strong>{{ $totalPiezas }}</strong> pzas)</span>
                @endif
            </td>
            <td style="width: 37%;">
                <span class="lbl">INSPECCIONADA:</span>
                <span class="val" style="font-weight: bold; color: #033966;">{{ $piezasCompletas }} pzas completas</span>
                @if($totalPiezas > 0)
                    <span style="color: #0A8504; font-weight: bold; font-size: 8px;">({{ $porcentajeActual }}%)</span>
                @endif
            </td>
        </tr>
    </table>

    {{-- ═══ CUERPO: REPORTE DE INSPECCIÓN FINAL + DIAGRAMA ═══ --}}
    <table class="body-layout-table">
        <tbody>
            <tr>
                {{-- Columna Izquierda: Tabla de Cotas y Mediciones --}}
                @php
                    $paramsActivosPdf = isset($parametrosActivos) && is_array($parametrosActivos) && count($parametrosActivos) > 0
                        ? $parametrosActivos
                        : $reporte->parametros_activos;
                    $paramCountPdf = count($paramsActivosPdf);
                    $pdfFontSize = $paramCountPdf > 16 ? '5.5px' : ($paramCountPdf > 12 ? '6px' : '7px');
                    $pdfHeaderFontSize = $paramCountPdf > 16 ? '5px' : ($paramCountPdf > 12 ? '5.5px' : '6.5px');
                    $nom = is_array($reporte->valores_nominales) ? $reporte->valores_nominales : [];
                    $tol = is_array($reporte->tolerancias) ? $reporte->tolerancias : [];
                @endphp
                <td class="table-side">
                    <div class="banner-mediciones">REPORTE DE INSPECCIÓN FINAL DE MOLDURA</div>
                    <table class="medidas-table" style="font-size: {{ $pdfFontSize }};">
                        <thead>
                            <tr>
                                <th style="width: 22px; font-size: {{ $pdfHeaderFontSize }};">NUM</th>
                                @foreach($paramsActivosPdf as $param)
                                    <th colspan="2" style="font-size: {{ $pdfHeaderFontSize }};">{{ $param['label'] }}</th>
                                @endforeach
                                <th style="width: 85px; font-size: {{ $pdfHeaderFontSize }};">OBSERVACIONES</th>
                            </tr>
                        </thead>
                        <tbody>
                            {{-- Fila Nominal --}}
                            <tr class="row-nom">
                                <td class="td-num-val">Nom</td>
                                @foreach($paramsActivosPdf as $param)
                                    @php $pkey = $param['key']; @endphp
                                    <td colspan="2">{{ isset($nom[$pkey]) && trim((string)$nom[$pkey]) !== '' ? $nom[$pkey] : '—' }}</td>
                                @endforeach
                                <td>{{ isset($nom['observaciones']) && trim((string)$nom['observaciones']) !== '' ? $nom['observaciones'] : '' }}</td>
                            </tr>

                            {{-- Fila Tolerancia (± subdividida en sub-columnas + | -) --}}
                            <tr class="row-tol">
                                <td class="td-num-val">±</td>
                                @foreach($paramsActivosPdf as $param)
                                    @php
                                        $pkey = $param['key'];
                                        $tolPar = $reporte->getToleranciaPar($pkey);
                                    @endphp
                                    <td style="font-size: 6px; padding: 1.5px 1px;">{{ $tolPar['mas'] !== '' ? '+' . $tolPar['mas'] : '—' }}</td>
                                    <td style="font-size: 6px; padding: 1.5px 1px;">{{ $tolPar['menos'] !== '' ? '-' . $tolPar['menos'] : '—' }}</td>
                                @endforeach
                                <td></td>
                            </tr>

                            {{-- Filas de Piezas Medidas (Únicamente las registradas y solo parámetros seleccionados) --}}
                            @forelse($medidas as $m)
                                <tr class="row-data">
                                    <td class="td-num-val">{{ $m->numero_pieza }}</td>
                                    @foreach($paramsActivosPdf as $param)
                                        @php
                                            $pkey = $param['key'];
                                            $pval = $m->{$pkey} ?? (is_array($m->datos_extra ?? null) ? ($m->datos_extra[$pkey] ?? null) : null);
                                        @endphp
                                        <td colspan="2">{{ $pval !== null && trim((string)$pval) !== '' ? $pval : '—' }}</td>
                                    @endforeach
                                    <td class="td-obs-val">{{ $m->observaciones !== null && trim((string)$m->observaciones) !== '' ? $m->observaciones : '' }}</td>
                                </tr>
                            @empty
                                <tr class="row-data">
                                    <td colspan="{{ ($paramCountPdf * 2) + 2 }}" style="text-align: center; color: #64748b; padding: 6px;">Sin piezas registradas</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </td>

                {{-- Columna Derecha: Figura / Diagrama Técnico --}}
                @php
                    $pdfDiagInfo = isset($diagramaInfo) && is_array($diagramaInfo) ? $diagramaInfo : $reporte->diagrama_info;
                    $pdfHasDiag = !empty($pdfDiagInfo['has_diagram']) && !empty($diagramaBase64);
                    $pdfLegendRows = array_chunk($pdfDiagInfo['legend'] ?? [], 2);
                @endphp
                <td class="diagram-side">
                    <div class="diagram-title">Figura 1 {{ $pdfDiagInfo['title'] ?? ($esMolde ? 'MOLDE' : 'BOMBILLO') }}</div>
                    @if($pdfHasDiag)
                        <img src="{{ $diagramaBase64 }}" alt="Diagrama Técnico {{ $pdfDiagInfo['title'] ?? '' }}" class="diagram-img" style="object-fit: contain;">
                        @if(!empty($pdfLegendRows))
                            <table class="legend-table">
                                @foreach($pdfLegendRows as $pair)
                                    <tr>
                                        <td class="legend-key">{{ $pair[0]['key'] }}:</td>
                                        <td>{{ $pair[0]['desc'] }}</td>
                                        @if(isset($pair[1]))
                                            <td class="legend-key">{{ $pair[1]['key'] }}:</td>
                                            <td>{{ $pair[1]['desc'] }}</td>
                                        @else
                                            <td class="legend-key"></td>
                                            <td></td>
                                        @endif
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                    @else
                        <div style="border: 1px dashed #94a3b8; background-color: #f8fafc; padding: 65px 14px; margin: 18px 4px; color: #475569; font-size: 9px; font-weight: bold;">
                            Sin diagrama registrado para esta clase
                        </div>
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    {{-- ═══ OBSERVACIONES Y FIRMA ═══ --}}
    <table style="width: 100%; border-collapse: collapse; margin-top: 4px; border: 1px solid #000000;">
        <tr>
            <td style="width: 64%; padding: 6px 8px; vertical-align: top; border-right: 1px solid #000000; background-color: #fbfcfe;">
                <div class="obs-label" style="font-size: 7.5px; font-weight: bold; color: #033966; text-transform: uppercase; margin-bottom: 3px;">OBSERVACIONES / NOTAS:</div>
                <div class="obs-text" style="font-size: 8px; color: #334155; min-height: 46px; line-height: 1.3;">
                    {{ $reporte->observaciones !== null && $reporte->observaciones !== '' ? $reporte->observaciones : 'Sin observaciones registradas.' }}
                </div>
            </td>
            <td style="width: 36%; padding: 6px 10px; text-align: center; vertical-align: top; background-color: #ffffff;">
                <div style="font-size: 7.5px; font-weight: bold; color: #033966; text-transform: uppercase;">INSPECCIONADO POR:</div>
                <div style="font-size: 8.5px; font-weight: bold; color: #000000; margin-top: 2px;">{{ $inspectorNombrePdf ?? $reporte->inspector_nombre_completo }}</div>
                <div style="height: 38px;"></div>
                <div style="border-bottom: 1.2px solid #475569; width: 85%; margin: 0 auto 3px auto;"></div>
                <div style="font-size: 7px; color: #475569; font-weight: bold; text-transform: uppercase;">Firma del Inspector de Calidad</div>
            </td>
        </tr>
    </table>

</div>

</body>
</html>
