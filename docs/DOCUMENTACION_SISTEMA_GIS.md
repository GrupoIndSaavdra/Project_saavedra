# Documentación Integral de Arquitectura y Flujo del Sistema — Project Saavedra

> **Sistema GIS (Grupo Industrial Saavedra)**  
> **Versión del Framework:** Laravel 10.x | PHP 8.3 | Livewire v3 | Tailwind CSS v3 & Design System GIS | MySQL (MariaDB)

---

## 1. Visión General del Sistema y Propósito

**Project Saavedra** es un sistema integral de tipo **ERP / MES (Manufacturing Execution System)** diseñado a medida para Grupo Industrial Saavedra (GIS). Su propósito es planificar, rastrear y validar con precisión milimétrica la fabricación de molduras metálicas para la industria del envase de vidrio (fabricación de moldes, fondos, bombillos, coronas, obturadores, embudos y piezas complementarias).

El sistema coordina tres mundos interconectados:
1. **Ingeniería y Fundición:** Recepción de hierro en bruto, revisión de planos técnicos (PDF/DWG), aprobación de pre-órdenes de modelos y gestión de rechazos (SCAR) con ciclo de reprocesos (`_R1`, `_R2`).
2. **Planta de Maquinados:** Ejecución secuencial de torneado, fresado CNC, soldadura (manual y PTA por arco transferido de plasma), rectificado y acabados, registrando tiempos, cotas nominales y tolerancias por pieza individual.
3. **Calidad y Despacho:** Metrología dimensional, inspección visual, liberación formal de piezas por QR y control de remisiones y salidas de producto terminado.

```mermaid
flowchart LR
    A["1. Alta de O.T. y Clases"] --> B["2. Fundición (Almacén y Calidad)"]
    B -->|Aprobado| C["3. Taller de Maquinado"]
    B -->|Rechazo SCAR| B1["Ciclo de Reproceso (_R1)"]
    B1 --> B
    C --> D["4. Soldadura PTA y Tracking QR"]
    D --> E["5. Calidad Final (Visual y Dimensional)"]
    E --> F["6. Liberación y Salida / Remisión"]
```

---

## 2. Variables de Configuración y Entorno (`.env`)

A continuación se detalla cada grupo de variables de entorno, su función, dónde se consume y su criticidad:

| Variable | Tipo / Ejemplo | Dónde se utiliza | Función y Relación en el Negocio |
|---|---|---|---|
| `APP_NAME` | String (`"Sistema GIS Saavedra"`) | Vistas Blade, emails, títulos | Identidad corporativa en layouts y cabeceras de correos. |
| `APP_ENV` | `local` / `production` | Core de Laravel | Controla si se muestran stack traces (`local`) o páginas de error controladas (`production`). |
| `APP_KEY` | `base64:...` | Encriptación de Laravel | Llave criptográfica para cookies de sesión, tokens CSRF y datos protegidos. |
| `APP_DEBUG` | `true` / `false` | Kernel y Manejador de Excepciones | Activa o apaga la pantalla de depuración Ignition. En producción DEBE ser `false`. |
| `APP_URL` | `http://127.0.0.1:8000` | URLs de correos, enlaces de PDFs y assets | Genera rutas absolutas hacia documentos descargables o notificaciones por email. |
| `DB_CONNECTION` | `mysql` | `config/database.php` | Motor relacional activo. |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `3306` | Conexión PDO | Puerto y dirección de MySQL (XAMPP localmente). |
| `DB_DATABASE` | `gis` | Migraciones, Eloquent, Servicios | Esquema relacional donde residen las 147 tablas del sistema. |
| `DB_USERNAME` / `DB_PASSWORD` | `root` / `""` | Credenciales PDO | Acceso administrativo a la base de datos. |
| `FILESYSTEM_DISK` | `local` | `FundicionPaths.php`, Storage | Determina que los planos, PDFs y DWGs se almacenen en `storage/app/DOCUMENTACION_GIS/`. |
| `MAIL_MAILER` | `smtp` o `log` | `config/mail.php`, Notificaciones | Protocolo de salida de correos. En local se usa `log` para no enviar correos accidentales. |
| `EMAIL_SISTEMAS` | Email | `WOController`, Alertas Fundición | Destinatario principal de alertas de sistemas y auditoría. |
| `EMAIL_ALMACEN_BASE` | Email | `AlmacenFundicionController` | Notificación de llegada de piezas de fundición y generación de pre-órdenes. |
| `EMAIL_INSPECCION` | Email | `CalidadFundicionController` | Avisos de inspección dimensional requerida o piezas listas para evaluar. |
| `EMAIL_PTA` | Email | `SoldaduraPTAController` | Notificaciones automáticas ante liberación de cordones PTA o segundas pasadas. |
| `REPORT_RECIPIENTS` | Lista de emails separados por coma | Cron / Reportes de producción | Destinatarios de los resúmenes consolidados de turnos y prioridades. |

---

## 3. Matriz de Perfiles y Control de Acceso (`perfil`)

El sistema utiliza perfiles numéricos en el modelo [`User`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/User.php) para controlar el acceso a módulos, botones y menús:

| Perfil | Rol | Alcance y Menús Visibles | Controladores Asociados |
|:---:|---|---|---|
| **`1`** | **Administrador** | Acceso total a usuarios, altas, bajas, configuración de prioridades, reportes de sistema y O.T. | [`UserController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/UserController.php), [`SystemLogController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/SystemLogController.php) |
| **`2`** | **Operador Maquinado** | Vista especializada de piso: captura de piezas maquinadas, cronometraje de inicio/fin, registro de cotas. Sin menú extendido. | [`ProcessProductionController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/ProcessProductionController.php), [`HerramientasTecamacController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/HerramientasTecamacController.php) |
| **`3`** | **Master** | Supervisión global. Menú multi-sección con pestañas completas: Administración, Calidad, Almacén, O.T., Fundición y PTA. | Todos los controladores del sistema. |
| **`4`** | **Calidad Fundición / Maquinados** | Dictamen de liberación de fundición, emisión de SCARs, inspección visual y dimensional con autosave de medidas. | [`CalidadFundicionController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/CalidadFundicionController.php), [`InspeccionVisualController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/InspeccionVisualController.php) |
| **`5`** | **Almacén** | Edición de O.T., control de inventarios, recepción de botes de soldadura por QR, subida de planos PDF/DWG. | [`AlmacenFundicionController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/AlmacenFundicionController.php), [`LiberarQRPlantaController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/LiberarQRPlantaController.php) |
| **`6`** | **Supervisor de Producción** | Asignación de prioridades, semaforización de pedidos, monitoreo de cuellos de botella y liberación de máquinas. | [`WOController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/WOController.php), [`PiecesOccupiedController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/PiecesOccupiedController.php) |
| **`8`** | **Calidad Soldadura / PTA** | Análisis de cordones PTA, registro de segundas pasadas y liberación especializada de recubrimientos duros. | [`SoldaduraPTAController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/SoldaduraPTAController.php), [`PtaResultsController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/PtaResultsController.php) |
| **`pta_temp`** | **Sesión Temporal PTA** | Vista acotada exclusivamente al flujo del procedimiento PTA en curso mediante QR. | [`EnvioPtaController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/EnvioPtaController.php) |

---

## 4. Modelos Eloquent y Mapa de Relaciones

El núcleo de datos está conformado por modelos centrales y modelos operativos satélites:

```mermaid
erDiagram
    ORDEN_TRABAJO ||--o{ CLASE : "tiene muchas"
    ORDEN_TRABAJO }o--|| MOLDURA : "pertenece a"
    ORDEN_TRABAJO ||--o{ SOLDADURA_PTA : "registra"
    CLASE ||--|| PROCESOS : "define operaciones"
    CLASE ||--o{ PIEZA : "produce piezas"
    PIEZA }o--|| USER : "operada por"
    PIEZA }o--|| USER : "liberada por"
    FUNDICION_HISTORY ||--o{ PRE_ORDEN_FUNDICION : "documentos"
    FUNDICION_HISTORY ||--o{ LIBERACION_MODELO_FUNDICION : "liberaciones"
    FUNDICION_HISTORY ||--o{ SCAR_MODELO : "rechazos"
    SOLDADURA_LOTE ||--o{ SOLDADURA_BOTE : "contiene botes"
    SOLDADURA_BOTE ||--o{ SOLDADURA_RECEPCION_PLANTA : "trazabilidad QR"
```

### Principales Modelos y sus Campos Clave:

#### 1. [`Orden_trabajo`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/Orden_trabajo.php) (`orden_trabajo`)
* **ID:** `string` (ej. `'12540'`). No auto-incremental, representa la O.T. oficial del cliente.
* **Campos:** `cliente`, `nombre_producto`, `cantidad`, `prioridad`, `fecha_entrega_fundicion`, `semana_entrega_cliente`, `material`.
* **Relaciones:**
  * `moldura()`: `belongsTo(Moldura::class, 'id_moldura')`
  * `clases()`: `hasMany(Clase::class, 'id_ot')`
  * `ptaResultados()`: `hasMany(PtaResultado::class, 'ot_id')`
  * `soldaduraPTA()`: `hasMany(SoldaduraPTA::class, 'id_ot')`

#### 2. [`Clase`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/Clase.php) (`clases`)
* **Propósito:** Representa la categoría de pieza de moldura dentro de una O.T. (MOLDE, FONDO, BOMBILLO, CORONA, etc.). Normalizada mediante [`config/global_classes.php`](file:///c:/Users/braya/Desktop/Project_saavedra/config/global_classes.php).
* **Campos:** `id_ot`, `nombre`, `material`, `proveedor`, `piezas` (cantidad solicitada), `finalizada`, `fecha_entrega_fundicion`.
* **Relaciones:**
  * `procesos()`: `hasOne(Procesos::class, 'id_clase')`
  * `piezas()`: `hasMany(Pieza::class, 'id_clase')`
  * `fechasProcesos()`: `hasMany(Fecha_proceso::class, 'clase')`

#### 3. [`Procesos`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/Procesos.php) (`procesos`)
* **Propósito:** Matriz booleana de operaciones que aplican a una clase determinada.
* **Columnas de proceso (Flags 0 ó 1):**
  * `cepillado`, `desbaste_exterior`, `revision_laterales`, `pOperacion`, `barreno_maniobra`, `sOperacion`, `soldadura`, `soldaduraPTA`, `rectificado`, `asentado`, `calificado`, `acabadoBombillo`, `acabadoMolde`, `barreno_profundidad`, `cavidades`, `copiado`, `offSet`, `palomas`, `rebajes`, `grabado`, `embudoCM`, `primeraOperacionCabezaSoplo`, `segundaOperacionCabezaSoplo`.

#### 4. [`Pieza`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/Pieza.php) (`piezas`)
* **Propósito:** Registro de cada pieza física individual durante su maquinado y liberación.
* **Campos:** `id_ot`, `id_clase`, `n_pieza`, `id_operador`, `maquina`, `proceso`, `error`, `liberacion` (0=Pendiente, 1=Aprobada, 2=Rechazada), `user_liberacion`, `fecha_liberacion`, `observacion_liberacion`.
* **Relaciones:**
  * `operador()`: `belongsTo(User::class, 'id_operador', 'matricula')`
  * `liberador()`: `belongsTo(User::class, 'user_liberacion', 'matricula')`
  * `clase()`: `belongsTo(Clase::class, 'id_clase')`
  * `ordenTrabajo()`: `belongsTo(Orden_trabajo::class, 'id_ot')`

---

## 5. El Patrón de Tablas Cuádruple de Maquinado

Para cada operación de maquinado en el taller existe un estándar arquitectónico de 4 tablas coordinadas:

| Componente | Nomenclatura | Propósito | Ejemplo con *Cepillado* |
|---|---|---|---|
| **1. Cabecera del Proceso** | `<Proceso>` | Registro de activación de la operación para la O.T. | `cepillado` / [`Cepillado`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/Cepillado.php) |
| **2. Pieza Individual** | `<Proceso>_pza` o `Pza_<proceso>` | Tiempos de inicio/fin, máquina, operador y status de cada pieza física. | `pza_cepillado` / [`Pza_cepillado`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/Pza_cepillado.php) |
| **3. Cotas Nominales** | `<Proceso>_cnominal` | Medidas teóricas de ingeniería indicadas en el plano (ej. Cota A = 125.40 mm). | `cepillado_cnominal` / [`Cepillado_cnominal`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/Cepillado_cnominal.php) |
| **4. Tolerancias** | `<Proceso>_tolerancia` | Límites permitidos superior e inferior (+/-) para cada cota. | `cepillado_tolerancia` / [`Cepillado_tolerancia`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/Cepillado_tolerancia.php) |

> **Operaciones que implementan este patrón:**  
> Cepillado, Desbaste Exterior, Cavidades, Copiado, Acabado Molde, Acabado Bombillo, Barreno Maniobra, Barreno Profundidad, Candado Obturador, Embudo CM, OffSet, Palomas, Rebajes, Revisión Calificado, Revisiones Laterales, Primera y Segunda Operación de Cabeza de Soplo, Primera y Segunda Operación de Soldadura.

---

## 6. Módulos y Flujo de Trabajo (Inicio a Fin)

```mermaid
sequenceDiagram
    autonumber
    actor Sup as Supervisor (Perfil 1/6)
    actor Alm as Almacén Fundición (Perfil 5)
    actor Cal as Calidad Fundición (Perfil 4)
    actor Ope as Operador Maquinado (Perfil 2)
    actor Pta as Inspector PTA (Perfil 8)
    actor CalF as Calidad Maquinados (Perfil 4)

    Sup->>Alm: Crea Orden de Trabajo (OT) con Clases y Moldura
    Alm->>Alm: Sube Planos PDF/DWG y Ayudas Visuales
    Alm->>Cal: Emite Pre-Orden de Fabricación de Modelo (PFM)
    alt Aprobación
        Cal->>Alm: Dictamen APROBADO (Liberación Modelo)
        Alm->>Sup: Emite Pre-Orden de Casting al Proveedor
    else Rechazo
        Cal->>Sup: Emite SCAR y Notifica Reproceso (_R1)
    end
    Sup->>Ope: Libera O.T. a Taller de Maquinado
    Ope->>Ope: Realiza Maquinado (Desbaste, Cepillado, Cavidades)
    opt Requiere Recubrimiento PTA
        Ope->>Pta: Envía a cabina PTA con lote de polvo QR
        Pta->>Ope: Registra cordón y libera cordón PTA
    end
    Ope->>CalF: Finaliza maquinado de piezas
    CalF->>CalF: Inspección Visual y Dimensional (Autosave Cotas)
    CalF->>Sup: Emite Remisión y Certificado de Salida
```

### Fase 1: Creación de la O.T. y Configuración
* **Controlador:** [`WOController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/WOController.php) (`createMasterWO`, `storeMasterWO`).
* **Vistas:** `wo_views/create_master_wo.blade.php`.
* **Acciones:**
  * Se registra la O.T. con número identificador, cliente y moldura.
  * Se agregan las clases de piezas y la cantidad requerida.
  * Se genera automáticamente el registro en la tabla `procesos` activando las operaciones correspondientes.

### Fase 2: Almacén y Calidad de Fundición
* **Controladores:** [`AlmacenFundicionController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/AlmacenFundicionController.php), [`CalidadFundicionController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/CalidadFundicionController.php).
* **Servicios Clave:**
  * [`FundicionPaths.php`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Services/FundicionPaths.php): Gestiona la estructura física en disco dentro de `storage/app/DOCUMENTACION_GIS/` separando dibujos, formatos de liberación, documentos aprobados y rechazados.
  * [`FundicionStateService.php`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Services/FundicionStateService.php): Máquina de estados (FSM) que calcula los badges y colores de estado (recibido, pre-orden enviada, en revisión de calidad, casting aprobado o reproceso).
* **Ciclo de Reprocesos (`_R1`):**
  * Si Calidad detecta no-conformidad en una clase, emite un SCAR ([`ScarModelo`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/ScarModelo.php)).
  * Se genera una O.T. hija con sufijo (ej. `12540_R1`).
  * Siguiendo [`skills/rework_cycle_skill.md`](file:///c:/Users/braya/Desktop/Project_saavedra/skills/rework_cycle_skill.md), se aíslan **únicamente** las clases rechazadas, preservando intactas las clases ya aprobadas en la O.T. base.

### Fase 3: Taller de Maquinado y Metrología en Piso
* **Controladores:** [`ProcessProductionController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/ProcessProductionController.php), [`ProgresoProcesosController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/ProgresoProcesosController.php), [`PiecesOccupiedController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/PiecesOccupiedController.php).
* **Flujo Operativo:**
  1. El operador ingresa su matrícula en el puesto de maquinado.
  2. Selecciona la O.T., la clase y la operación activa.
  3. La interfaz precarga las cotas nominales y sus tolerancias.
  4. El sistema inicia el cronómetro de la pieza ([`User::$prod_start_at`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/User.php)).
  5. Al concluir, el operador captura las medidas reales tomadas con micrómetro/vernier; el sistema valida automáticamente si la cota está dentro de tolerancia o fuera de rango (error).

### Fase 4: Soldadura Especializada (PTA) y Trazabilidad por Códigos QR
* **Controladores:** [`SoldaduraPTAController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/SoldaduraPTAController.php), [`TrackingSoldaduraController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/TrackingSoldaduraController.php), [`GenerarQRLoteController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/GenerarQRLoteController.php), [`LiberarQRPlantaController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/LiberarQRPlantaController.php).
* **Trazabilidad QR:**
  * Cada lote de polvo de soldadura ([`SoldaduraLote`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/SoldaduraLote.php)) recibe un QR maestro.
  * Cada bote individual ([`SoldaduraBote`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/SoldaduraBote.php)) cuenta con su propio QR individual.
  * Al ingresar a planta, el operador escanea el bote mediante el lector físico; se registra recepción, entrega a máquina y devolución de sobrantes.

### Fase 5: Calidad Final, Salidas y Remisiones
* **Controladores:** [`InspeccionVisualController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/InspeccionVisualController.php), [`InspeccionDimensionalController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/InspeccionDimensionalController.php), [`RInternoSalidasController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/RInternoSalidasController.php), [`PzasLiberadasController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/PzasLiberadasController.php).
* **Capacidades:**
  * **Autosave en tiempo real:** Medidas capturadas se guardan asíncronamente vía AJAX con transacciones `DB::beginTransaction()`.
  * **Exportación de Documentos:** Generación automática de certificados en PDF mediante DomPDF y hojas de inspección en Excel.
  * **Remisiones y Parcialidades:** Control de piezas enviadas en parcialidades al cliente final ([`RemisionOt`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/RemisionOt.php), [`ParcialidadOt`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/ParcialidadOt.php)).

### Fase 6: Almacén de Herramientas (Planta Tecámac)
* **Controlador:** [`HerramientasTecamacController`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Http/Controllers/HerramientasTecamacController.php).
* **Modelos:** [`HerramientaTecamac`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/HerramientaTecamac.php), [`HerramientaImagen`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/HerramientaImagen.php).
* **Propósito:** Administración de inventario de insertos de carburo, portaherramientas y consumibles en Tecámac, incluyendo fotos de las herramientas, stock mínimo, alertas de desabasto y actualización dinámica de existencias sin recarga de página.

---

## 7. Catálogo Centralizado de Iconos y Helpers

El sistema no utiliza rutas de imágenes hardcodeadas; implementa un catálogo centralizado configurado en `config/icons.php`:

* **En Blade:**  
  `{{ icon('aprobado') }}` o `<x-icon name="dwg" />`
* **En JavaScript:**  
  `window.getIcon('alerta')` (alimentado desde `@json(icon_map())` en el layout)
* **Helpers Globales (`app/helpers.php`):**
  * `icon_path(string $key, ?string $default)`: Retorna la ruta relativa en disco/public.
  * `icon(string $key, ?string $default)`: Retorna la URL pública generada con `asset()`.
  * `icon_map()`: Genera el mapa asociativo completo para inyectar en JS.

---

## 8. Seguridad y Estándares de Código Obligatorios

1. **Transacciones Atómicas de Base de Datos:**  
   Toda operación multi-tabla DEBE estar protegida con `DB::beginTransaction()`, `DB::commit()` y `DB::rollBack()` con registro contextual en `Log::error()` y en el modelo [`SystemLog`](file:///c:/Users/braya/Desktop/Project_saavedra/app/Models/SystemLog.php).
2. **Consultas Seguras con 4 Argumentos en Eloquent:**  
   Para evitar ambigüedades lógicas en SQL:  
   `->where('columna', '=', $valor, 'and')`
3. **Eficiencia en Tablas Masivas:**  
   En tablas de millones de lecturas (`piezas`, `system_logs`), está prohibido usar `->get()` directo; se debe usar siempre `chunk(200, ...)` o `lazyById()`.
4. **Protección CSRF:**  
   * `@csrf` obligatorio en formularios Blade.
   * Header `'X-CSRF-TOKEN'` inyectado en cada llamada `fetch()` de JavaScript.
5. **Cero URLs Hardcodeadas en JavaScript:**  
   Las rutas se inyectan en `window.routes` desde Blade usando `@json(route('modulo.accion'))`.
6. **Design System GIS:**  
   * Botones: `.btns` (verde acción), `.btns.blue` (azul consulta), `.btns.danger` (rojo peligro).
   * Contenedores: `.glass-panel` (fondo translúcido con desenfoque de 24px) y `.gis-table`.
