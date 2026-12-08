@php
    $isInactive = !$user->estatus;
    $fullName = mb_strtoupper(trim($user->name ?: ($user->nombre . ' ' . $user->a_paterno . ' ' . $user->a_materno)), 'UTF-8');

    $nodeLevel = (int) ($nivel ?? (\App\Models\Puesto::nivelOrganigrama($user->puestoInfo)));
    $isDirectorNode = $nodeLevel === 1 || ($isDirector ?? false);
    $isGerenteNode = $nodeLevel === 2;
    $isSupervisorNode = $nodeLevel === 3 || ($isSupervisor ?? false);
    $isBecarioNode = $nodeLevel === 5;

    $rawPuesto = trim($user->puesto ?: ($user->puestoInfo->nombre ?? ''));
    if ($isDirectorNode) {
        $puesto = $rawPuesto ?: 'DIRECTOR / MASTER';
    } elseif ($isGerenteNode) {
        $puesto = $rawPuesto ?: 'GERENTE DE PLANTA';
    } elseif ($isSupervisorNode) {
        if (empty($rawPuesto) || strtoupper($rawPuesto) === 'SUPERVISOR') {
            $puesto = !empty($areaLabel) ? 'SUPERVISOR DE ' . $areaLabel : 'ENCARGADO DE ÁREA';
        } else {
            $puesto = $rawPuesto;
        }
    } elseif ($isBecarioNode) {
        $puesto = $rawPuesto ?: 'BECARIO';
    } else {
        $puesto = $rawPuesto ?: 'OPERATIVO';
    }

    $puesto = mb_strtoupper($puesto, 'UTF-8');
    $nodeTypeClass = match (true) {
        $isDirectorNode => 'org-node-director',
        $isGerenteNode => 'org-node-gerente',
        $isSupervisorNode => 'org-node-supervisor',
        $isBecarioNode => 'org-node-becario',
        default => '',
    };

    // Asignación de imagen según nivel / puesto
    $puestoUpper = strtoupper($puesto);
    $areaUpper = strtoupper($user->area ?? '');
    $nameUpper = strtoupper($user->name ?: ($user->nombre . ' ' . $user->a_paterno . ' ' . $user->a_materno));

    $isFemale = false;
    $femaleKeywords = [
        'NATALI', 'NATALIA', 'LORENA', 'ALEJANDRA', 'MARIA', 'FERNANDA', 'LAURA', 'ANA', 'LIZ', 'LIZBETH',
        'VALERIA', 'DANIELA', 'CAROLINA', 'GABRIELA', 'PAOLA', 'KAREN', 'JESSICA', 'ANDREA',
        'DIANA', 'PATRICIA', 'CLAUDIA', 'MONICA', 'LILIANA', 'SUSANA', 'BRENDA', 'YADIRA',
        'KARINA', 'GUADALUPE', 'LUPITA', 'ADRIANA', 'SILVIA', 'VERONICA', 'BEATRIZ', 'ESTEFANIA',
        'FATIMA', 'ALMA', 'MARIANA', 'IVONNE', 'MIRIAM', 'VANESSA', 'XIMENA', 'DENISSE', 'SANDRA',
        'ROSA', 'CARMEN', 'TERESA', 'GLORIA', 'MARTHA', 'LETICIA', 'ARACELI', 'SOCORRO', 'IRMA',
        'CECILIA', 'ELIZABETH', 'ANGELICA', 'MAYRA', 'TANIA', 'LUCIA', 'VICTORIA', 'ROCIO', 'MONTSERRAT',
        'ISABEL', 'JACQUELINE', 'ABIGAIL', 'EVELYN', 'JOCELYN', 'ITZELL', 'ITZEL', 'BLANCA'
    ];
    foreach ($femaleKeywords as $fw) {
        if (str_contains($nameUpper, $fw)) {
            $isFemale = true;
            break;
        }
    }

    $avatarImg = null;
    $avatarAlt = '';
    $perfilVal = (int) ($user->perfil_id ?? $user->perfil ?? 0);
    $branchUpper = mb_strtoupper(trim($areaLabel ?? ''), 'UTF-8');

    $isBecario = $isBecarioNode
        || str_contains($puestoUpper, 'BECARI')
        || str_contains($puestoUpper, 'PRACTICANTE')
        || str_contains($puestoUpper, 'RESIDENTE')
        || str_contains($puestoUpper, 'SERVICIO SOCIAL')
        || str_contains($areaUpper, 'BECARI');

    $isCalidadContext = $perfilVal === 8
        || str_contains($puestoUpper, 'CALIDAD')
        || str_contains($puestoUpper, 'INSPECC')
        || str_contains($puestoUpper, 'METROLOG')
        || str_contains($puestoUpper, 'AUDITOR')
        || str_contains($areaUpper, 'CALIDAD')
        || str_contains($branchUpper, 'CALIDAD');

    $isAlmacenContext = $perfilVal === 7
        || str_contains($puestoUpper, 'ALMACEN')
        || str_contains($puestoUpper, 'ALMACÉN')
        || str_contains($areaUpper, 'ALMACEN')
        || str_contains($areaUpper, 'ALMACÉN')
        || str_contains($branchUpper, 'ALMAC');

    $isExplicitJefeOrSup = $isSupervisorNode
        || $perfilVal === 3
        || str_contains($puestoUpper, 'SUPERVISOR')
        || str_contains($puestoUpper, 'JEFE')
        || str_contains($puestoUpper, 'ENCARGAD')
        || str_contains($puestoUpper, 'COORDINADOR GENERAL')
        || str_contains($puestoUpper, 'LIDER')
        || str_contains($puestoUpper, 'LÍDER');

    if ($isDirectorNode || $isGerenteNode) {
        $avatarImg = asset('images/Color_Icons/Usuarios/gerente.png');
        $avatarAlt = $isDirectorNode ? 'Director / Master' : 'Gerente de Planta';
    } elseif ($isBecario) {
        $avatarImg = icon('user_becario');
        $avatarAlt = 'Becario';
    } elseif (str_contains($puestoUpper, 'SUPERVISORA') || str_contains($puestoUpper, 'ENCARGADA') || str_contains($puestoUpper, 'JEFA')) {
        $avatarImg = asset('images/Color_Icons/Usuarios/supervisora.png');
        $avatarAlt = 'Supervisora';
    } elseif ($isExplicitJefeOrSup) {
        if ($isFemale) {
            $avatarImg = asset('images/Color_Icons/Usuarios/supervisora.png');
            $avatarAlt = 'Supervisora';
        } else {
            $avatarImg = asset('images/Color_Icons/Usuarios/supervisor.png');
            $avatarAlt = 'Supervisor';
        }
    } elseif ($isCalidadContext) {
        $avatarImg = icon('user_auxiliar_calidad');
        $avatarAlt = 'Auxiliar de Calidad';
    } elseif ($isAlmacenContext) {
        $avatarImg = icon('user_auxiliar_almacen');
        $avatarAlt = 'Auxiliar de Almacén';
    } elseif ($perfilVal === 10 || str_contains($puestoUpper, 'SISTEMA') || str_contains($puestoUpper, 'SOFTWARE')) {
        $avatarImg = file_exists(public_path('images/Light_Icons/Perfiles/Sistemas_Profile-Light.png'))
            ? asset('images/Light_Icons/Perfiles/Sistemas_Profile-Light.png')
            : asset('images/Color_Icons/Usuarios/usuario.png');
        $avatarAlt = 'Sistemas / TI';
    } elseif ($perfilVal === 5 || str_contains($puestoUpper, 'DISEÑO') || str_contains($puestoUpper, 'PROGRAMACI')) {
        $avatarImg = file_exists(public_path('images/Light_Icons/Perfiles/DYP_Profile-Light.png'))
            ? asset('images/Light_Icons/Perfiles/DYP_Profile-Light.png')
            : asset('images/Color_Icons/Usuarios/usuario.png');
        $avatarAlt = 'Diseño y Programación';
    } elseif ($perfilVal === 4 || str_contains($puestoUpper, 'INGENIER') || str_contains($puestoUpper, 'PROYECTO')) {
        $avatarImg = file_exists(public_path('images/Light_Icons/Perfiles/Ingenieria_Profile-Light.png'))
            ? asset('images/Light_Icons/Perfiles/Ingenieria_Profile-Light.png')
            : asset('images/Color_Icons/Usuarios/usuario.png');
        $avatarAlt = 'Ingeniería';
    } elseif ($perfilVal === 6 || str_contains($puestoUpper, 'VENTA')) {
        $avatarImg = file_exists(public_path('images/Light_Icons/Perfiles/Ventas_Profile-Light.png'))
            ? asset('images/Light_Icons/Perfiles/Ventas_Profile-Light.png')
            : asset('images/Color_Icons/Usuarios/usuario.png');
        $avatarAlt = 'Ventas';
    } elseif ($perfilVal === 2 || str_contains($puestoUpper, 'ADMIN') || str_contains($puestoUpper, 'ASISTENTE DE DIRECCIÓN')) {
        $avatarImg = file_exists(public_path('images/Light_Icons/Perfiles/Administracion_Profile-Light.png'))
            ? asset('images/Light_Icons/Perfiles/Administracion_Profile-Light.png')
            : asset('images/Color_Icons/Usuarios/usuario.png');
        $avatarAlt = 'Administración';
    } elseif (str_contains($puestoUpper, 'AYUDANTE') || str_contains($puestoUpper, 'AUXILIAR') || str_contains($puestoUpper, 'ANALISTA') || str_contains($areaUpper, 'AYUDANTE')) {
        $avatarImg = asset('images/Color_Icons/Usuarios/ayudante_general.png');
        $avatarAlt = 'Ayudante General';
    } elseif (str_contains($puestoUpper, 'SOLDAD') || str_contains($puestoUpper, 'PTA') || str_contains($areaUpper, 'SOLDAD')) {
        $avatarImg = asset('images/Color_Icons/Usuarios/soldador.png');
        $avatarAlt = 'Soldador';
    } elseif (str_contains($puestoUpper, 'CENTRO') || str_contains($puestoUpper, 'MAQUINAD')) {
        $avatarImg = asset('images/Color_Icons/Usuarios/operador_centro_maquinado.png');
        $avatarAlt = 'Operador Centro de Maquinados';
    } elseif (str_contains($puestoUpper, 'TORNO') || str_contains($puestoUpper, 'CNC') || str_contains($puestoUpper, 'OPERADOR') || str_contains($puestoUpper, 'HERRAMENTISTA')) {
        $avatarImg = asset('images/Color_Icons/Usuarios/operador_cnc.png');
        $avatarAlt = 'Operador CNC';
    }
    $isLightAvatar = !empty($avatarImg) && str_contains($avatarImg, 'Light_Icons');
@endphp

<div
    class="org-node {{ $nodeTypeClass }} {{ $isInactive ? 'node-inactivo' : '' }}"
    data-nivel="{{ $nodeLevel }}"
    data-planta="{{ $user->planta ?? '' }}"
    data-turno="{{ $user->turno ?? '' }}"
    data-status="{{ $user->estatus ? 'activo' : 'inactivo' }}"
    data-area="{{ $areaLabel ?? '' }}"
    data-search="{{ strtolower($fullName . ' ' . $user->matricula . ' ' . $puesto . ' ' . ($areaLabel ?? '') . ' ' . ($user->planta ?? '') . ' ' . ($user->perfilInfo->nombre ?? '')) }}"
    title="{{ $fullName }} - {{ $puesto }} (Matrícula: {{ $user->matricula }})"
>
    {{-- Avatar / Imagen Asignada --}}
    <div class="org-avatar-wrapper">
        <div class="org-avatar-circle {{ $isLightAvatar ? 'is-light-avatar' : '' }}">
            @if($avatarImg)
                <img src="{{ $avatarImg }}" alt="{{ $avatarAlt }}" class="org-avatar-img" loading="lazy">
            @elseif(str_contains($puestoUpper, 'CALIDAD') || str_contains($puestoUpper, 'INSPECC'))
                <svg class="org-avatar-svg" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="32" cy="32" r="30" fill="#ccfbf1" />
                    <path d="M20 22C20 12 25 10 32 10C39 10 44 12 44 22C44 32 40 38 40 38H24C24 38 20 32 20 22Z" fill="#0f172a" />
                    <circle cx="32" cy="26" r="10" fill="#fcd34d" />
                    <path d="M18 54C18 44 24 40 32 40C40 40 46 44 46 54V60H18V54Z" fill="#0d9488" />
                </svg>
            @elseif(str_contains($puestoUpper, 'HERRAMENTISTA'))
                <svg class="org-avatar-svg" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="32" cy="32" r="30" fill="#ffedd5" />
                    <path d="M22 22C22 14 26 11 32 11C38 11 42 14 42 22C42 24 39 23 35 22C30 22 25 24 22 22Z" fill="#c2410c" />
                    <circle cx="32" cy="26" r="10" fill="#fde68a" />
                    <path d="M16 54C16 44 23 40 32 40C41 40 48 44 48 54V60H16V54Z" fill="#0f766e" />
                </svg>
            @else
                <svg class="org-avatar-svg" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="32" cy="32" r="30" fill="#f1f5f9" />
                    <path d="M22 22C22 14 26 12 32 12C38 12 42 14 42 22C42 24 38 23 35 22C30 22 25 24 22 22Z" fill="#334155" />
                    <circle cx="32" cy="26" r="10" fill="#fcd34d" />
                    <path d="M16 54C16 44 23 40 32 40C41 40 48 44 48 54V60H16V54Z" fill="#3b82f6" />
                </svg>
            @endif
        </div>
    </div>

    {{-- Nombre y Puesto --}}
    <div class="org-name">{{ $fullName }}</div>
    <div class="org-role">{{ $puesto }}</div>

    {{-- Tags / Meta --}}
    <div class="org-meta-tags">
        @if(!empty($user->planta))
            <span class="org-tag org-tag-planta">{{ $user->planta }}</span>
        @endif
        @if(!empty($user->turno))
            <span class="org-tag org-tag-turno">{{ $user->turno }}</span>
        @endif
        <span class="org-tag">#{{ $user->matricula }}</span>
        @if($perfilVal === 1 && !$isDirectorNode && !$isGerenteNode)
            <span class="org-tag org-tag-multivista" title="Cuenta con permisos de perfil Master">MULTI-VISTA</span>
        @endif
    </div>

    {{-- Si está inactivo, badge de ALERTA EN ROJO --}}
    @if($isInactive)
        <div class="badge-falta-alert">
            INACTIVO
        </div>
        @if(!empty($showReactivateBtn))
            <button
                type="button"
                class="btn-org-reactivate"
                data-user-id="{{ $user->id }}"
                data-user-name="{{ $fullName }}"
                data-action="{{ route('alta_usuario', $user->id) }}"
            >
                Reactivar Personal
            </button>
        @endif
    @endif
</div>
