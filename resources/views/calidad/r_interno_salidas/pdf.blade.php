<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Interno de Salidas OT {{ $reporte->ot_id }} — {{ $reporte->clase }}</title>
    <style>
        @page {
            margin: 6mm 8mm 6mm 8mm;
            size: letter portrait;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', Helvetica, Arial, sans-serif;
            font-size: 8.5px;
            color: #0f172a;
            margin: 0;
            padding: 0;
            background: #ffffff;
            line-height: 1.2;
        }

        .main-frame {
            width: 100%;
            border: 1.5px solid #033966;
            background: #ffffff;
            margin: 0;
            padding: 0;
        }

        /* ── Encabezado Principal ── */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 1.5px solid #033966;
        }

        .header-table td {
            border: none;
            padding: 4px 6px;
            vertical-align: middle;
        }

        .logo-cell {
            width: 22%;
            text-align: left;
            padding: 4px 8px !important;
        }

        .logo-img {
            max-height: 38px;
            max-width: 140px;
        }

        .title-cell {
            width: 54%;
            text-align: center;
        }

        .title-cell h1 {
            margin: 0;
            font-size: 11.5px;
            font-weight: bold;
            color: #033966;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            line-height: 1.2;
        }

        .title-cell .folio {
            margin-top: 3px;
            font-size: 9.5px;
            font-weight: bold;
        }

        .title-cell .folio-lbl {
            color: #64748b;
        }

        .title-cell .folio-val {
            color: #b91c1c;
        }

        .code-cell {
            width: 24%;
            text-align: right;
            padding: 4px 8px !important;
        }

        .codigo-table {
            border-collapse: collapse;
            width: 100%;
            font-size: 7.5px;
            border: 1px solid #94a3b8;
        }

        .codigo-table td {
            border: 1px solid #94a3b8;
            padding: 2.5px 4px;
        }

        .codigo-table td.label {
            background-color: #f1f5f9;
            font-weight: bold;
            color: #475569;
            text-align: left;
            width: 52%;
        }

        .codigo-table td.val {
            font-weight: bold;
            color: #033966;
            text-align: center;
        }

        /* ── Banners de Sección ── */
        .section-banner {
            background-color: #033966;
            color: #ffffff;
            font-size: 8px;
            font-weight: bold;
            text-align: center;
            padding: 3px 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-top: 1px solid #033966;
            border-bottom: 1px solid #033966;
        }

        /* ── Tablas de Información ── */
        .info-table {
            width: 100%;
            border-collapse: collapse;
        }

        .info-table td {
            border: 1px solid #cbd5e1;
            padding: 4px 6px;
            font-size: 8px;
            vertical-align: middle;
        }

        .info-table .lbl {
            font-weight: bold;
            color: #475569;
            background-color: #f8fafc;
            width: 14%;
            text-align: left;
            font-size: 7.5px;
            text-transform: uppercase;
        }

        .info-table .val {
            font-weight: bold;
            color: #033966;
            background-color: #ffffff;
            width: 36%;
        }

        .info-table .val-highlight {
            color: #0284c7;
        }

        .info-table .val-amber {
            color: #b45309;
        }

        /* Barra de Resumen de Total */
        .total-summary-row {
            background-color: #f0f6fc;
            padding: 4px 8px;
            font-size: 8px;
            border-bottom: 1.5px solid #033966;
            border-top: 1px solid #cbd5e1;
        }

        .total-summary-row table {
            width: 100%;
            border-collapse: collapse;
        }

        .total-summary-row td {
            border: none;
            padding: 0;
        }

        /* ── Tabla Principal de Piezas ── */
        .pieces-table {
            width: 100%;
            border-collapse: collapse;
        }

        .pieces-table th {
            background-color: #033966;
            color: #ffffff;
            font-weight: bold;
            font-size: 7.5px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            padding: 4px 2px;
            border: 1px solid #002244;
            text-align: center;
        }

        .pieces-table th.col-divider {
            border-right: 2px solid #00172e !important;
        }

        .pieces-table td {
            border: 1px solid #cbd5e1;
            padding: 3px 2px;
            font-size: 7.8px;
            text-align: center;
            vertical-align: middle;
            background-color: #ffffff;
        }

        .pieces-table td.col-divider {
            border-right: 2px solid #94a3b8 !important;
        }

        .pieces-table tr.even td {
            background-color: #f8fafc;
        }

        .pieces-table td.td-desc {
            text-align: left;
            padding-left: 4px;
            padding-right: 4px;
            font-size: 7.5px;
            color: #1e293b;
        }

        .num-badge {
            font-weight: bold;
            display: inline-block;
            padding: 1px 3px;
            border-radius: 3px;
        }

        .status-ok {
            color: #15803d;
            font-weight: bold;
            font-size: 9.5px;
        }

        .status-nok {
            color: #dc2626;
            font-weight: bold;
            font-size: 9.5px;
        }

        .status-ajuste-icon,
        .status-nok-icon {
            width: 11.5px;
            height: 11.5px;
            vertical-align: middle;
        }

        .status-ajuste-icon--sm,
        .status-nok-icon--sm {
            width: 8.5px;
            height: 8.5px;
            vertical-align: -1.5px;
        }

        .status-legend-row {
            background-color: #f8fafc;
            border-bottom: 1px solid #cbd5e1;
            padding: 3px 8px;
            font-size: 7.4px;
            color: #334155;
            text-align: center;
        }

        /* ── Sub-banners por Categoría de Estado ── */
        .group-banner {
            font-size: 8px;
            font-weight: bold;
            text-align: left;
            padding: 3.5px 8px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border-top: 1.5px solid #033966;
            border-bottom: 1px solid #cbd5e1;
        }

        .group-banner--ok {
            background-color: #dcfce7;
            color: #166534;
            border-left: 4px solid #15803d;
        }

        .group-banner--ajuste {
            background-color: #fef9c3;
            color: #854d0e;
            border-left: 4px solid #eab308;
        }

        .group-banner--nok {
            background-color: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #dc2626;
        }

        .pending-strip {
            background-color: #f8fafc;
            border-top: 1px solid #cbd5e1;
            padding: 4px 8px;
            font-size: 7.4px;
            color: #475569;
            line-height: 1.35;
        }

        .status-none {
            color: #94a3b8;
            font-weight: bold;
            font-size: 8px;
        }

        .td-blank {
            background-color: #f1f5f9 !important;
            border: 1px solid #e2e8f0;
        }

        /* ── Observaciones ── */
        .obs-container {
            width: 100%;
            border-top: 1.5px solid #033966;
        }

        .obs-content {
            padding: 6px 8px;
            min-height: 48px;
            font-size: 8px;
            color: #334155;
            line-height: 1.35;
            background-color: #ffffff;
        }

        /* ── Firmas y Validación ── */
        .signatures-table {
            width: 100%;
            border-collapse: collapse;
            border-top: 1.5px solid #033966;
            margin-top: 0;
            background-color: #fafbfc;
        }

        .signatures-table td {
            border: none;
            padding: 12px 16px 8px;
            vertical-align: top;
            text-align: center;
        }

        .sig-line {
            width: 80%;
            margin: 0 auto 3px auto;
            border-top: 1px solid #0f172a;
        }

        .sig-title {
            font-weight: bold;
            font-size: 8px;
            color: #033966;
            text-transform: uppercase;
        }

        .sig-name {
            font-size: 7.5px;
            color: #475569;
            margin-top: 2px;
        }
    </style>
</head>
<body>

<div class="main-frame">

    <!-- ═══ ENCABEZADO INSTITUCIONAL OFICIAL ═══ -->
    <table class="header-table">
        <tr>
            <td class="logo-cell">
                <img src="{{ public_path('images/logos/lg_saavedra.png') }}" class="logo-img" alt="Grupo Industrial Saavedra">
            </td>
            <td class="title-cell">
                <h1>Registro de Números de Trazabilidad por Moldura</h1>
                <div class="folio">
                    <span class="folio-lbl">Folio:</span>
                    <span class="folio-val">F_CCL_RIS_{{ str_pad($reporte->id, 4, '0', STR_PAD_LEFT) }}-V{{ $siguienteVersion }}</span>
                </div>
            </td>
            <td class="code-cell">
                <table class="codigo-table">
                    <tr>
                        <td class="label">Código:</td>
                        <td class="val">F PRO CPT</td>
                    </tr>
                    <tr>
                        <td class="label">Versión:</td>
                        <td class="val">6</td>
                    </tr>
                    <tr>
                        <td class="label">Fecha Rev:</td>
                        <td class="val">22/04/2026</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- ═══ INFORMACIÓN GENERAL Y DE PEDIDO ═══ -->
    <div class="section-banner">INFORMACIÓN GENERAL Y DE TRAZABILIDAD</div>
    <table class="info-table">
        <tr>
            <td class="lbl">FECHA:</td>
            <td class="val">{{ $reporte->fecha_inicio ? \Carbon\Carbon::parse($reporte->fecha_inicio)->format('d/m/Y') : now()->format('d/m/Y') }}</td>
            <td class="lbl">OT:</td>
            <td class="val val-highlight">{{ $reporte->ot_id }}</td>
        </tr>
        <tr>
            <td class="lbl">MOLDURA:</td>
            <td class="val">{{ $reporte->nombre_moldura }}</td>
            <td class="lbl">CLASE:</td>
            <td class="val">{{ $reporte->clase }}</td>
        </tr>
        <tr>
            <td class="lbl">PEDIDO:</td>
            <td class="val val-highlight">{{ $reporte->cantidad_pedido }} pzas</td>
            <td class="lbl">CONSIGNACIÓN:</td>
            <td class="val val-amber">
                @if($reporte->cantidad_consignacion > 0)
                    {{ $reporte->cantidad_consignacion }} pzas
                @else
                    0 pzas
                @endif
            </td>
        </tr>
        <tr>
            <td class="lbl">CLIENTE:</td>
            <td class="val">{{ $reporte->cliente ?? '—' }}</td>
            <td class="lbl">ENVIADO POR:</td>
            <td class="val">{{ $inspectorNombreCompleto ?? trim(implode(' ', array_filter([$inspector->nombre ?? '', $inspector->a_paterno ?? '', $inspector->a_materno ?? '']))) ?: 'N/A' }}</td>
        </tr>
    </table>

    @php
        $warningSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24">'
            . '<path d="M12 2.4L1.8 20.6H22.2L12 2.4Z" fill="#eab308" stroke="#ca8a04" stroke-width="1.2" stroke-linejoin="round"/>'
            . '<line x1="12" y1="8.6" x2="12" y2="14.4" stroke="#ffffff" stroke-width="2.8" stroke-linecap="round"/>'
            . '<circle cx="12" cy="17.8" r="1.5" fill="#ffffff"/>'
            . '</svg>';
        $warningIconDataUri = 'data:image/svg+xml;base64,' . base64_encode($warningSvg);

        $rejectedSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none">'
            . '<line x1="5" y1="5" x2="19" y2="19" stroke="#dc2626" stroke-width="3.6" stroke-linecap="round"/>'
            . '<line x1="19" y1="5" x2="5" y2="19" stroke="#dc2626" stroke-width="3.6" stroke-linecap="round"/>'
            . '</svg>';
        $rejectedIconDataUri = 'data:image/svg+xml;base64,' . base64_encode($rejectedSvg);

        $piezasLiberadas = [];
        $piezasConAjuste = [];
        $piezasRechazadas = [];
        $pendientesNums = [];

        for ($num = 1; $num <= $totalPiezas; $num++) {
            $celda = $celdas[$num] ?? null;
            $valorRaw = $celda?->valor_simple;
            $valorSimple = ($valorRaw === null) ? '' : trim((string) $valorRaw);

            $item = [
                'num'   => $num,
                'valor' => $valorSimple,
                'val90' => $celda?->valor_90 ?? '',
                'valLp' => $celda?->valor_lp ?? '',
                'desc'  => $celda?->descripcion ?? '',
            ];

            if ($valorSimple === '1') {
                $piezasLiberadas[] = $item;
            } elseif ($valorSimple === '2') {
                $piezasConAjuste[] = $item;
            } elseif ($valorSimple === '0') {
                $piezasRechazadas[] = $item;
            } else {
                $pendientesNums[] = $num;
            }
        }

        // Compactar números pendientes consecutivos en rangos legibles (ej. 1-9, 11-18)
        $rangosPendientes = [];
        $totalPendientes = count($pendientesNums);
        if ($totalPendientes > 0) {
            $inicio = $pendientesNums[0];
            $prev = $pendientesNums[0];
            for ($idx = 1; $idx < $totalPendientes; $idx++) {
                $curr = $pendientesNums[$idx];
                if ($curr === $prev + 1) {
                    $prev = $curr;
                } else {
                    $rangosPendientes[] = ($inicio === $prev) ? (string) $inicio : "{$inicio}–{$prev}";
                    $inicio = $curr;
                    $prev = $curr;
                }
            }
            $rangosPendientes[] = ($inicio === $prev) ? (string) $inicio : "{$inicio}–{$prev}";
        }

        $gruposEstado = [
            [
                'key'         => 'liberadas',
                'titulo'      => 'Piezas Liberadas',
                'bannerClass' => 'group-banner--ok',
                'items'       => $piezasLiberadas,
                'estadoClase' => 'status-ok',
                'simbolo'     => '✔',
                'iconType'    => 'ok',
                'alwaysShow'  => false,
            ],
            [
                'key'         => 'ajuste',
                'titulo'      => 'Piezas Enviadas con Ajuste',
                'bannerClass' => 'group-banner--ajuste',
                'items'       => $piezasConAjuste,
                'estadoClase' => 'status-ajuste',
                'simbolo'     => '⚠',
                'iconType'    => 'ajuste',
                'alwaysShow'  => false,
            ],
            [
                'key'         => 'rechazadas',
                'titulo'      => 'Piezas Rechazadas',
                'bannerClass' => 'group-banner--nok',
                'items'       => $piezasRechazadas,
                'estadoClase' => 'status-nok',
                'simbolo'     => 'X',
                'iconType'    => 'nok',
                'alwaysShow'  => true,
            ],
        ];

        $maxItemsPerRow = ($reporte->formato === 'bombillos') ? 2 : 4;
        $totalEvaluadas = count($piezasLiberadas) + count($piezasConAjuste) + count($piezasRechazadas);
        $totalRechazadas = count($piezasRechazadas);
    @endphp

    <!-- Resumen de Piezas -->
    <div class="total-summary-row">
        <table>
            <tr>
                <td align="left">
                    <strong style="color: #033966; text-transform: uppercase;">Total de Piezas en Reporte:</strong>
                    <strong style="color: #0284c7; font-size: 9px;">{{ $reporte->total_piezas }}</strong> piezas
                    <span style="color: #94a3b8; margin: 0 6px;">|</span>
                    <strong style="color: #033966; text-transform: uppercase;">Piezas Enviadas:</strong>
                    <strong style="color: #15803d; font-size: 9px;">{{ $piezasEnviadas ?? 0 }}</strong> {{ ($piezasEnviadas ?? 0) === 1 ? 'pieza' : 'piezas' }}
                    <span style="color: #94a3b8; margin: 0 6px;">|</span>
                    <strong style="color: #033966; text-transform: uppercase;">Rechazadas:</strong>
                    <strong style="color: #dc2626; font-size: 9px;">{{ $totalRechazadas }}</strong> {{ $totalRechazadas === 1 ? 'pieza' : 'piezas' }}
                </td>
                <td align="right" style="color: #475569;">
                    @if($reporte->cantidad_consignacion > 0)
                        <span>(Consignación: <strong>{{ $reporte->cantidad_consignacion }}</strong> | Pedido original: <strong>{{ $reporte->cantidad_pedido }}</strong>)</span>
                    @else
                        <span>(Pedido original: <strong>{{ $reporte->cantidad_pedido }}</strong>)</span>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <!-- ═══ CUERPO: REGISTRO DE PIEZAS AGRUPADO POR ESTADO ═══ -->
    <div class="section-banner">
        REGISTRO DE PIEZAS &mdash; FORMATO {{ strtoupper($reporte->formato === 'bombillos' ? 'BOMBILLOS (90° / LP)' : 'MOLDES') }}
    </div>
    <div class="status-legend-row">
        <strong style="color: #033966;">RESUMEN:</strong>
        <span style="margin-left: 6px;"><span class="status-ok" style="font-size: 8.5px;">✔</span> Liberadas: <strong>{{ count($piezasLiberadas) }}</strong></span>
        <span style="color: #94a3b8; margin: 0 6px;">|</span>
        <span><img src="{{ $warningIconDataUri }}" class="status-ajuste-icon--sm" alt="Ajuste"> Enviadas con ajuste: <strong>{{ count($piezasConAjuste) }}</strong></span>
        <span style="color: #94a3b8; margin: 0 6px;">|</span>
        <span><img src="{{ $rejectedIconDataUri }}" class="status-nok-icon--sm" alt="Rechazada"> Rechazadas: <strong>{{ $totalRechazadas }}</strong></span>
        <span style="color: #94a3b8; margin: 0 6px;">|</span>
        <span><span class="status-none">—</span> Pendientes: <strong>{{ $totalPendientes }}</strong></span>
    </div>

    @if($totalEvaluadas === 0)
        <div style="padding: 12px; text-align: center; color: #64748b; font-size: 8px;">
            No hay piezas evaluadas registradas en este reporte.
        </div>
    @else
        @foreach($gruposEstado as $grupo)
            @php
                $countGrupo = count($grupo['items']);
                if ($countGrupo === 0 && empty($grupo['alwaysShow'])) {
                    continue;
                }
                $itemsPerRow = min($maxItemsPerRow, max(1, $countGrupo));
                $filas = $countGrupo > 0 ? (int) ceil($countGrupo / $itemsPerRow) : 0;

                if ($reporte->formato === 'bombillos') {
                    $wNum = round(8 / $itemsPerRow, 2);
                    $wCheck = round(10 / $itemsPerRow, 2);
                    $w90 = round(14 / $itemsPerRow, 2);
                    $wLp = round(14 / $itemsPerRow, 2);
                    $wDesc = round((100 / $itemsPerRow) - $wNum - $wCheck - $w90 - $wLp, 2);
                } else {
                    $wNum = round(14 / $itemsPerRow, 2);
                    $wCheck = round(14 / $itemsPerRow, 2);
                    $wDesc = round((100 / $itemsPerRow) - $wNum - $wCheck, 2);
                }
            @endphp

            <div class="group-banner {{ $grupo['bannerClass'] }}">
                @if($grupo['iconType'] === 'ajuste')
                    <img src="{{ $warningIconDataUri }}" class="status-ajuste-icon--sm" alt="Ajuste" style="margin-right: 3px;">
                @elseif($grupo['iconType'] === 'nok')
                    <img src="{{ $rejectedIconDataUri }}" class="status-nok-icon--sm" alt="Rechazada" style="margin-right: 3px;">
                @else
                    <span class="{{ $grupo['estadoClase'] }}" style="font-size: 8.5px; margin-right: 3px;">{{ $grupo['simbolo'] }}</span>
                @endif
                {{ $grupo['titulo'] }} ({{ $countGrupo }} {{ $countGrupo === 1 ? 'pieza' : 'piezas' }})
            </div>

            @if($countGrupo === 0)
                <div style="padding: 6px 10px; font-size: 7.5px; color: #64748b; background: #ffffff; border-bottom: 1px solid #cbd5e1;">
                    Sin piezas rechazadas registradas.
                </div>
            @else
                <table class="pieces-table">
                    <thead>
                        <tr>
                            @for($i = 0; $i < $itemsPerRow; $i++)
                                @php $isLastSet = ($i === $itemsPerRow - 1); @endphp
                                @if($reporte->formato === 'bombillos')
                                    <th width="{{ $wNum }}%">N°</th>
                                    <th width="{{ $wCheck }}%">ESTADO</th>
                                    <th width="{{ $w90 }}%">90°</th>
                                    <th width="{{ $wLp }}%">LP</th>
                                    <th width="{{ $wDesc }}%" class="{{ !$isLastSet ? 'col-divider' : '' }}">DESCRIPCIÓN</th>
                                @else
                                    <th width="{{ $wNum }}%">N°</th>
                                    <th width="{{ $wCheck }}%">ESTADO</th>
                                    <th width="{{ $wDesc }}%" class="{{ !$isLastSet ? 'col-divider' : '' }}">DESCRIPCIÓN</th>
                                @endif
                            @endfor
                        </tr>
                    </thead>
                    <tbody>
                        @for($fila = 0; $fila < $filas; $fila++)
                            <tr class="{{ $fila % 2 === 1 ? 'even' : '' }}">
                                @for($col = 0; $col < $itemsPerRow; $col++)
                                    @php
                                        $isLastSet = ($col === $itemsPerRow - 1);
                                        $dividerClass = !$isLastSet ? 'col-divider' : '';
                                        $index = ($fila * $itemsPerRow) + $col;

                                        if ($index >= $countGrupo) {
                                            if ($reporte->formato === 'bombillos') {
                                                echo "<td class='td-blank'></td><td class='td-blank'></td><td class='td-blank'></td><td class='td-blank'></td><td class='td-blank {$dividerClass}'></td>";
                                            } else {
                                                echo "<td class='td-blank'></td><td class='td-blank'></td><td class='td-blank {$dividerClass}'></td>";
                                            }
                                            continue;
                                        }

                                        $piezaItem = $grupo['items'][$index];
                                    @endphp

                                    <td><span class="num-badge">{{ $piezaItem['num'] }}</span></td>
                                    <td>
                                        @if($grupo['iconType'] === 'ajuste')
                                            <img src="{{ $warningIconDataUri }}" class="status-ajuste-icon" alt="Ajuste">
                                        @elseif($grupo['iconType'] === 'nok')
                                            <img src="{{ $rejectedIconDataUri }}" class="status-nok-icon" alt="Rechazada">
                                        @else
                                            <span class="{{ $grupo['estadoClase'] }}">{{ $grupo['simbolo'] }}</span>
                                        @endif
                                    </td>

                                    @if($reporte->formato === 'bombillos')
                                        <td>{{ $piezaItem['val90'] !== '' ? $piezaItem['val90'] : '—' }}</td>
                                        <td>{{ $piezaItem['valLp'] !== '' ? $piezaItem['valLp'] : '—' }}</td>
                                        <td class="td-desc {{ $dividerClass }}">{{ $piezaItem['desc'] }}</td>
                                    @else
                                        <td class="td-desc {{ $dividerClass }}">{{ $piezaItem['desc'] }}</td>
                                    @endif
                                @endfor
                            </tr>
                        @endfor
                    </tbody>
                </table>
            @endif
        @endforeach
    @endif

    @if($totalPendientes > 0)
        <div class="pending-strip">
            <strong style="color: #033966; text-transform: uppercase;">Piezas pendientes por evaluar ({{ $totalPendientes }}):</strong>
            {{ implode(', ', $rangosPendientes) }}
        </div>
    @endif

    <!-- ═══ OBSERVACIONES GENERALES ═══ -->
    <div class="obs-container">
        <div class="section-banner" style="text-align: left; padding-left: 8px;">OBSERVACIONES GENERALES</div>
        <div class="obs-content">
            {{ $reporte->observaciones ?: 'Sin observaciones generales registradas para este reporte.' }}
        </div>
    </div>

    <!-- ═══ FIRMAS DE VALIDACIÓN ═══ -->
    <table class="signatures-table">
        <tr>
            <td width="50%">
                <div class="sig-line"></div>
                <div class="sig-title">Enviado Por / Inspector de Calidad</div>
                <div class="sig-name">{{ $inspectorNombreCompleto ?? trim(implode(' ', array_filter([$inspector->nombre ?? '', $inspector->a_paterno ?? '', $inspector->a_materno ?? '']))) ?: 'N/A' }}</div>
            </td>
            <td width="50%">
                <div class="sig-line"></div>
                <div class="sig-title">Aseguramiento de Calidad</div>
                <div class="sig-name">Grupo Industrial Saavedra</div>
            </td>
        </tr>
    </table>

</div>

<!-- Paginación Automática -->
<script type="text/php">
    if (isset($pdf)) {
        $pdf->page_text(260, 765, "Página {PAGE_NUM} de {PAGE_COUNT} — GIS Calidad Formato 4CAL-01", null, 7, array(100, 116, 139));
    }
</script>

</body>
</html>
