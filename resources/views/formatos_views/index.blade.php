@extends('layouts.appMenu')

@section('head')
<title>Formatos — Grupo Industrial Saavedra</title>
<link rel="icon" type="image/x-icon" href="{{ icon('favicon') }}?v=3">
@vite(['resources/css/formatos_views/formatos.css', 'resources/js/formatos_views/formatos.js'])
@endsection

@section('background-body', 'background-image:url("' . icon('fondo_login') . '")')

@section('content')
<div class="fmt-wrapper">
    <!-- Encabezado principal -->
    <div class="glass-panel fmt-header-panel">
        <div class="fmt-title-row">
            <img src="{{ icon('documento') }}" alt="Formatos" class="fmt-header-icon">
            <div>
                <h1>Formatos</h1>
                <p class="fmt-subtitle">
                    Centro de formatos oficiales imprimibles y gestión de documentos PDF corporativos.
                    <span class="fmt-access-badge">Administración · Master · Sistemas</span>
                </p>
            </div>
        </div>

        <div class="fmt-header-actions">
            <button type="button" class="btns" id="btn-nuevo-formato" {{ !$tableReady ? 'disabled' : '' }}>
                + Nuevo Formato
            </button>
        </div>
    </div>

    @include('layouts.partials.messages')

    @if(!$tableReady)
        <div class="glass-panel fmt-alert-missing">
            <strong>Tablas pendientes de creación:</strong> Las tablas <code>formatos_impresion</code> y <code>formato_campos</code> aún no existen en la base de datos. Ejecute <code>php artisan migrate</code> para habilitar el módulo.
        </div>
    @endif

    <!-- Barra de filtros GIS -->
    <div class="filters-bar fmt-filters-bar">
        <div class="filter-group fmt-search-group">
            <label for="fmt-search">Buscar</label>
            <input type="text" id="fmt-search" class="filter-input" placeholder="Nombre, código (F-ALT-REI, 4ALM-02) o descripción...">
        </div>

        <div class="filter-group">
            <label for="fmt-filter-categoria">Categoría / Área</label>
            <select id="fmt-filter-categoria" class="filter-select">
                <option value="">Todas</option>
                @foreach($categoriasOptions as $catOpt)
                    <option value="{{ $catOpt }}">{{ $catOpt }}</option>
                @endforeach
            </select>
        </div>

        <div class="filter-group">
            <label for="fmt-filter-tipo">Tipo</label>
            <select id="fmt-filter-tipo" class="filter-select">
                <option value="">Todos</option>
                <option value="plantilla">Plantilla Editable</option>
                <option value="archivo">PDF Subido</option>
            </select>
        </div>

        <div class="filter-group">
            <label for="fmt-filter-estado">Estado</label>
            <select id="fmt-filter-estado" class="filter-select">
                <option value="active" selected>Activos</option>
                <option value="inactive">Inactivos</option>
                <option value="all">Todos</option>
            </select>
        </div>

        <button type="button" class="btns blue fmt-btn-compact" id="btn-limpiar-filtros">
            Limpiar
        </button>
    </div>

    <!-- Catálogo de Formatos -->
    <div class="glass-panel fmt-catalog-panel">
        <div class="table-card-header">
            <h2>Catálogo de Formatos Imprimibles</h2>
            <div class="fmt-header-badges">
                <span class="table-results-badge" id="fmt-active-badge">0 Activos</span>
                <span class="table-results-badge" id="fmt-results-badge">0 Resultados</span>
            </div>
        </div>

        <div id="fmt-grid" class="fmt-cards-grid">
            <div class="fmt-empty-state">Cargando formatos...</div>
        </div>
    </div>
</div>

<!-- Modal Alta / Edición de Formato -->
<div class="fmt-modal-overlay" id="fmt-modal-overlay" hidden aria-hidden="true">
    <div class="fmt-modal-card" role="dialog" aria-modal="true" aria-labelledby="fmt-modal-title">
        <div class="fmt-modal-header">
            <h2 id="fmt-modal-title">Nuevo Formato</h2>
            <button type="button" class="fmt-modal-close" id="btn-close-modal" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar">
            </button>
        </div>

        <form id="fmt-form" novalidate>
            @csrf
            <input type="hidden" id="fmt-id" value="">

            <div class="fmt-modal-body">
                <!-- Sección dinámica de campos editables (solo cuando el formato tiene campos en BD) -->
                <div class="fmt-dynamic-fields-box" id="fmt-dynamic-fields-box" hidden>
                    <div class="fmt-section-head">
                        <span class="fmt-section-badge">Editable en PDF</span>
                        <h3>Datos del Encabezado del Formato</h3>
                        <p>Los cambios guardados se aplicarán automáticamente al previsualizar e imprimir este formato.</p>
                    </div>
                    <div class="fmt-dynamic-fields-grid" id="fmt-dynamic-fields-grid"></div>
                </div>

                <!-- Metadatos generales -->
                <div class="fmt-form-group">
                    <label for="fmt-nombre">Nombre del Formato <span class="fmt-required">*</span></label>
                    <input type="text" id="fmt-nombre" name="nombre" maxlength="160" required placeholder="Ej. Requisición Interna, Vale de Consumo, Solicitud de Compra">
                </div>

                <div class="fmt-form-row">
                    <div class="fmt-form-group" id="fmt-codigo-group">
                        <label for="fmt-codigo">Código</label>
                        <input type="text" id="fmt-codigo" name="codigo" maxlength="50" placeholder="Ej. F-ADM-01">
                    </div>

                    <div class="fmt-form-group">
                        <label for="fmt-categoria">Categoría / Área</label>
                        <input type="text" id="fmt-categoria" name="categoria" list="fmt-categoria-datalist" maxlength="80" placeholder="Ej. Almacén, Administración">
                        <datalist id="fmt-categoria-datalist">
                            @foreach($categoriasOptions as $catOpt)
                                <option value="{{ $catOpt }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                </div>

                <div class="fmt-form-group">
                    <label for="fmt-descripcion">Descripción <span class="fmt-optional-tag">(Opcional)</span></label>
                    <textarea id="fmt-descripcion" name="descripcion" rows="2" maxlength="300" placeholder="Breve descripción del uso del formato..."></textarea>
                </div>

                <!-- Archivo PDF -->
                <div class="fmt-form-group" id="fmt-file-section">
                    <label for="fmt-archivo" id="fmt-archivo-label">
                        Archivo PDF <span class="fmt-required" id="fmt-archivo-required">*</span>
                        <span class="fmt-optional-tag" id="fmt-archivo-hint">(Solo .pdf · Máx. 15 MB)</span>
                    </label>

                    <!-- Estado actual del archivo si existe -->
                    <div class="fmt-current-file-box" id="fmt-current-file-box" hidden>
                        <div class="fmt-current-file-info">
                            <img src="{{ icon('pdf') }}" alt="PDF" class="fmt-file-mini-icon">
                            <div>
                                <span id="fmt-current-file-name" class="fmt-current-file-name"></span>
                                <span id="fmt-current-file-meta" class="fmt-current-file-meta"></span>
                            </div>
                        </div>
                        <div class="fmt-current-file-actions">
                            <button type="button" class="btns blue fmt-mini-btn" id="btn-preview-current-pdf">Ver</button>
                            <button type="button" class="btns danger fmt-mini-btn" id="btn-restore-template" hidden>Restaurar Plantilla</button>
                        </div>
                    </div>

                    <!-- Dropzone de subida de PDF -->
                    <div class="fmt-dropzone" id="fmt-dropzone">
                        <input type="file" id="fmt-archivo" name="archivo" accept="application/pdf,.pdf" hidden>
                        <img src="{{ icon('upload') }}" alt="Subir PDF" class="fmt-dropzone-icon">
                        <p class="fmt-dropzone-text" id="fmt-dropzone-text">
                            Haz clic aquí o arrastra tu archivo <strong>.PDF</strong>
                        </p>
                        <span class="fmt-dropzone-sub" id="fmt-dropzone-sub">Máximo 15 MB · Formato PDF únicamente</span>
                        <button type="button" class="fmt-dropzone-clear" id="btn-clear-selected-file" hidden>Quitar archivo seleccionado</button>
                    </div>
                </div>
            </div>

            <div class="fmt-modal-footer">
                <button type="button" class="btns danger fmt-btn-compact" id="btn-cancel-modal">Cancelar</button>
                <button type="submit" class="btns blue fmt-btn-compact" id="btn-save-formato">Guardar Formato</button>
                <button type="button" class="btns fmt-btn-compact" id="btn-save-and-print" hidden>Guardar e Imprimir</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Hacer / Llenar Formato para Imprimir -->
<div class="fmt-modal-overlay" id="fmt-fill-overlay" hidden aria-hidden="true">
    <div class="fmt-fill-card" role="dialog" aria-modal="true" aria-labelledby="fmt-fill-title">
        <div class="fmt-modal-header">
            <div class="fmt-preview-title-wrap">
                <span class="fmt-code-chip" id="fmt-fill-code" hidden></span>
                <h2 id="fmt-fill-title">Llenar Formato</h2>
            </div>
            <button type="button" class="fmt-modal-close" id="btn-close-fill" aria-label="Cerrar ventana">
                <img src="{{ icon('cerrar') }}" alt="Cerrar">
            </button>
        </div>

        <div class="fmt-fill-body">
            <!-- Resumen del encabezado oficial vigente + acceso rápido a editarlo -->
            <div class="fmt-fill-header-bar" id="fmt-fill-header-bar">
                <div class="fmt-fill-header-chips" id="fmt-fill-header-chips"></div>
                <button type="button" class="btns blue fmt-mini-btn" id="btn-fill-edit-header">
                    Editar Encabezado
                </button>
            </div>

            <!-- Contenedor dinámico del formulario según la plantilla -->
            <div id="fmt-fill-form-container"></div>
        </div>

        <div class="fmt-modal-footer fmt-fill-footer">
            <div class="fmt-fill-footer-left">
                <button type="button" class="btns danger fmt-btn-compact" id="btn-cancel-fill">Cancelar</button>
            </div>
            <div class="fmt-fill-footer-right">
                <button type="button" class="btns blue fmt-btn-compact" id="btn-fill-preview">Vista Previa</button>
                <button type="button" class="btns blue fmt-btn-compact" id="btn-fill-download">Descargar PDF</button>
                <button type="button" class="btns fmt-btn-compact" id="btn-fill-confirm-print">Confirmar e Imprimir</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal Visor de PDF -->
<div class="fmt-modal-overlay" id="fmt-preview-overlay" hidden aria-hidden="true">
    <div class="fmt-preview-card" role="dialog" aria-modal="true" aria-labelledby="fmt-preview-title">
        <div class="fmt-modal-header">
            <div class="fmt-preview-title-wrap">
                <span class="fmt-code-chip" id="fmt-preview-code" hidden></span>
                <h2 id="fmt-preview-title">Vista Previa de Formato</h2>
            </div>
            <div class="fmt-preview-header-actions">
                <button type="button" class="btns fmt-mini-btn" id="btn-preview-print">Imprimir</button>
                <a href="#" class="btns blue fmt-mini-btn" id="btn-preview-download">Descargar PDF</a>
                <a href="#" target="_blank" rel="noopener" class="btns blue fmt-mini-btn fmt-btn-outline-light" id="btn-preview-newtab">Abrir Pestaña</a>
                <button type="button" class="fmt-modal-close" id="btn-close-preview" aria-label="Cerrar vista previa">
                    <img src="{{ icon('cerrar') }}" alt="Cerrar">
                </button>
            </div>
        </div>
        <div class="fmt-preview-body">
            <div class="fmt-preview-loader" id="fmt-preview-loader">
                <img src="{{ icon('loading') }}" alt="Cargando PDF...">
                <span>Generando vista previa del formato...</span>
            </div>
            <iframe id="fmt-preview-iframe" title="Vista previa PDF"></iframe>
        </div>
    </div>
</div>

<!-- Iframe oculto para impresión directa en 1 clic -->
<iframe id="fmt-print-iframe" class="fmt-print-iframe" title="Impresión directa"></iframe>

<!-- Overlay de carga visual -->
<div class="fmt-loading-overlay" id="fmt-loading-overlay" hidden>
    <div class="fmt-loading-box">
        <img src="{{ icon('loading') }}" alt="Procesando...">
        <span id="fmt-loading-text">Procesando...</span>
    </div>
</div>

<script>
    window.formatosInitialData = @json($formatosData);
    window.formatosCategorias  = @json($categoriasOptions);
    window.formatosTableReady  = @json($tableReady);
    window.routes = {
        ...(window.routes || {}),
        'formatos.index':  @json(route('formatos.index')),
        'formatos.store':  @json(route('formatos.store')),
        'formatos.update': @json(route('formatos.update', ['id' => '__ID__'])),
        'formatos.toggle': @json(route('formatos.toggle', ['id' => '__ID__'])),
        'formatos.destroy':@json(route('formatos.destroy', ['id' => '__ID__'])),
        'formatos.pdf':    @json(route('formatos.pdf', ['id' => '__ID__'])),
        'formatos.generar':@json(route('formatos.generar', ['id' => '__ID__'])),
    };
</script>
@endsection
