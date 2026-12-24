<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        @page {
            margin: 5mm;
        }
        body {
            font-family: 'Calibri', Helvetica, Arial, sans-serif;
            margin: 0;
            padding: 0;
            font-size: 9px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        tr, th, td {
            page-break-inside: avoid;
        }
        th, td {
            border: 1px solid #000;
            padding: 1px;
            text-align: center;
            vertical-align: middle;
            word-wrap: normal;
            word-break: normal;
            overflow-wrap: normal;
        }
        th {
            background-color: #033966;
            color: #ffffff;
            font-size: 7px;
            font-family: '3ds', Arial, sans-serif;
            letter-spacing: -0.1px;
        }
        td {
            font-size: 8px;
            font-family: 'Calibri', Arial, sans-serif;
        }
        .header-table {
            margin-bottom: 10px;
            border: none;
        }
        .header-table td {
            border: none;
            padding: 0;
        }
        tr {
            page-break-inside: avoid;
        }
        .subcell-row {
            padding: 2px;
            border-bottom: 1px solid #999;
        }
        .subcell-row:last-child {
            border-bottom: none;
        }
    </style>
</head>
<body>
    @php
    if (!function_exists('safeDateParseDisplay')) {
        function safeDateParseDisplay($value) {
            if (empty($value)) return '';
            try {
                return \Carbon\Carbon::parse($value)->format('d/m/Y');
            } catch (\Exception $e) {
                return $value;
            }
        }
    }

    if (!function_exists('getPastelColorForWeek')) {
        function getPastelColorForWeek($weekString) {
            $premiumPastels = [
                '#d4f0f0', '#ffdfd3', '#e2f0cb', '#f3e5f5', '#ffebd2',
                '#d6e4ff', '#ffe5e5', '#e8f4d9', '#f0e6ff', '#fff2cc',
                '#d9f0f9', '#fbe4e4', '#e0f7fa', '#f5f5dc', '#e6e6fa',
                '#ffefd5', '#e0e8f5', '#f0fff0', '#fff0f5', '#fdf5e6'
            ];

            $weekNum = (int) preg_replace('/[^0-9]/', '', $weekString);
            if ($weekNum === 0) {
                $weekNum = crc32($weekString) % count($premiumPastels);
            }
            
            $index = $weekNum % count($premiumPastels);
            return $premiumPastels[$index];
        }
    }
    @endphp

    <table class="header-table" style="width: 100%; border-collapse: collapse; margin-bottom: 0px;">
        <tr>
            <td style="width: 15%; border: 2px solid #000000; background-color: #ffffff; text-align: center; vertical-align: middle; padding: 4px;">
                @if(extension_loaded('gd'))
                    <img src="{{ public_path('images/logos/lg_saavedra.png') }}" width="90" height="auto">
                @else
                    <div style="font-family: Arial, sans-serif; font-weight: bold; font-size: 10px; color: #033966; line-height: 1.2;">
                        GRUPO INDUSTRIAL<br>SAAVEDRA
                    </div>
                @endif
            </td>
            <td style="width: 45%; border: 2px solid #000000; background-color: #033966; color: #ffffff; text-align: center; vertical-align: middle; padding: 4px;">
                <h1 style="font-family: 'Algerian', serif; font-size: 20px; letter-spacing: 4px; margin: 0;">{{ $pdfTitle ?? 'PRIORIDADES' }}</h1>
            </td>
            <td style="width: 20%; border: 2px solid #000000; background-color: #0A8504; color: #ffffff; text-align: center; vertical-align: middle; padding: 4px;">
                @php
                    $pdfCurrentYear = (int) ($currentYear ?? \Carbon\Carbon::now()->year);
                    $pdfCurrentWeek = (int) ($currentWeek ?? \App\Models\Orden_trabajo::calendarWeekForDate());
                    $pdfStart = \App\Models\Orden_trabajo::formatPriorityWeekDisplay($startWeek ?? null, null, $pdfCurrentYear);
                    $pdfEnd = \App\Models\Orden_trabajo::formatPriorityWeekDisplay($endWeek ?? null, null, $pdfCurrentYear);
                    $fmtPdfPart = static fn (?array $p, string $fallback) => $p
                        ? ($p['showYear'] ? "{$p['week']} ({$p['year']})" : (string) $p['week'])
                        : $fallback;
                    $pdfSelectedSections = is_array($selectedSections ?? null) ? $selectedSections : null;
                @endphp
                <h2 style="font-size: 13px; margin: 0; font-family: Arial, sans-serif;">
                    @if($pdfStart && $pdfEnd && $pdfStart['code'] === $pdfEnd['code'])
                        SEMANA {{ $fmtPdfPart($pdfStart, '') }}
                    @elseif($pdfStart || $pdfEnd)
                        SEMANAS {{ $fmtPdfPart($pdfStart, '1') }}-{{ $fmtPdfPart($pdfEnd, '53') }}
                    @elseif($pdfSelectedSections === ['current_future'])
                        SEM {{ $pdfCurrentWeek }} - FUTURAS
                    @elseif($pdfSelectedSections === ['past'])
                        SEMANAS 1-{{ max(1, $pdfCurrentWeek - 1) }}
                    @elseif($pdfSelectedSections === ['unassigned'])
                        SIN SEMANA
                    @else
                        SEMANA {{ $pdfCurrentWeek }}
                    @endif
                </h2>
                <p style="font-size: 9px; margin: 2px 0 0 0; font-family: Arial, sans-serif;">REPORTE GENERAL</p>
            </td>
            <td style="width: 20%; border: 2px solid #000000; background-color: #404040; color: #ffffff; text-align: center; vertical-align: middle; padding: 4px;">
                <h3 style="font-size: 11px; margin: 0; font-family: Arial, sans-serif;">
                    {{ \Carbon\Carbon::now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY') }}
                </h3>
            </td>
        </tr>
    </table>

    @php
        $isDisabledPdf = ($pdfTitle ?? '') === 'PRIORIDADES DESACTIVADAS';
        $pdfColspan = $isDisabledPdf ? 16 : 15;
    @endphp
    <table>
        <thead>
            @if($isDisabledPdf)
                <tr>
                    <th width="2%">Nº</th>
                    <th width="5%">ORDEN DE<br>TRABAJO</th>
                    <th width="8%">FECHA Y ORDEN<br>DE COMPRA</th>
                    <th width="7%">CLIENTE</th>
                    <th width="14%">NOMBRE DEL PRODUCTO</th>
                    <th width="5.5%">CANTIDADES</th>
                    <th width="8%">PIEZAS</th>
                    <th width="4.5%">FORMA<br>GRABADOS<br>1,2,3,4</th>
                    <th width="6%">PROVEEDOR<br>DE MATERIAL</th>
                    <th width="5.5%">MATERIAL</th>
                    <th width="6%">FECHA<br>FUNDICION</th>
                    <th width="6%">FECHA<br>TECAMAC</th>
                    <th width="4%">Nº DE<br>SEMANA</th>
                    <th width="6%">FECHA<br>MEXICO</th>
                    <th width="6%" style="background-color: #ffeb3b; color: #000;">FECHA<br>PROMETIDA</th>
                    <th width="6.5%">OBSERVACIONES</th>
                </tr>
            @else
                <tr>
                    <th width="2.5%">Nº</th>
                    <th width="5%">ORDEN DE<br>TRABAJO</th>
                    <th width="14%">NOMBRE DEL PRODUCTO</th>
                    <th width="9%">PIEZAS</th>
                    <th width="6%">MATERIAL</th>
                    <th width="5.5%">CANTIDADES</th>
                    <th width="7.5%">PROVEEDOR<br>DE MATERIAL</th>
                    <th width="7%">CLIENTE</th>
                    <th width="8%">FECHA Y ORDEN<br>DE COMPRA</th>
                    <th width="6.5%">FECHA<br>FUNDICION</th>
                    <th width="6%">FECHA<br>TECAMAC</th>
                    <th width="6%">FECHA<br>MEXICO</th>
                    <th width="4%">Nº DE<br>SEMANA</th>
                    <th width="6%" style="background-color: #ffeb3b; color: #000;">FECHA<br>PROMETIDA</th>
                    <th width="7%">OBSERVACIONES</th>
                </tr>
            @endif
        </thead>
        <tbody>
            @php 
                $rowCount = 1; 
                $totalWosCount = 0;
                foreach($groupedWOs as $semana => $wos) {
                    $totalWosCount += count($wos);
                }
            @endphp
            @if($totalWosCount === 0)
                <tr>
                    <td colspan="{{ $pdfColspan }}" style="padding: 30px 15px; background-color: #ffffff; text-align: center;">
                        @if(extension_loaded('gd'))
                            <img src="{{ public_path('images/Color_Icons/Generales/calendario.png') }}" width="45" height="auto" style="margin-bottom: 6px;"><br>
                        @endif
                        <strong style="color: #dc2626; font-size: 11px;">Esta semana o consulta no tiene ninguna Orden de Trabajo asignada actualmente.</strong>
                    </td>
                </tr>
            @else
                @php
                    $activeCurrentYear = (int) ($currentYear ?? \Carbon\Carbon::now()->year);
                    $activeCurrentWeek = (int) ($currentWeek ?? \App\Models\Orden_trabajo::calendarWeekForDate());
                    $activeCurrentKey = (int) ($currentWeekKey ?? (($activeCurrentYear * 100) + $activeCurrentWeek));
                    $showSectionDividers = empty($startWeek) && empty($endWeek) && empty($otId);
                    $renderedSectionKey = null;
                @endphp
                @foreach($groupedWOs as $semana => $wos)
                @php
                    $rowColor = getPastelColorForWeek($semana);
                    $pdfGroupParsed = ($semana === 'Sin Semana')
                        ? null
                        : \App\Models\Orden_trabajo::parsePriorityWeek((string) $semana, null, $activeCurrentYear);
                    $pdfGroupKey = $pdfGroupParsed['key'] ?? null;

                    if ($showSectionDividers) {
                        if ($semana === 'Sin Semana') {
                            $sectionKey = 'unassigned';
                            $sectionTitle = 'SIN SEMANA ASIGNADA';
                            $sectionStyle = 'background-color: #e2e8f0; color: #1e293b;';
                        } elseif ($pdfGroupKey !== null && $pdfGroupKey >= $activeCurrentKey) {
                            $sectionKey = 'current_future';
                            $sectionTitle = 'SEMANAS ACTUALES Y FUTURAS (Sem ' . $activeCurrentWeek . ' ' . $activeCurrentYear . ' - ' . ($activeCurrentYear + 1) . ')';
                            $sectionStyle = 'background-color: #033966; color: #ffffff;';
                        } else {
                            $sectionKey = 'past';
                            $pastMaxWeek = max(1, $activeCurrentWeek - 1);
                            $sectionTitle = 'SEMANAS PASADAS (Sem 1 - ' . $pastMaxWeek . ')';
                            $sectionStyle = 'background-color: #475569; color: #ffffff;';
                        }
                    } else {
                        $sectionKey = null;
                    }
                @endphp
                @if($showSectionDividers && $sectionKey !== $renderedSectionKey)
                    @php $renderedSectionKey = $sectionKey; @endphp
                    <tr>
                        <td colspan="{{ $pdfColspan }}" style="{{ $sectionStyle }} text-align: center; padding: 5px 8px; font-weight: bold; font-size: 11px; letter-spacing: 1px;">
                            {{ $sectionTitle }}
                        </td>
                    </tr>
                @endif
                @foreach($wos as $wo)
                    @php
                        $isInactive = ($wo->clases->where('finalizada', 0)->count() === 0);
                        $rowColor = $isInactive ? '#d6d6d6' : getPastelColorForWeek($semana);
                        $classSuppliers = $wo->clases->map(function($cl) use ($wo) {
                            return !empty($cl->proveedor) ? trim($cl->proveedor) : (!empty($wo->proveedor_material) ? trim($wo->proveedor_material) : '');
                        })->filter();
                        $uniqueSuppliers = $classSuppliers->unique();
                        $classFundDates = $wo->clases->map(function($cl) use ($wo) {
                            return !empty($cl->fecha_entrega_fundicion) ? trim($cl->fecha_entrega_fundicion) : (!empty($wo->fecha_entrega_fundicion) ? trim($wo->fecha_entrega_fundicion) : '');
                        })->filter();
                        $uniqueFundDates = $classFundDates->unique();
                        $classTecDates = $wo->clases->map(function($cl) use ($wo) {
                            return !empty($cl->entrega_tecamac) ? trim($cl->entrega_tecamac) : (!empty($wo->entrega_tecamac) ? trim($wo->entrega_tecamac) : '');
                        })->filter();
                        $uniqueTecDates = $classTecDates->unique();
                        $classMexDates = $wo->clases->map(function($cl) use ($wo) {
                            return !empty($cl->fecha_real) ? trim($cl->fecha_real) : (!empty($wo->fecha_real) ? trim($wo->fecha_real) : '');
                        })->filter();
                        $uniqueMexDates = $classMexDates->unique();
                        $pdfWoWeek = \App\Models\Orden_trabajo::formatPriorityWeekDisplay(
                            $wo->semana_entrega_cliente,
                            $wo->fecha_entrega_cliente,
                            $activeCurrentYear
                        );
                    @endphp
                    <tr style="background-color: {{ $rowColor }};">
                        <td><strong>{{ $rowCount++ }}</strong></td>
                        <td><strong>{{ $wo->id }}</strong></td>
                        @if($isDisabledPdf)
                            <td>
                                @if($wo->fecha_compra)
                                    {{ \Carbon\Carbon::parse($wo->fecha_compra)->format('d/m/Y') }}<br>
                                @endif
                                {{ $wo->orden_compra }}
                            </td>
                            <td>{{ $wo->cliente }}</td>
                            <td><strong>{{ $wo->moldura ? $wo->moldura->nombre : $wo->nombre_producto }}</strong></td>
                            <td style="padding: 0;">
                                @if($wo->clases->count() > 0)
                                    @foreach($wo->clases as $cl)
                                        <div class="subcell-row">{{ $cl->pedido }}</div>
                                    @endforeach
                                @else
                                    <div class="subcell-row">{{ $wo->cantidad }}</div>
                                @endif
                            </td>
                            <td style="padding: 0; text-transform: uppercase;">
                                @if($wo->clases->count() > 0)
                                    @foreach($wo->clases as $cl)
                                        <div class="subcell-row">{{ $cl->nombre }}</div>
                                    @endforeach
                                @else
                                    <div class="subcell-row">-</div>
                                @endif
                            </td>
                            <td>{{ $wo->forma_grabados }}</td>
                            @if($wo->clases->count() > 0 && $uniqueSuppliers->count() > 1)
                                <td style="padding: 0;">
                                    @foreach($wo->clases as $cl)
                                        <div class="subcell-row">{{ !empty($cl->proveedor) ? $cl->proveedor : (!empty($wo->proveedor_material) ? $wo->proveedor_material : '-') }}</div>
                                    @endforeach
                                </td>
                            @else
                                <td>{{ $uniqueSuppliers->first() ?? $wo->proveedor_material ?? '-' }}</td>
                            @endif
                            <td style="padding: 0;">
                                @if($wo->clases->count() > 0)
                                    @foreach($wo->clases as $cl)
                                        <div class="subcell-row">{{ $cl->material ?? '-' }}</div>
                                    @endforeach
                                @else
                                    <div class="subcell-row">{{ $wo->material }}</div>
                                @endif
                            </td>
                            @if($wo->clases->count() > 0 && $uniqueFundDates->count() > 1)
                                <td style="padding: 0;">
                                    @foreach($wo->clases as $cl)
                                        @php $clFundDate = !empty($cl->fecha_entrega_fundicion) ? $cl->fecha_entrega_fundicion : $wo->fecha_entrega_fundicion; @endphp
                                        <div class="subcell-row">{{ safeDateParseDisplay($clFundDate) }}</div>
                                    @endforeach
                                </td>
                            @else
                                @php $singleFundDate = $uniqueFundDates->first() ?? $wo->fecha_entrega_fundicion; @endphp
                                <td>{{ safeDateParseDisplay($singleFundDate) }}</td>
                            @endif
                            @if($wo->clases->count() > 0 && $uniqueTecDates->count() > 1)
                                <td style="padding: 0;">
                                    @foreach($wo->clases as $cl)
                                        @php $clTecDate = !empty($cl->entrega_tecamac) ? $cl->entrega_tecamac : $wo->entrega_tecamac; @endphp
                                        <div class="subcell-row">{{ safeDateParseDisplay($clTecDate) }}</div>
                                    @endforeach
                                </td>
                            @else
                                @php $singleTecDate = $uniqueTecDates->first() ?? $wo->entrega_tecamac; @endphp
                                <td>{{ safeDateParseDisplay($singleTecDate) }}</td>
                            @endif
                            <td>
                                @if($pdfWoWeek)
                                    <strong>{{ $pdfWoWeek['week'] }}</strong>
                                    @if($pdfWoWeek['showYear'])
                                        <div style="font-size: 6.5px; font-weight: bold; color: #033966; line-height: 1.1;">{{ $pdfWoWeek['year'] }}</div>
                                    @endif
                                @endif
                            </td>
                            @if($wo->clases->count() > 0 && $uniqueMexDates->count() > 1)
                                <td style="padding: 0;">
                                    @foreach($wo->clases as $cl)
                                        @php $clMexDate = !empty($cl->fecha_real) ? $cl->fecha_real : $wo->fecha_real; @endphp
                                        <div class="subcell-row">{{ safeDateParseDisplay($clMexDate) }}</div>
                                    @endforeach
                                </td>
                            @else
                                @php $singleMexDate = $uniqueMexDates->first() ?? $wo->fecha_real; @endphp
                                <td>{{ safeDateParseDisplay($singleMexDate) }}</td>
                            @endif
                        @else
                            <td><strong>{{ $wo->moldura ? $wo->moldura->nombre : $wo->nombre_producto }}</strong></td>
                            <td style="padding: 0; text-transform: uppercase;">
                                @if($wo->clases->count() > 0)
                                    @foreach($wo->clases as $cl)
                                        <div class="subcell-row">{{ $cl->nombre }}</div>
                                    @endforeach
                                @else
                                    <div class="subcell-row">-</div>
                                @endif
                            </td>
                            <td style="padding: 0;">
                                @if($wo->clases->count() > 0)
                                    @foreach($wo->clases as $cl)
                                        <div class="subcell-row">{{ $cl->material ?? '-' }}</div>
                                    @endforeach
                                @else
                                    <div class="subcell-row">{{ $wo->material }}</div>
                                @endif
                            </td>
                            <td style="padding: 0;">
                                @if($wo->clases->count() > 0)
                                    @foreach($wo->clases as $cl)
                                        <div class="subcell-row">{{ $cl->pedido }}</div>
                                    @endforeach
                                @else
                                    <div class="subcell-row">{{ $wo->cantidad }}</div>
                                @endif
                            </td>
                            @if($wo->clases->count() > 0 && $uniqueSuppliers->count() > 1)
                                <td style="padding: 0;">
                                    @foreach($wo->clases as $cl)
                                        <div class="subcell-row">{{ !empty($cl->proveedor) ? $cl->proveedor : (!empty($wo->proveedor_material) ? $wo->proveedor_material : '-') }}</div>
                                    @endforeach
                                </td>
                            @else
                                <td>{{ $uniqueSuppliers->first() ?? $wo->proveedor_material ?? '-' }}</td>
                            @endif
                            <td>{{ $wo->cliente }}</td>
                            <td>
                                @if($wo->fecha_compra)
                                    {{ \Carbon\Carbon::parse($wo->fecha_compra)->format('d/m/Y') }}<br>
                                @endif
                                {{ $wo->orden_compra }}
                            </td>
                            @if($wo->clases->count() > 0 && $uniqueFundDates->count() > 1)
                                <td style="padding: 0;">
                                    @foreach($wo->clases as $cl)
                                        @php $clFundDate = !empty($cl->fecha_entrega_fundicion) ? $cl->fecha_entrega_fundicion : $wo->fecha_entrega_fundicion; @endphp
                                        <div class="subcell-row">{{ safeDateParseDisplay($clFundDate) }}</div>
                                    @endforeach
                                </td>
                            @else
                                @php $singleFundDate = $uniqueFundDates->first() ?? $wo->fecha_entrega_fundicion; @endphp
                                <td>{{ safeDateParseDisplay($singleFundDate) }}</td>
                            @endif
                            @if($wo->clases->count() > 0 && $uniqueTecDates->count() > 1)
                                <td style="padding: 0;">
                                    @foreach($wo->clases as $cl)
                                        @php $clTecDate = !empty($cl->entrega_tecamac) ? $cl->entrega_tecamac : $wo->entrega_tecamac; @endphp
                                        <div class="subcell-row">{{ safeDateParseDisplay($clTecDate) }}</div>
                                    @endforeach
                                </td>
                            @else
                                @php $singleTecDate = $uniqueTecDates->first() ?? $wo->entrega_tecamac; @endphp
                                <td>{{ safeDateParseDisplay($singleTecDate) }}</td>
                            @endif
                            @if($wo->clases->count() > 0 && $uniqueMexDates->count() > 1)
                                <td style="padding: 0;">
                                    @foreach($wo->clases as $cl)
                                        @php $clMexDate = !empty($cl->fecha_real) ? $cl->fecha_real : $wo->fecha_real; @endphp
                                        <div class="subcell-row">{{ safeDateParseDisplay($clMexDate) }}</div>
                                    @endforeach
                                </td>
                            @else
                                @php $singleMexDate = $uniqueMexDates->first() ?? $wo->fecha_real; @endphp
                                <td>{{ safeDateParseDisplay($singleMexDate) }}</td>
                            @endif
                            <td>
                                @if($pdfWoWeek)
                                    <strong>{{ $pdfWoWeek['week'] }}</strong>
                                    @if($pdfWoWeek['showYear'])
                                        <div style="font-size: 6.5px; font-weight: bold; color: #033966; line-height: 1.1;">{{ $pdfWoWeek['year'] }}</div>
                                    @endif
                                @endif
                            </td>
                        @endif
                        <td><strong>{{ safeDateParseDisplay($wo->fecha_entrega_cliente) }}</strong></td>
                        <td>{{ $wo->observaciones_prioridad }}</td>
                    </tr>
                @endforeach
            @endforeach
            @endif
        </tbody>
    </table>

    <script type="text/php">
        if (isset($pdf)) {
            $x = $pdf->get_width() - 100;
            $y = $pdf->get_height() - 20;
            $pdf->page_text($x, $y, "Página {PAGE_NUM} de {PAGE_COUNT}", null, 8, array(0,0,0));
        }
    </script>
</body>
</html>
