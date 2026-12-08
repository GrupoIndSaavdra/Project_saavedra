@extends('layouts.appMenu')

@section('head')
<title>Catálogo de Materiales (F-ING-TDM)</title>
<link rel="icon" type="image/x-icon" href="{{ icon('favicon') }}?v=3">
@vite(['resources/css/materiales_views/materiales.css', 'resources/js/materiales_views/materiales.js'])
@endsection

@section('background-body', 'background-image:url("' . icon('fondo_login') . '")')

@section('content')
<div class="mat-wrapper">
    <!-- Encabezado principal -->
    <div class="glass-panel mat-header-panel">
        <div class="mat-header-info">
            <div class="mat-title-row">
                <img src="{{ icon('vista_catalogo_materiales') }}" alt="Catálogo de Materiales" class="mat-header-icon">
                <div>
                    <h1>Catálogo de Materiales</h1>
                    <p class="mat-subtitle">
                        Administración de materiales y grados oficiales para Órdenes de Trabajo.
                        <span class="mat-doc-badge">Código: F-ING-TDM</span>
                    </p>
                </div>
            </div>
        </div>
        <div class="mat-header-actions">
            <button type="button" class="btns" id="btn-nuevo-material" {{ !$tableReady ? 'disabled' : '' }}>
                + Nuevo Material
            </button>
        </div>
    </div>

    @include('layouts.partials.messages')

    @if(!$tableReady)
        <div class="glass-panel mat-alert-missing">
            <strong>Tabla pendiente de creación:</strong> La tabla <code>materiales</code> aún no existe en la base de datos. Ejecute el script SQL o <code>php artisan migrate</code> para habilitar la administración.
        </div>
    @endif

    <!-- Barra de filtros GIS -->
    <div class="filters-bar mat-filters-bar">
        <div class="filter-group mat-search-group">
            <label for="mat-search">Buscar</label>
            <input type="text" id="mat-search" class="filter-input" placeholder="Grado, aleación o descripción...">
        </div>

        <div class="filter-group">
            <label for="mat-filter-uso">Uso</label>
            <select id="mat-filter-uso" class="filter-select">
                <option value="">Todos</option>
                @foreach($usoOptions as $usoOpt)
                    <option value="{{ $usoOpt }}">{{ $usoOpt }}</option>
                @endforeach
            </select>
        </div>

        <div class="filter-group">
            <label for="mat-filter-compra">Compra</label>
            <select id="mat-filter-compra" class="filter-select">
                <option value="">Todas</option>
                @foreach($compraOptions as $compraOpt)
                    <option value="{{ $compraOpt }}">{{ $compraOpt }}</option>
                @endforeach
            </select>
        </div>

        <div class="filter-group">
            <label for="mat-filter-estado">Estado</label>
            <select id="mat-filter-estado" class="filter-select">
                <option value="all">Todos</option>
                <option value="active" selected>Activos</option>
                <option value="inactive">Inactivos</option>
            </select>
        </div>

        <button type="button" class="btns blue mat-btn-compact" id="btn-limpiar-filtros">
            Limpiar
        </button>
    </div>

    <!-- Tarjeta de tabla GIS -->
    <div class="glass-panel mat-table-card">
        <div class="table-card-header">
            <h2>Tabla de Materiales</h2>
            <div class="mat-header-badges">
                <span class="table-results-badge" id="mat-active-badge">0 Activos</span>
                <span class="table-results-badge" id="mat-results-badge">0 Resultados</span>
            </div>
        </div>

        <div class="mat-table-scroll">
            <table class="gis-table" id="mat-table">
                <thead>
                    <tr>
                        <th>Material / Grado</th>
                        <th>Descripción</th>
                        <th>Uso</th>
                        <th>Compra</th>
                        <th class="mat-text-center">Composición Química</th>
                        <th class="mat-text-center">Estado</th>
                        <th class="mat-text-center">Registros en O.T.</th>
                        <th class="mat-text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody id="mat-tbody">
                    <tr>
                        <td colspan="8" class="mat-empty-cell">Cargando catálogo de materiales...</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Alta / Edición de Material -->
<div class="modal-overlay mat-modal-overlay" id="mat-modal-overlay" hidden aria-hidden="true">
    <div class="mat-modal-card" role="dialog" aria-modal="true" aria-labelledby="mat-modal-title">
        <div class="mat-modal-header">
            <h2 id="mat-modal-title">Nuevo Material</h2>
            <button type="button" class="mat-modal-close" id="btn-close-modal" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar">
            </button>
        </div>

        <form id="mat-form" novalidate>
            @csrf
            <input type="hidden" id="mat-id" value="">

            <div class="mat-modal-body">
                <div class="mat-usage-warning" id="mat-usage-warning" hidden>
                    <strong>Trazabilidad histórica:</strong> Este material está referenciado en <span id="mat-usage-warning-count">0</span> clase(s) de O.T. Modificar su nombre solo aplicará a nuevas Órdenes de Trabajo; las O.T. anteriores conservarán su registro intacto.
                </div>

                <div class="mat-form-group">
                    <label for="mat-nombre">Material / Grado <span class="mat-required">*</span></label>
                    <input type="text" id="mat-nombre" name="nombre" maxlength="80" required placeholder="Ej. HG - SS10, INOX 304, 4140">
                </div>

                <div class="mat-form-group">
                    <label for="mat-descripcion">Descripción</label>
                    <input type="text" id="mat-descripcion" name="descripcion" maxlength="255" placeholder="Ej. H.G. CLASE 30">
                </div>

                <div class="mat-form-row">
                    <div class="mat-form-group">
                        <label for="mat-uso">Uso</label>
                        <input type="text" id="mat-uso" name="uso" list="mat-uso-datalist" maxlength="100" placeholder="Ej. MOLDURA Y EQUIPO">
                        <datalist id="mat-uso-datalist">
                            @foreach($usoOptions as $usoOpt)
                                <option value="{{ $usoOpt }}"></option>
                            @endforeach
                        </datalist>
                    </div>

                    <div class="mat-form-group">
                        <label for="mat-compra">Compra</label>
                        <select id="mat-compra" name="compra">
                            <option value="">-- Seleccione --</option>
                            @foreach($compraOptions as $compraOpt)
                                <option value="{{ $compraOpt }}">{{ $compraOpt }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Archivo opcional de composición química (PDF o imagen) -->
                <div class="mat-form-group">
                    <label for="mat-composicion">Composición Química <span class="mat-optional-tag">(Opcional · PDF o Imagen)</span></label>

                    <div class="mat-current-file-box" id="mat-current-file-box" hidden>
                        <div class="mat-current-file-info">
                            <img src="{{ icon('pdf') }}" alt="Archivo" id="mat-current-file-icon" class="mat-file-mini-icon">
                            <span id="mat-current-file-name" class="mat-current-file-name"></span>
                        </div>
                        <div class="mat-current-file-actions">
                            <button type="button" class="btns blue mat-mini-btn" id="btn-preview-current-file">Ver</button>
                            <button type="button" class="btns danger mat-mini-btn" id="btn-remove-current-file">Quitar</button>
                        </div>
                    </div>

                    <input type="hidden" id="mat-eliminar-composicion" name="eliminar_composicion" value="0">
                    <input type="file" id="mat-composicion" name="composicion_archivo" class="mat-file-input" accept=".pdf,.jpg,.jpeg,.png,.webp">
                    <small class="mat-file-hint">Formatos permitidos: PDF, JPG, PNG o WEBP (máx. 10 MB). Puedes dejarlo vacío si aún no cuenta con ficha.</small>
                </div>
            </div>

            <div class="mat-modal-footer">
                <button type="button" class="btns blue mat-btn-compact" id="btn-cancel-modal">Cancelar</button>
                <button type="submit" class="btns mat-btn-compact" id="btn-submit-modal">Guardar Material</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Visor de Composición Química (PDF / Imagen en misma pantalla, sin blur) -->
<div class="modal-overlay mat-modal-overlay mat-viewer-overlay" id="mat-viewer-overlay" hidden aria-hidden="true">
    <div class="mat-viewer-card" role="dialog" aria-modal="true" aria-labelledby="mat-viewer-title">
        <div class="mat-modal-header mat-viewer-header">
            <div class="mat-viewer-title-wrap">
                <h2 id="mat-viewer-title">Composición Química</h2>
                <span id="mat-viewer-subtitle" class="mat-viewer-subtitle"></span>
            </div>
            <div class="mat-viewer-header-actions">
                <a href="#" id="btn-viewer-download" class="btns mat-btn-compact mat-viewer-download" download>
                    Descargar
                </a>
                <button type="button" class="mat-modal-close" id="btn-close-viewer" aria-label="Cerrar visor">
                    <img src="{{ icon('cerrar') }}" alt="Cerrar">
                </button>
            </div>
        </div>
        <div class="mat-viewer-body">
            <div class="mat-viewer-loading" id="mat-viewer-loading" hidden>
                <img src="{{ icon('loading') }}" alt="Cargando archivo...">
                <span>Cargando archivo...</span>
            </div>
            <iframe id="mat-viewer-pdf" class="mat-viewer-pdf" title="Visor PDF de Composición Química" hidden></iframe>
            <div id="mat-viewer-img-wrap" class="mat-viewer-img-wrap" hidden>
                <img id="mat-viewer-img" alt="Imagen de Composición Química">
            </div>
        </div>
    </div>
</div>

<!-- Overlay de carga -->
<div class="mat-loading-overlay" id="mat-loading-overlay" hidden>
    <div class="mat-loading-box">
        <img src="{{ icon('loading') }}" alt="Procesando...">
        <span>Procesando solicitud...</span>
    </div>
</div>

<script>
    window.materialesData = @json($materialesData);
    window.materialesRoutes = {
        store: @json(route('materiales.store')),
        updateTemplate: @json(route('materiales.update', ['id' => 999999])),
        toggleTemplate: @json(route('materiales.toggle', ['id' => 999999])),
        composicionTemplate: @json(route('materiales.composicion', ['id' => 999999]))
    };
    window.materialesIcons = {
        pdf: @json(icon('pdf')),
        image: @json(icon('galeria')),
        edit: @json(icon('editar_user')),
        activate: @json(icon('activar')),
        inactivate: @json(icon('inactivar'))
    };
</script>
@endsection
