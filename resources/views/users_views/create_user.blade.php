@extends('layouts.appMenu')
@section('head')
<title>Registrar usuario | Grupo Industrial Saavedra</title>
<link rel="icon" type="image/x-icon" href="{{ asset('images/logos/favicon.ico') }}?v=3">
@vite(['resources/css/users_views/createUser.css'])
@endsection

@section('background-body', 'background-image:url("' . asset("images/fondos/fondoLogin.jpg") . '")')

@section('content')
<div class="create-user-container">

    {{-- Encabezado Principal --}}
    <div class="page-header">
        <div class="header-left">
            <img src="{{ asset('images/Color_Icons/Generales/anadir.png') }}" alt="Registrar Usuario" class="create-header-icon">
            <div class="header-title-group">
                <h1>REGISTRO DE USUARIO</h1>
                <span class="subtitle-text">Alta de personal y asignación operativa en planta</span>
            </div>
        </div>
        <a href="{{ route('users') }}" class="btn-volver">
            <img src="{{ asset('images/Color_Icons/Usuarios/usuario.png') }}" alt="Gestión de Usuarios" style="width:18px; height:18px; object-fit:contain; vertical-align:middle; margin-right:6px;">
            Gestión de Usuarios
        </a>
    </div>

    <form id="createUserForm" action="{{ route('storeUser') }}" method="post" class="form-container">
        @csrf
        @include('layouts.partials.messages')

        {{-- ── PASO 1: INFORMACIÓN PERSONAL ── --}}
        <div class="form-section">
            <div class="section-header">
                <h3 class="section-title">1. INFORMACIÓN PERSONAL</h3>
                <span class="section-badge">Datos Generales</span>
            </div>
            <div class="grid-row grid-cols-3">
                <div class="form-outline">
                    <label class="form-label" for="nombreInput">
                        Nombre (s) <span class="required-indicator">*</span>
                    </label>
                    <input type="text" id="nombreInput" class="form-control" name="nombre" value="{{ old('nombre') }}" placeholder="Nombre(s) del trabajador" required />
                </div>
                <div class="form-outline">
                    <label class="form-label" for="paternoInput">
                        Apellido Paterno <span class="required-indicator">*</span>
                    </label>
                    <input type="text" id="paternoInput" class="form-control" name="a_paterno" value="{{ old('a_paterno') }}" placeholder="Primer apellido" required />
                </div>
                <div class="form-outline">
                    <label class="form-label" for="maternoInput">
                        Apellido Materno <span class="required-indicator">*</span>
                    </label>
                    <input type="text" id="maternoInput" class="form-control" name="a_materno" value="{{ old('a_materno') }}" placeholder="Segundo apellido" required />
                </div>
            </div>
        </div>

        {{-- ── PASO 2: UBICACIÓN Y ASIGNACIÓN OPERATIVA (PLANTA → TIPO DE PERFIL → PUESTO) ── --}}
        <div class="form-section">
            <div class="section-header">
                <h3 class="section-title">2. UBICACIÓN Y ASIGNACIÓN OPERATIVA</h3>
                <span class="section-badge">Operación y Rol</span>
            </div>
            <div class="grid-row grid-cols-3">
                {{-- 1. Planta --}}
                <div class="form-outline">
                    <label class="form-label" for="selectPlanta">
                        Planta <span class="required-indicator">*</span>
                    </label>
                    <select class="form-select" id="selectPlanta" name="planta" required>
                        <option value="" disabled {{ old('planta') ? '' : '' }}>Seleccione planta</option>
                        <option value="TECAMAC" {{ old('planta', 'TECAMAC') === 'TECAMAC' || old('planta') === 'TECÁMAC' ? 'selected' : '' }}>TECÁMAC</option>
                        <option value="CDMX" {{ old('planta') === 'CDMX' ? 'selected' : '' }}>CDMX</option>
                    </select>
                </div>

                {{-- 2. Tipo de Perfil (Rol) --}}
                <div class="form-outline">
                    <label class="form-label" for="selectPerfil">
                        Tipo de Perfil (Rol) <span class="required-indicator">*</span>
                    </label>
                    <select class="form-select" id="selectPerfil" name="perfil" required>
                        <option value="" disabled {{ old('perfil', old('perfil_id')) ? '' : 'selected' }}>— Seleccionar Perfil —</option>
                        @php
                            $perfilesLista = (isset($perfiles) && count($perfiles) > 0) ? $perfiles : collect([
                                (object)['id' => 1, 'nombre' => 'Master', 'codigo_perfil' => '1'],
                                (object)['id' => 2, 'nombre' => 'Administrador', 'codigo_perfil' => '2'],
                                (object)['id' => 3, 'nombre' => 'Supervisor', 'codigo_perfil' => '3'],
                                (object)['id' => 4, 'nombre' => 'Ingeniería', 'codigo_perfil' => '4'],
                                (object)['id' => 5, 'nombre' => 'Diseño y programación', 'codigo_perfil' => '5'],
                                (object)['id' => 6, 'nombre' => 'Ventas', 'codigo_perfil' => '6'],
                                (object)['id' => 7, 'nombre' => 'Almacén', 'codigo_perfil' => '7'],
                                (object)['id' => 8, 'nombre' => 'Calidad', 'codigo_perfil' => '8'],
                                (object)['id' => 9, 'nombre' => 'Operador', 'codigo_perfil' => '9'],
                                (object)['id' => 10, 'nombre' => 'Sistemas', 'codigo_perfil' => '0'],
                            ]);
                        @endphp
                        @foreach($perfilesLista as $p)
                            <option value="{{ $p->id }}" data-codigo="{{ $p->codigo_perfil }}" {{ (string)old('perfil', old('perfil_id')) === (string)$p->id ? 'selected' : '' }}>
                                {{ $p->id }} - {{ $p->nombre }}
                            </option>
                        @endforeach
                    </select>
                    <input type="hidden" name="perfil_id" id="hiddenPerfilId" value="{{ old('perfil_id', old('perfil', '')) }}">
                </div>

                {{-- 3. Puesto - Se desbloquea al seleccionar Tipo de Perfil --}}
                <div class="form-outline">
                    <label class="form-label" for="selectPuesto">
                        Puesto <span class="required-indicator">*</span>
                    </label>
                    <select class="form-select" id="selectPuesto" name="puesto_id" required disabled>
                        <option value="" disabled selected>Seleccione perfil primero</option>
                    </select>
                    <input type="hidden" id="hiddenPuestoId" value="{{ old('puesto_id', '') }}">
                    <small class="input-helper-text" id="puestoHelper"></small>
                </div>

            </div>
        </div>

        {{-- ── PASO 3: CREDENCIALES Y PERFIL DE ACCESO ── --}}
        <div class="form-section">
            <div class="section-header">
                <h3 class="section-title">3. CREDENCIALES Y PERFIL DE ACCESO</h3>
                <span class="section-badge">Sistema</span>
            </div>
            <div class="grid-row grid-cols-3">
                {{-- Matrícula con Prefijo Dinámico --}}
                <div class="form-outline">
                    <label class="form-label" for="matriculaSufijo">
                        Matrícula <span class="required-indicator">*</span>
                    </label>
                    <div class="input-group-matricula">
                        <span class="matricula-prefix-badge" id="matriculaPrefixBadge">11-</span>
                        <input
                            type="text"
                            id="matriculaSufijo"
                            class="form-control matricula-input-suffix"
                            placeholder="Ej. 1273"
                            maxlength="6"
                            minlength="4"
                            autocomplete="off"
                            required
                        />
                    </div>
                    {{-- Matrícula completa que viaja en el POST --}}
                    <input type="hidden" name="matricula_prefijo" id="hiddenMatriculaPrefijo" value="11-">
                    <input type="hidden" name="matricula_sufijo" id="hiddenMatriculaSufijo" value="">
                    <input type="hidden" name="matricula" id="hiddenMatriculaCompleta" value="{{ old('matricula', '') }}">

                    <small class="input-helper-text" id="matriculaHelper">
                        7 a 9 caracteres totales (Prefijo de 2 dígitos + 4 a 6 dígitos del checador).
                    </small>
                </div>

                {{-- Contraseña --}}
                <div class="form-outline">
                    <label class="form-label" for="contrasenaInput">
                        Contraseña <span class="required-indicator">*</span>
                    </label>
                    <input type="password" id="contrasenaInput" class="form-control" maxlength="12" minlength="8" name="contrasena" placeholder="8 a 12 caracteres" required />
                    <small class="input-helper-text">De 8 a 12 caracteres alfanuméricos.</small>
                </div>

                {{-- Turno --}}
                <div class="form-outline">
                    <label class="form-label" for="selectTurno">
                        Turno <span class="required-indicator">*</span>
                    </label>
                    <select class="form-select" id="selectTurno" name="turno" required>
                        <option value="" disabled {{ old('turno') ? '' : 'selected' }}>Seleccione turno</option>
                        <option value="MIXTO" {{ old('turno') == 'MIXTO' ? 'selected' : '' }}>MIXTO</option>
                        <option value="MATUTINO" {{ old('turno', 'MATUTINO') == 'MATUTINO' ? 'selected' : '' }}>MATUTINO</option>
                        <option value="VESPERTINO" {{ old('turno') == 'VESPERTINO' ? 'selected' : '' }}>VESPERTINO</option>
                        <option value="NOCTURNO" {{ old('turno') == 'NOCTURNO' ? 'selected' : '' }}>NOCTURNO</option>
                    </select>
                </div>
            </div>
        </div>

        {{-- ── BARRA DE ACCIONES ── --}}
        <div class="form-actions-bar">
            <span class="actions-note">* Todos los campos con asterisco son obligatorios para el registro</span>
            <div class="actions-buttons">
                <a href="{{ route('users') }}" class="btn-cancelar">
                    Cancelar
                </a>
                <button type="submit" class="btn-registrar">
                    <img src="{{ asset('images/Color_Icons/Generales/anadir.png') }}" alt="Guardar" class="btn-reg-icon">
                    <span>Guardar Usuario</span>
                </button>
            </div>
        </div>
    </form>
</div>

{{-- ── LOGICA DINAMICA DE ASIGNACION Y MATRICULA (CASCADA: PLANTA → PERFIL → PUESTO) ── --}}
@include('users_views.partials.puesto_picker_script')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Catálogos cargados desde la base de datos con respaldo estático oficial
        const perfilesDb = @json($perfiles); // [{id, nombre, codigo_perfil}, ...]
        const puestosDb = @json($puestos);   // [{id, nombre, codigo_nivel}, ...]
        const puestosPorPerfil = @json($puestosPorPerfil ?? []);
        const isAuthMaster = @json((bool) ($isAuthMaster ?? false));
        const puestosDirectivosIds = @json($puestosDirectivosIds ?? \App\Models\Puesto::DIRECTIVO_IDS);

        const defaultPerfiles = [
            { id: 1, nombre: 'Master', codigo_perfil: '1' },
            { id: 2, nombre: 'Administrador', codigo_perfil: '2' },
            { id: 3, nombre: 'Supervisor', codigo_perfil: '3' },
            { id: 4, nombre: 'Ingeniería', codigo_perfil: '4' },
            { id: 5, nombre: 'Diseño y programación', codigo_perfil: '5' },
            { id: 6, nombre: 'Ventas', codigo_perfil: '6' },
            { id: 7, nombre: 'Almacén', codigo_perfil: '7' },
            { id: 8, nombre: 'Calidad', codigo_perfil: '8' },
            { id: 9, nombre: 'Operador', codigo_perfil: '9' },
            { id: 10, nombre: 'Sistemas', codigo_perfil: '0' }
        ];

        const perfiles = (Array.isArray(perfilesDb) && perfilesDb.length > 0) ? perfilesDb : defaultPerfiles;
        const puestos = Array.isArray(puestosDb) ? puestosDb : [];

        // Elementos DOM
        const form = document.getElementById('createUserForm');
        const selectPlanta = document.getElementById('selectPlanta');
        const selectPerfil = document.getElementById('selectPerfil');
        const selectPuesto = document.getElementById('selectPuesto');
        const puestoHelper = document.getElementById('puestoHelper');
        const puestoPicker = window.createGisPuestoPicker
            ? window.createGisPuestoPicker(selectPuesto, { triggerClass: 'form-select' })
            : null;

        const hiddenPerfilId = document.getElementById('hiddenPerfilId');
        const hiddenPuestoId = document.getElementById('hiddenPuestoId');

        const matriculaPrefixBadge = document.getElementById('matriculaPrefixBadge');
        const matriculaSufijo = document.getElementById('matriculaSufijo');
        const hiddenMatriculaPrefijo = document.getElementById('hiddenMatriculaPrefijo');
        const hiddenMatriculaSufijo = document.getElementById('hiddenMatriculaSufijo');
        const hiddenMatriculaCompleta = document.getElementById('hiddenMatriculaCompleta');
        const matriculaHelper = document.getElementById('matriculaHelper');

        // Valores old() de Laravel para preservar estado tras error de validación
        const oldData = {
            planta: @json(old('planta', '')),
            perfil: @json(old('perfil', '')),
            puesto_id: @json(old('puesto_id', '')),
            matricula: @json(old('matricula', ''))
        };

        if (oldData.matricula && oldData.matricula.includes('-')) {
            const parts = oldData.matricula.split('-');
            matriculaSufijo.value = parts.slice(1).join('-');
        }

        /**
         * Retorna los grupos de puestos disponibles según el perfil, planta y permisos del usuario actual.
         */
        function getGruposPuestosPorPerfil(perfilId, planta) {
            perfilId = parseInt(perfilId, 10);
            const rawPlanta = (planta || selectPlanta.value || '').toUpperCase();
            const currentPlanta = rawPlanta.startsWith('TEC') ? 'TECAMAC' : (rawPlanta === 'CDMX' ? 'CDMX' : 'TECAMAC');

            const config = puestosPorPerfil[perfilId] || puestosPorPerfil[String(perfilId)] || null;
            let rawGroups = [];
            if (config) {
                if (Array.isArray(config.groups)) {
                    rawGroups = config.groups;
                } else if (config.groups_by_planta) {
                    rawGroups = config.groups_by_planta[currentPlanta] || config.groups_by_planta['TECAMAC'] || [];
                }
            }

            const puestosById = new Map(puestos.map(p => [parseInt(p.id, 10), p]));
            const resultGroups = [];

            rawGroups.forEach(group => {
                if (group.requires_master && !isAuthMaster) {
                    return;
                }
                const items = (group.ids || [])
                    .filter(id => isAuthMaster || !puestosDirectivosIds.includes(parseInt(id, 10)))
                    .map(id => puestosById.get(parseInt(id, 10)))
                    .filter(Boolean);

                if (items.length > 0) {
                    resultGroups.push({
                        label: group.label,
                        items
                    });
                }
            });

            return resultGroups;
        }

        /**
         * 1. Despliega los perfiles disponibles para la planta seleccionada.
         */
        function popularPerfiles(planta, preservePerfilId = null) {
            const currentSelected = preservePerfilId || selectPerfil.value || oldData.perfil;
            selectPerfil.innerHTML = '';

            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.disabled = true;
            placeholder.textContent = '— Seleccionar Perfil —';
            selectPerfil.appendChild(placeholder);

            perfiles.forEach(p => {
                const opt = document.createElement('option');
                opt.value = p.id;
                opt.dataset.codigo = p.codigo_perfil || String(p.id);
                opt.textContent = `${p.id} - ${p.nombre}`;
                if (currentSelected && parseInt(currentSelected, 10) === parseInt(p.id, 10)) {
                    opt.selected = true;
                }
                selectPerfil.appendChild(opt);
            });

            if (!selectPerfil.value) {
                placeholder.selected = true;
            }

            hiddenPerfilId.value = selectPerfil.value || '';
        }

        /**
         * 2. Despliega los puestos agrupados por nivel jerárquico según el perfil seleccionado.
         */
        function actualizarPuestos(preservePuestoId = null) {
            selectPuesto.innerHTML = '';
            const perfilId = parseInt(selectPerfil.value, 10);

            if (!perfilId) {
                selectPuesto.disabled = true;
                const opt = document.createElement('option');
                opt.value = '';
                opt.disabled = true;
                opt.selected = true;
                opt.textContent = 'Seleccione perfil primero';
                selectPuesto.appendChild(opt);
                hiddenPuestoId.value = '';
                if (puestoHelper) puestoHelper.textContent = '';
                if (puestoPicker) puestoPicker.sync('');
                recalcularMatricula();
                return;
            }

            const gruposDisponibles = getGruposPuestosPorPerfil(perfilId, selectPlanta.value);

            if (gruposDisponibles.length === 0) {
                selectPuesto.disabled = true;
                const opt = document.createElement('option');
                opt.value = '';
                opt.disabled = true;
                opt.selected = true;
                opt.textContent = 'No hay puestos disponibles para este perfil';
                selectPuesto.appendChild(opt);
                hiddenPuestoId.value = '';
                if (puestoHelper) puestoHelper.textContent = '';
                if (puestoPicker) puestoPicker.sync('');
                recalcularMatricula();
                return;
            }

            selectPuesto.disabled = false;

            let matched = false;
            let firstOption = null;

            gruposDisponibles.forEach(group => {
                const optgroup = document.createElement('optgroup');
                optgroup.label = group.label;

                group.items.forEach(p => {
                    const opt = document.createElement('option');
                    opt.value = p.id;
                    opt.dataset.nivel = p.codigo_nivel;
                    opt.textContent = p.nombre;
                    if (!firstOption) firstOption = opt;
                    if (preservePuestoId && parseInt(preservePuestoId, 10) === parseInt(p.id, 10)) {
                        opt.selected = true;
                        matched = true;
                    }
                    optgroup.appendChild(opt);
                });

                selectPuesto.appendChild(optgroup);
            });

            if (!matched && firstOption) {
                firstOption.selected = true;
            }

            const selectedOpt = selectPuesto.selectedOptions[0];
            if (selectedOpt) {
                hiddenPuestoId.value = selectedOpt.value;
            }

            let footerMsg = 'Dirección y Gerencia son exclusivos del perfil 1 - Master.';
            if (perfilId === 1) {
                footerMsg = isAuthMaster
                    ? 'Perfil Master multi-vista: elige el nivel real para el organigrama.'
                    : 'Perfil Master multi-vista. <strong>Los puestos de Dirección solo los asigna un Master.</strong>';
            }

            if (puestoHelper) {
                puestoHelper.textContent = perfilId === 1
                    ? 'Permiso multi-vista: selecciona su nivel real.'
                    : 'Agrupado por nivel jerárquico del organigrama.';
            }

            if (puestoPicker) {
                puestoPicker.sync(footerMsg);
            }

            recalcularMatricula();
        }

        /**
         * 3. Recalcula la matrícula dinámicamente según Perfil y Puesto (Prefijo de 2 dígitos + guion).
         */
        function recalcularMatricula() {
            const perfilId = parseInt(selectPerfil.value, 10);
            const puestoId = parseInt(selectPuesto.value, 10);
            const puestoObj = puestos.find(p => parseInt(p.id, 10) === puestoId);

            hiddenPerfilId.value = perfilId || '';
            hiddenPuestoId.value = puestoId || '';

            if (!perfilId || !puestoId) {
                matriculaPrefixBadge.textContent = '--';
                hiddenMatriculaPrefijo.value = '';
                actualizarMatriculaCompleta();
                return;
            }

            const perfObj = perfiles.find(p => parseInt(p.id, 10) === perfilId);
            const cPerfil = perfObj ? (perfObj.codigo_perfil ?? String(perfObj.id)) : '9';
            const cPuesto = puestoObj ? (puestoObj.codigo_nivel ?? '1') : '1';

            // Fórmula: Perfil (1 dígito) + Nivel de Puesto (1 dígito) + '-'
            const prefix = `${cPerfil}${cPuesto}-`;

            if (prefix === '11-') {
                matriculaSufijo.maxLength = 4;
                matriculaSufijo.minLength = 4;
                matriculaSufijo.placeholder = '4 dígitos (ej. 1234)';
                matriculaHelper.innerHTML = `<strong style="color:var(--gis-blue);">Exactamente 7 caracteres totales</strong>: 3 asignados automáticamente (<code>${prefix}</code>) + 4 del checador.`;
            } else {
                matriculaSufijo.maxLength = 6;
                matriculaSufijo.minLength = 4;
                matriculaSufijo.placeholder = '4 a 6 caracteres (ej. 1273)';
                matriculaHelper.innerHTML = `<strong>7 a 9 caracteres totales</strong> con prefijo <code>${prefix}</code> (4 a 6 dígitos complementarios).`;
            }

            matriculaPrefixBadge.textContent = prefix;
            hiddenMatriculaPrefijo.value = prefix;
            actualizarMatriculaCompleta();
        }

        function actualizarMatriculaCompleta() {
            let sufijo = matriculaSufijo.value.trim().toUpperCase().replace(/\s+/g, '');
            matriculaSufijo.value = sufijo;
            hiddenMatriculaSufijo.value = sufijo;

            const prefijo = hiddenMatriculaPrefijo.value || '994-';
            hiddenMatriculaCompleta.value = sufijo ? (prefijo + sufijo) : '';
        }

        // ── Eventos de Interacción ──
        selectPlanta.addEventListener('change', function () {
            if (!this.value) {
                selectPerfil.disabled = true;
                selectPerfil.innerHTML = '<option value="" disabled selected>Seleccione planta primero</option>';
                selectPuesto.disabled = true;
                selectPuesto.innerHTML = '<option value="" disabled selected>Seleccione perfil primero</option>';
                hiddenPerfilId.value = '';
                hiddenPuestoId.value = '';
                if (puestoPicker) puestoPicker.sync('');
                recalcularMatricula();
                return;
            }

            selectPerfil.disabled = false;
            popularPerfiles(this.value, selectPerfil.value || oldData.perfil);
            actualizarPuestos(selectPuesto.value || oldData.puesto_id);
        });

        selectPerfil.addEventListener('change', function () {
            hiddenPerfilId.value = this.value;
            actualizarPuestos();
        });

        selectPuesto.addEventListener('change', function () {
            hiddenPuestoId.value = this.value;
            recalcularMatricula();
        });

        matriculaSufijo.addEventListener('input', function () {
            actualizarMatriculaCompleta();
        });

        // Al enviar el formulario, desbloquear selects para que viajen en POST
        form.addEventListener('submit', function () {
            actualizarMatriculaCompleta();
            selectPlanta.disabled = false;
            selectPerfil.disabled = false;
            selectPuesto.disabled = false;
        });

        // ── Inicialización ──
        const initialPlanta = (selectPlanta.value || oldData.planta || '').toUpperCase();
        if (initialPlanta) {
            selectPlanta.value = initialPlanta.startsWith('TEC') ? 'TECAMAC' : (initialPlanta === 'CDMX' ? 'CDMX' : 'TECAMAC');
            selectPerfil.disabled = false;
            popularPerfiles(selectPlanta.value, oldData.perfil);
            if (selectPerfil.value) {
                selectPuesto.disabled = false;
                actualizarPuestos(oldData.puesto_id);
            }
        }
    });
</script>
@endsection
