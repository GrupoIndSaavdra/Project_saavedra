@extends('layouts.appMenu')

@section('head')
    <title>Reporte de piezas</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('images/logos/favicon.ico') }}?v=3">
    @vite(['resources/css/pieces_views/piecesReport/adminPieces.css', 'resources/js/pieces_views/piecesReport/adminPieces.js'])
@endsection
<script>
    window.liberar = "{{ asset('images/Color_Icons/Generales/Liberar.png') }}";
    window.rechazar = "{{ asset('images/Color_Icons/Generales/Rechazar.png') }}";
    window.ojito = "{{ asset('images/Color_Icons/Generales/ojito.png') }}";
    window.loading = "{{ asset('images/Color_Icons/Generales/loading.gif') }}";
    window.iconSinOrdenLight = "{{ asset('images/Light_Icons/Sin_Orden-Light.png') }}";
    window.iconOrdenAscLight = "{{ asset('images/Light_Icons/Orden_Asc-Light.png') }}";
    window.iconOrdenDescLight = "{{ asset('images/Light_Icons/Orden_Desc-Light.png') }}";
    window.iconSinOrdenShadow = "{{ asset('images/Shadow_Icons/Sin_Orden-Shadow.png') }}";
    window.iconOrdenAscShadow = "{{ asset('images/Shadow_Icons/Orden_Asc-Shadow.png') }}";
    window.iconOrdenDescShadow = "{{ asset('images/Shadow_Icons/Orden_Desc-Shadow.png') }}";
    window.iconSoldadorShadow = "{{ asset('images/Shadow_Icons/soldador-Shadow.png') }}";
    window.iconSoldadorView = "{{ asset('images/Color_Icons/Generales/soldador-view.png') }}";
    window.baseUrl = "{{ url('/') }}";
    window.routes = Object.assign(window.routes || {}, {
        searchPieces: @json(route('searchPieces')),
    });
</script>
@section('background-body', 'background-image:url("' . asset('images/fondos/fondoLogin.jpg') . '")')
<!--Body background Image-->
@section('content')

    @if (!isset($pieces) || count($pieces) == 0)
        <style>
            @media (max-width: 991.98px) {
                .container {
                    width: 100%;
                }

                .title_ot {
                    width: 100%;
                    text-align: center;
                    font-size: 1rem;
                }

                .icono-liberar,
                .icono-rechazar {
                    width: 20px;
                    /* Ancho */
                    height: 20px;
                    /* Alto */
                }

            }
        </style>
    @endif

    <form action="{{ route('searchPieces') }}" method="post" class="form-search">
        @csrf
        <input type="hidden" name="profile" value="admin">
        <div class="report-header">
            <!-- INDICADOR / BOTÓN DE ORDEN SUPERIOR IZQUIERDO -->
            <button type="button" class="header-order-badge" id="headerOrderBadge" title="Haz clic para restablecer el orden original">
                <div class="header-order-icon-wrapper">
                    <img src="{{ asset('images/Shadow_Icons/Sin_Orden-Shadow.png') }}" class="header-order-icon" id="headerOrderIcon" alt="Orden">
                </div>
                <span class="header-order-text" id="headerOrderText">Sin orden</span>
            </button>

            <div class="title-row">
                <img src="{{ asset('images/Color_Icons/Vistas/Reporte_Pzas.png') }}" class="header-view-icon"
                    alt="Reporte de piezas" />
                <h1>Reporte de piezas</h1>
                <img src="{{ asset('images/Color_Icons/Vistas/Reporte_Pzas.png') }}" class="header-view-icon"
                    alt="Reporte de piezas" />
            </div>
            <div class="header-actions-right">
                <!-- BOTÓN INFORMACIÓN EXTRA SOLDADURA -->
                <button type="button" class="btn-extra-info-soldadura" id="btnExtraInfoSoldadura" style="display: none;" title="Ver información extra de soldadura">
                    <div class="soldadura-btn-wrapper">
                        <img src="{{ asset('images/Shadow_Icons/soldador-Shadow.png') }}" class="soldadura-icon icon-shadow" alt="Soldadura">
                        <img src="{{ asset('images/Color_Icons/Generales/soldador-view.png') }}" class="soldadura-icon icon-view" alt="Soldadura">
                    </div>
                    <span class="soldadura-btn-text">Información extra</span>
                </button>

                <!-- IMAGEN DE PDF -->
                <button type="submit" name="action" value="pdf" class="btn-PDF" title="Descargar PDF">
                    <div class="pdf-btn-wrapper">
                        <img src="{{ asset('images/Shadow_Icons/PDF_View-Shadow.png') }}" class="pdf-icon icon-shadow"
                            alt="PDF">
                        <img src="{{ asset('images/Color_Icons/Generales/pdf-view.png') }}"
                            class="pdf-icon icon-view generar_pdf" id="pdf" alt="PDF">
                    </div>
                    <span class="pdf-btn-text">Descargar PDF</span>
                </button>
            </div>
        </div>
        <div class="filters"></div>

        @if (count($pieces) > 0)
            <div class="div-table">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Clase</th>
                            <th>Orden de trabajo</th>
                            <th>Juego</th>
                            <th>Nombre del operador</th>
                            <th>Máquina</th>
                            <th>Proceso</th>
                            <th>Errores</th>
                            <th>Observaciones</th>
                            <th class="adminp-w-100">Inicio</th>
                            <th>Término</th>
                            <th>Total Maquinado</th>
                            <th>Fecha de Maquinado</th>
                            <th>Fecha de Liberacion</th>
                            <th>Liberado por</th>
                            <th>Observaciones de Liberacion</th>
                            <th>Ver</th>
                        </tr>
                    </thead>
                </table>
            </div>
            <div class="total-records-found">
                <span class="records-completed-badge">
                    <span class="badge-status-dot"></span>
                    <span>Registros cargados: <strong>{{ number_format(count($pieces)) }}</strong></span>
                </span>
            </div>
        @else
            <div class="letrero">
                <label class="advertence"> No hay piezas trabajadas.</label>
            </div>
        @endif
    </form>
    <div class="colors-legend-container" id="colors-legend-container">
        <button type="button" class="colors-toggle-btn" id="colors-toggle-btn" title="Haz clic para abrir el Código de Colores" aria-label="Código de Colores">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                stroke-linecap="round" stroke-linejoin="round" class="toggle-icon">
                <circle cx="13.5" cy="6.5" r=".5" fill="currentColor" />
                <circle cx="17.5" cy="10.5" r=".5" fill="currentColor" />
                <circle cx="8.5" cy="7.5" r=".5" fill="currentColor" />
                <circle cx="6.5" cy="12.5" r=".5" fill="currentColor" />
                <path
                    d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.563-2.512 5.563-5.563C22 6.5 17.5 2 12 2z" />
            </svg>
            <span class="toggle-text">Código de Colores</span>
            <span class="toggle-click-badge">
                <svg class="click-mouse-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 3l7.07 16.97 2.51-7.39 7.39-2.51L3 3z"/>
                    <path d="M13 13l6 6"/>
                </svg>
                <span class="badge-open-text">Clic aquí</span>
                <span class="badge-close-text">Cerrar</span>
            </span>
        </button>
        <div class="colors-content">
            <table class="table-colors">
                <thead>
                    <tr>
                        <th colspan="2">Tabla de colores</th>
                    </tr>
                    <tr>
                        <th>Color</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $colorsArray = [
                        'Azul' => ['label' => 'Liberado', 'chip' => 'chip-azul'],
                        'Rojo' => ['label' => 'Rechazado', 'chip' => 'chip-rojo'],
                        'Verde' => ['label' => 'Buena sin liberación / rechazo', 'chip' => 'chip-verde'],
                        'Morado' => ['label' => 'Mala sin liberación / rechazo', 'chip' => 'chip-morado'],
                        'Amarillo' => ['label' => 'Incompleto', 'chip' => 'chip-amarillo'],
                    ];
                    ?>
                    @foreach ($colorsArray as $key => $item)
                        <tr class="color-row">
                            <td class="color-chip {{ $item['chip'] }}">{{ $key }}</td>
                            <td class="color-desc">{{ $item['label'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    <script>
        window.pieces = @json($pieces);
        window.infoPiezas = @json($infoPieces);
        window.piecesData = @json($piecesData);
        window.selectedItems = @json($selectedItems);
        window.filtersData = @json($filtersData);
    </script>

    {{-- Modal de selección de fecha interactivo --}}
    @include('components.modal_cm_calendar')
@endsection
