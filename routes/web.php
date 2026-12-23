<?php
use App\Http\Controllers\ClassController;
use App\Http\Controllers\DatosProduccionController;
use App\Http\Controllers\DibujosPdfController;
use App\Http\Controllers\PriorityDocumentsController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\SystemLogController;
use App\Http\Controllers\ProgresoProcesosController;
use App\Http\Controllers\PzasGeneralesController;
use App\Http\Controllers\PzasLiberadasController;
use App\Http\Controllers\tiemposProduccionController;
use App\Http\Controllers\MachinesController;
use App\Http\Controllers\MoldingController;
use App\Http\Controllers\ProcessesController;
use App\Http\Controllers\ProcessProductionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WOController;
use App\Http\Controllers\AlmacenWOController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TrackingSoldaduraController;
use App\Http\Controllers\GenerarQRLoteController;
use App\Http\Controllers\GenerarQRIndividualController;
use App\Http\Controllers\LiberarQRPlantaController;
use App\Http\Controllers\RegenerarQRController;
use App\Http\Controllers\ReporteProduccionController;
use App\Http\Controllers\EnvioPtaController;
// use App\Http\Controllers\CalidadDashboardController;
// use App\Http\Controllers\MeasurementsWebController;
use App\Http\Controllers\PtaResultsController;
use App\Http\Controllers\HerramientasTecamacController;
use App\Http\Controllers\ProgramasCncController;
use App\Http\Controllers\RInternoSalidasController;
use App\Http\Controllers\InspeccionVisualController;
use App\Http\Controllers\InspeccionDimensionalController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\CatalogoClasesProcesosController;
use App\Http\Controllers\FormatoController;
/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/


Route::get('/', [HomeController::class, 'index'])->name('home');

//Ruta para el controlador LogoutController
Route::get('/logout', [LogoutController::class, 'logout'])->name('logout');

//Grupo de rutas para el controlador LoginController
Route::controller(LoginController::class)->group(function () {
    Route::get('/login', 'show')->name('login');
    Route::post('/login', 'login')->name('loginUser');
    Route::get('/auth/handoff', 'handoff')->name('auth.handoff');
});

//Grupo de rutas para el controlador de ver usuarios (Solo Master, Administrador y Sistemas)
Route::middleware(['auth', 'perfil:1,2,10'])->controller(UserController::class)->group(function () {
    Route::get('/users', 'show')->name('users'); //Vista de usuarios activos
    Route::get('/users/inactivos', 'inactivos')->name('users.inactivos'); //Vista de usuarios inactivos
    Route::get('/users/organigrama', 'organigrama')->name('users.organigrama'); //Vista de organigrama (activos)
    Route::get('/users/organigrama/inactivos', 'organigramaInactivos')->name('users.organigrama.inactivos'); //Vista de personal inactivo
    Route::get('/users/create', 'create')->name('createUser'); //Vista de crear usuario
    Route::post('/users/create/store', 'store')->name('storeUser');
    Route::get('/users/recoverPassword', 'showRecoverPassword')->name('recoverPassword'); //Vista recuperar contraseña
    Route::post('/users/recoverPassword', 'recoverPassword')->name('recover'); //Recuperar contraseña

    Route::post('/alta-usuario/{id}', 'altaUsuario')->name('alta_usuario');
    Route::post('/baja-usuario/{id}', 'bajaUsuario')->name('baja_usuario');
    Route::delete('/eliminar-usuario/{id}', 'eliminarUsuario')->name('eliminar_usuario');
    Route::post('/users/{id}', 'updateUsuario')->name('update_usuario');
});

//Grupo de ruta para el controlador MolduraController (Master, Admin, Supervisor, Ventas, Sistemas)
Route::middleware(['auth', 'perfil:1,2,3,5,6,10'])->controller(MoldingController::class)->group(function () {
    Route::get('/createMolding', 'create')->name('createMolding'); //Vista registrar moldura
    Route::post('/createMolding/storeMolding', 'store')->name('storeMolding'); //Registrar moldura
    Route::get('/editMolding', 'edit')->name('editMolding'); //Vista editar moldura
    Route::post('/editMolding/update', 'update')->name('updateMolding'); //Actualizar moldura
    Route::get('/deleteMolding/{id}', 'destroy')->name('deleteMolding'); //Eliminar moldura
});

//Grupo de ruta para el controlador OTController
Route::controller(WOController::class)->group(function () {
    Route::get('/manageWO', 'manage')->name('manageWO');
    Route::post('/storeWO', 'store')->name('storeWO');
    Route::middleware(['auth', 'perfil:1,2,3,5,6,10'])->group(function () {
        Route::get('/master/createWO', 'createMasterWO')->name('createMasterWO');
        Route::post('/master/storeWO', 'storeMasterWO')->name('storeMasterWO');
        Route::post('/master/updateWO', 'updateMasterWO')->name('updateMasterWO');
    });
    Route::middleware(['auth', 'perfil:1,2,3,4,5,6,7,8,10'])->group(function () {
        Route::get('/master/prioridades', 'prioritiesView')->name('master.priorities');
        Route::get('/master/prioridades/seguimiento', 'prioritiesTrackingView')->name('master.priorities.tracking');
        Route::get('/master/prioridades/archivos/disponibilidad', [PriorityDocumentsController::class, 'availability'])
            ->name('master.priorities.documents.availability');
        Route::get('/master/prioridades/{ot}/archivos', [PriorityDocumentsController::class, 'index'])
            ->name('master.priorities.documents');
        Route::get('/master/prioridades/{ot}/archivos/versiones/{type}/{report}', [PriorityDocumentsController::class, 'reportVersions'])
            ->whereIn('type', ['volumetricos', 'dimensionales', 'salidas'])->whereNumber('report')
            ->name('master.priorities.documents.versions');
        Route::get('/master/prioridades/{ot}/archivos/reportes/{type}', [PriorityDocumentsController::class, 'openProductionReport'])
            ->whereIn('type', ['piezas', 'pta'])
            ->name('master.priorities.documents.production');
        Route::get('/master/prioridades/{ot}/archivos/abrir', [PriorityDocumentsController::class, 'openDrawing'])
            ->middleware('signed')->name('master.priorities.documents.open');
        Route::get('/master/prioridades/pdf', 'downloadPrioritiesPdf')->name('master.priorities.pdf');
        Route::get('/master/prioridades/desactivadas', 'prioritiesDisabledView')->name('master.priorities.disabled');
        Route::get('/master/prioridades/desactivadas/pdf', 'downloadPrioritiesDisabledPdf')->name('master.priorities.disabled.pdf');
    });
    Route::middleware(['auth', 'perfil:1,6,10'])->group(function () {
        Route::post('/master/prioridades/autosave', 'autosavePriority')->name('master.priorities.autosave');
        Route::post('/master/prioridades/deactivate', 'deactivatePriorities')->name('master.priorities.deactivate');
        Route::post('/master/prioridades/reactivate', 'reactivatePriorities')->name('master.priorities.reactivate');
        Route::post('/master/prioridades/delete-permanent', 'deletePrioritiesPermanently')->name('master.priorities.delete_permanent');
        Route::get('/master/prioridades/download-backup-zip', 'downloadBackupZip')->name('master.priorities.download_backup_zip');
    });
    Route::get('/showWO/{workOrder}', 'show')->name('showWO');
    Route::get('/destroyWO/{wo}', 'destroy')->name('destroyWO');
    Route::get('/generatePDFWO/{wo}', 'generatePDF')->name('generatePDFWO');
    Route::middleware(['auth', 'perfil:1,2,3,4,5,6,7,8,10'])->group(function () {
        // Nueva vista oficial de Órdenes de Trabajo en Progreso
        Route::get('/piecesInProgress', [\App\Http\Controllers\PiecesInProgressBetaController::class, 'index'])->name('showPiecesInProgress');
        Route::get('/piecesInProgress/list', [\App\Http\Controllers\PiecesInProgressBetaController::class, 'list'])->name('piecesInProgress.beta.list');
        Route::get('/piecesInProgress/ot/{otId}', [\App\Http\Controllers\PiecesInProgressBetaController::class, 'show'])->name('piecesInProgress.beta.show');
        Route::get('/piecesInProgress/detail/{otId}', [\App\Http\Controllers\PiecesInProgressBetaController::class, 'detail'])->name('piecesInProgress.beta.detail');
        Route::redirect('/piecesInProgress/beta', '/piecesInProgress', 302)->name('piecesInProgress.beta');

        // Vista anterior oculta (respaldo accesible solo por URL directa)
        Route::get('/piecesInProgress/legacy', 'showViewPiecesInProgress')->name('showPiecesInProgress.legacy');

        Route::get('/finishOrder/{wOrderName}/{className}', 'finishOrder')->name('finishOrder'); //Finalizar pedido
        Route::get('/piecesInProgress/ptaCard/{otId}/{claseId}', 'getPtaCardData')->name('ptaCardData'); // AJAX endpoint para card PTA
        Route::get('/piecesInProgress/fundicionChecklist/{otId}/{className?}', 'getFundicionChecklist')->name('fundicionChecklistData'); // AJAX endpoint para checklist de fundición
        Route::get('/piecesInProgress/planeacionChecklist/{otId}', 'getPlaneacionChecklist')->name('planeacionChecklistData'); // AJAX endpoint para checklist de planeación
        Route::get('/piecesInProgress/termicoChecklist/{otId}', 'getTermicoChecklist')->name('termicoChecklistData'); // AJAX endpoint para checklist de tratamiento termico
        Route::get('/piecesInProgress/classesData/{otId}', 'getClassesData')->name('classesData');
        Route::post('/fundicion/updateFlag', 'markFundicionFlag')->name('fundicionUpdateFlag');
        Route::get('/piecesInProgress/priorityManager', 'showPriorityManager')->name('showPriorityManager'); // Vista panel de prioridades (perfiles 1 y 3)
        Route::post('/piecesInProgress/priorities', 'savePriorities')->name('savePriorities');               // AJAX: guardar nuevo orden de prioridades
    });

    Route::get('/wo/remision/{id}/serve', [AlmacenWOController::class, 'serveRemision'])->name('wo.remision.serve');
    Route::post('/wo/remision', [AlmacenWOController::class, 'storeRemision'])->name('wo.remision.store');
    Route::delete('/wo/remision/{id}', [AlmacenWOController::class, 'destroyRemision'])->name('wo.remision.destroy');
    Route::post('/wo/parcialidad', [AlmacenWOController::class, 'storeParcialidad'])->name('wo.parcialidad.store');
    Route::delete('/wo/parcialidad/{id}', [AlmacenWOController::class, 'destroyParcialidad'])->name('wo.parcialidad.destroy');
    Route::put('/wo/parcialidad/{id}', [AlmacenWOController::class, 'updateParcialidad'])->name('wo.parcialidad.update');

    // Rutas para Certificados de Fundición (Almacén)
    Route::post('/wo/certificado-fundicion', [AlmacenWOController::class, 'storeCertificadoFundicion'])->name('wo.certificado_fundicion.store');
    Route::get('/wo/certificado-fundicion/{id}/serve', [AlmacenWOController::class, 'serveCertificadoFundicion'])->name('wo.certificado_fundicion.serve');
    Route::delete('/wo/certificado-fundicion/{id}', [AlmacenWOController::class, 'destroyCertificadoFundicion'])->name('wo.certificado_fundicion.destroy');

    // Rutas para Tratamiento Térmico
    Route::post('/wo/tratamiento', [\App\Http\Controllers\TratamientoTermicoController::class, 'store'])->name('wo.tratamiento.store');
    Route::get('/wo/tratamiento/{id}/download', [\App\Http\Controllers\TratamientoTermicoController::class, 'download'])->name('wo.tratamiento.download');
    Route::delete('/wo/tratamiento/{id}', [\App\Http\Controllers\TratamientoTermicoController::class, 'destroy'])->name('wo.tratamiento.destroy');
    Route::put('/wo/tratamiento/{id}', [\App\Http\Controllers\TratamientoTermicoController::class, 'update'])->name('wo.tratamiento.update');
});

Route::controller(ClassController::class)->group(function () {
    Route::post('/saveClass', 'saveClass')->name('saveClass'); //Informacion sobre piezas agregadas
    Route::get('/destroyClass/{idClass}', 'destroy')->name('destroyClass'); //Eliminar clase
});

//Grupo de rutas para el controlador ProcesosController (Cotas Nominales y Tolerancias)
Route::middleware(['auth', 'perfil:1,3,5,8,10'])->controller(ProcessesController::class)->group(function () {
    Route::get('/cNominals', 'show_cNominalsView')->name('cNominals'); //Ruta para la interfaz de los procesos para editar las cotas nominales y tolerancias
    Route::post('/cNominals/store', 'storeCNominalsData')->name('storeCNominals'); //Ruta para la interfaz de los procesos para guardar las cotas nominales y tolerancias
});

Route::middleware(['auth', 'perfil:9,10'])->controller(ProcessProductionController::class)->group(function () {
    Route::get('/processProduction', 'show')->name('processProduction'); //Ruta para ver los procesos de producción
    Route::post('/processProduction/selected', 'storeHeaderdata')->name('headerdata'); //Ruta para ver los procesos de producción
    Route::get('/processProduction/format/{meta}/{process}/{edit}', 'showReportFormat')->name('showReportFormat'); //Ruta para ver los procesos de producción
    Route::post('/processProduction/verified', 'verifiedPasswordAdmin')->middleware('throttle:10,1')->name('verifiedPassword'); //Ruta para verificar la contraseña del administrador
    Route::post('/processProduction/editMeta', 'editMeta')->name('editMeta'); //Ruta para editar las metas
    Route::get('/processProduction/finishReport/{meta}', 'finishReport')->name('finishReport'); //Ruta para finalizar el reporte
    Route::post('/processProduction/storePiece', 'storePiece')->name('storePiece'); //Ruta para almacenar una pieza
    Route::post('/processProduction/selectAssembly', 'selectAssembly')->name('selectAssembly'); //Ruta para almacenar una pieza
    Route::post('/processProduction/editPieces', 'editPieces')->name('editPieces'); //Ruta para editar las piezas registradas
    Route::post('/processProduction/verifyQualityPassword', 'verifyQualityPassword')->middleware('throttle:10,1')->name('verifyQualityPassword'); //Ruta para verificar contraseña de calidad
    Route::post('/processProduction/releasePieces', 'releasePieces')->name('releasePieces'); //Ruta para liberar piezas
    Route::post('/processProduction/getPiecesForRelease', 'getPiecesForRelease')->name('getPiecesForRelease'); //Ruta para obtener piezas para liberación
});

//Ruta para ver el progreso de los procesos
Route::get('/progresoOT', [ProgresoProcesosController::class, 'show'])->name('verProcesos');

//Grupo de rutas para el controlador tiemposProduccionController (Catálogo de Tiempos — Solo Master, Supervisor y Sistemas)
Route::middleware(['auth', 'perfil:1,3,10'])->controller(tiemposProduccionController::class)->group(function () {
    Route::get('/tiemposProduccion/api/work-orders', 'listWorkOrders')->name('times.work_orders');
    Route::get('/tiemposProduccion/api/class/{claseId}', 'showClassTimes')->whereNumber('claseId')->name('times.class.show');
    Route::post('/tiemposProduccion/api/class/{claseId}', 'saveClassTimes')->whereNumber('claseId')->name('times.class.save');
    Route::get('/tiemposProduccion/api/templates', 'getTemplates')->name('times.templates.index');
    Route::post('/tiemposProduccion/api/templates', 'saveTemplate')->name('times.templates.save');
    Route::get('/tiemposProduccion/api/logs', 'listLogs')->name('times.logs');
    Route::get('/tiemposProduccion/{clase?}', 'show')->name('showTimes');
    Route::post('/tiemposProduccion', 'store')->name('storeTimes');
});

//Grupo de rutas para el controlador PzasGeneralesController
Route::controller(PzasGeneralesController::class)->group(function () {
    Route::get('/pieces', 'showPiecesReport_view')->name('showPiecesReport_view'); //Ruta para la vista general de piezas
    Route::match(['get', 'post'], '/pieces/search', 'getPiecesRequest')->name('searchPieces'); //Ruta para el controlador de piezas generales
    Route::get('/pieces/{pieces}/{process}/{profile}', 'showPiece')->name('chosenPiece'); //Vista de la pieza elegida
    Route::post('/getGamesFromOT', 'getGamesFromOT')->name('getGamesFromOT'); //Ruta para obtener juegos de una OT

    Route::get('/piezasMaquina', 'showVistaMaquina')->name('vistaPzasMaquina'); //Ruta para la vista de piezas por maquina
    Route::post('/piezasMaquina', 'showMachinesProcess')->name('showMachinesProcess'); //Ruta para ver los procesos de las maquinas

    Route::post('/pieces/verifyAdminPassword', 'verifyAdminPassword')->middleware('throttle:10,1')->name('verifyAdminPassword'); //Ruta para verificar contraseña de administrador
    Route::post('/pieces/getSoldaduraExtraInfo', 'getSoldaduraExtraInfo')->name('getSoldaduraExtraInfo'); //Ruta para obtener información extra de Soldadura
    Route::match(['get', 'post'], '/pieces/downloadSoldaduraExtraInfoPDF', 'downloadSoldaduraExtraInfoPDF')->name('downloadSoldaduraExtraInfoPDF'); //Ruta para descargar PDF de Soldadura
});

//Grupo de rutas para el controlador PzasLiberadasController
Route::controller(PzasLiberadasController::class)->group(function () {
    Route::get('/releasePieces', 'show')->name('showReleasePieces_view'); //Ruta para la vista de piezas para liberar
    Route::post('/pieces', 'getPiecesRequest')->name('piecesRelease'); //Ruta para ver los procesos de las maquinas
    Route::post('/piezasLiberar', 'liberar_rechazar')->name('liberar_rechazar'); //Ruta para liberar o rechazar
});
//Rutas para el controlador de DatosProduccionController (Master, Supervisor, Sistemas)
Route::middleware(['auth', 'perfil:1,3,10'])->controller(DatosProduccionController::class)->group(function () {
    Route::get('/productionData', 'index')->name('productionData'); //Vista de datos de producción
    Route::post('/productionData', 'show')->name('showProduccion'); //Vista de datos de producción
});

//Rutas para el controlador de MachinesController (Master, Supervisor, Sistemas; API compartida con Operador en processProduction)
Route::middleware(['auth', 'perfil:1,3,10'])->controller(MachinesController::class)->group(function () {
    Route::get('/machinesOccupied', 'show')->name('machinesOccupied'); //Vista de máquinas ocupadas
    Route::match(['get', 'post'], '/machinesOccupied/freeUp', 'freeUp')->name('freeUp'); //Desocupar máquina
});
Route::middleware(['auth', 'perfil:1,3,9,10'])->get('/machinesOccupied/api', [MachinesController::class, 'getOccupiedApi'])->name('machinesOccupiedApi');

// Rutas para Modificación de Reportes de Operadores y Contingencia de Fechas (Solo Master, Supervisor, Sistemas)
Route::middleware(['auth', 'perfil:1,3,10'])
    ->prefix('operator-reports')
    ->name('operatorReports.')
    ->controller(\App\Http\Controllers\OperatorReportsController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/list', 'listReports')->name('list');
        Route::get('/{metaId}/detail', 'showReportDetail')->whereNumber('metaId')->name('detail');
        Route::put('/{metaId}', 'updateReport')->whereNumber('metaId')->name('update');
        Route::delete('/{metaId}', 'deleteEmptyReport')->whereNumber('metaId')->name('delete');
        Route::get('/history', 'listHistory')->name('history');
        Route::get('/contingencies', 'listContingencies')->name('contingencies.list');
        Route::post('/contingencies', 'storeContingency')->name('contingencies.store');
        Route::post('/contingencies/{contingencyId}/revoke', 'revokeContingency')->whereNumber('contingencyId')->name('contingencies.revoke');
    });

//Rutas para el controlador de PiecesOccupiedController (Master, Supervisor, Diseño y Programación, Sistemas)
Route::middleware(['auth', 'perfil:1,3,5,10'])->controller(\App\Http\Controllers\PiecesOccupiedController::class)->group(function () {
    Route::get('/piecesOccupied', 'show')->name('piecesOccupied');
    Route::get('/piecesOccupied/classes', 'getClassesByOt')->name('piecesOccupied.classes');
    Route::post('/piecesOccupied/piecesByContext', 'getPiecesByContext')->name('piecesOccupied.piecesByContext');
    Route::post('/piecesOccupied/getPieces', 'getOccupiedPieces')->name('piecesOccupied.getPieces');
    Route::post('/piecesOccupied/freeUp', 'freeUp')->name('piecesOccupied.freeUp');
    Route::post('/piecesOccupied/freeUpBatch', 'freeUpBatch')->name('piecesOccupied.freeUpBatch');
    Route::post('/piecesOccupied/update', 'update')->name('piecesOccupied.update');
    Route::post('/piecesOccupied/destroy', 'destroy')->name('piecesOccupied.destroy');
    Route::post('/piecesOccupied/logs', 'getLogs')->name('piecesOccupied.logs');
});

/* ===========================
   Tracking Soldadura - NUEVO SISTEMA
=========================== */

Route::middleware(['auth', 'perfil:1,2,7,10'])->group(function () {
    Route::get('/trackingSoldadura', [TrackingSoldaduraController::class, 'index'])->name('trackingSoldadura.index');
    Route::post('/trackingSoldadura', [TrackingSoldaduraController::class, 'store'])->name('trackingSoldadura.store');
});

/* ===========================
   1. Generar QR por Lote
=========================== */

Route::middleware(['auth', 'perfil:1,2,7,10'])->group(function () {
    Route::get('/soldadura/generar-qr-lote', [GenerarQRLoteController::class, 'index'])
        ->name('soldadura.generarQRLote');

    Route::post('/soldadura/generar-qr-lote', [GenerarQRLoteController::class, 'store'])
        ->name('soldadura.generarQRLote.store');
});

/* ===========================
   2. Generar QRs Individuales
=========================== */

Route::middleware(['auth', 'perfil:1,2,7,10'])->group(function () {
    Route::get('/soldadura/generar-qr-individual', [GenerarQRIndividualController::class, 'index'])
        ->name('soldadura.generarQRIndividual');

    Route::post('/soldadura/generar-qr-individual', [GenerarQRIndividualController::class, 'store'])
        ->name('soldadura.generarQRIndividual.store');
});

/* ===========================
   3. Recepción de Soldadura en Planta (ENTRADA)
=========================== */

Route::middleware(['auth', 'perfil:1,2,7,10'])->group(function () {
    Route::get('/soldadura/recepcion-planta', [LiberarQRPlantaController::class, 'indexRecepcion'])
        ->name('soldadura.recepcionPlanta');

    Route::post('/soldadura/recepcion-planta/escanear', [LiberarQRPlantaController::class, 'escanearRecepcion'])
        ->name('soldadura.recepcionPlanta.escanear');

    Route::post('/soldadura/recepcion-planta/confirmar', [LiberarQRPlantaController::class, 'confirmarRecepcion'])
        ->name('soldadura.recepcionPlanta.confirmar');
});

/* ===========================
   4. Liberar Soldadura a Operadores (SALIDA)
=========================== */

Route::middleware(['auth', 'perfil:1,2,7,10'])->group(function () {
    Route::get('/soldadura/liberar-qr-planta', [LiberarQRPlantaController::class, 'index'])
        ->name('soldadura.liberarQRPlanta');

    Route::post('/soldadura/liberar-qr-planta/escanear', [LiberarQRPlantaController::class, 'escanear'])
        ->name('soldadura.liberarQRPlanta.escanear');

    Route::post('/soldadura/liberar-qr-planta/liberar', [LiberarQRPlantaController::class, 'liberar'])
        ->name('soldadura.liberarQRPlanta.liberar');
});

/* ===========================
   5. Regenerar QRs - Solo Administradores / Almacén / Sistemas
=========================== */

Route::middleware(['auth', 'perfil:1,2,7,10'])->group(function () {
    // Vista de verificación de contraseña
    Route::get('/soldadura/regenerar-qr', [RegenerarQRController::class, 'index'])
        ->name('soldadura.regenerarQR');

    // Verificar contraseña de administrador
    Route::post('/soldadura/regenerar-qr/verificar', [RegenerarQRController::class, 'verificarAcceso'])
        ->middleware('throttle:10,1')
        ->name('soldadura.regenerarQR.verificar');

    // Lista de lotes (después de verificación)
    Route::get('/soldadura/regenerar-qr/lista', [RegenerarQRController::class, 'listaLotes'])
        ->name('soldadura.regenerarQR.lista');

    // Descargar QR de lote
    Route::get('/soldadura/regenerar-qr/lote/{loteId}', [RegenerarQRController::class, 'regenerarQRLote'])
        ->name('soldadura.regenerarQRLote.descargar');

    // Descargar QRs individuales
    Route::get('/soldadura/regenerar-qr/individuales/{loteId}', [RegenerarQRController::class, 'regenerarQRIndividuales'])
        ->name('soldadura.regenerarQRIndividuales.descargar');

    // Cerrar sesión de administrador
    Route::get('/soldadura/regenerar-qr/cerrar', [RegenerarQRController::class, 'cerrarSesion'])
        ->name('soldadura.regenerarQR.cerrar');
});

/* ===========================
   Utilidades / Check Time
=========================== */
Route::get('/check-time', function () {
    return [
        'PHP timezone' => date_default_timezone_get(),
        'Laravel timezone' => config('app.timezone'),
        'Current time' => now()->toDateTimeString(),
    ];
});

/* ===========================
   Resultados y Análisis Soldadura PTA
=========================== */
Route::prefix('admin/pta')->name('pta.')->group(function () {
    // ── Rutas de Autenticación Temporal ──
    Route::post('/verify-temp-password', [App\Http\Controllers\PtaResultsController::class, 'verifyTempPassword'])->middleware('throttle:10,1')->name('verify_temp_password');
    Route::get('/close-temp-session', [App\Http\Controllers\PtaResultsController::class, 'closeTempSession'])->name('close_temp_session');

    Route::middleware(['pta.access'])->group(function () {
        // Vista formulario de resultados (operador / admin)
        Route::get('/results/{ot_id}', [PtaResultsController::class, 'index'])
            ->name('results');

        // Guardar / actualizar resultados
        Route::post('/results/{ot_id}', [PtaResultsController::class, 'store'])
            ->name('results.store');

        // Liberar o revocar liberación por administrador
        Route::put('/results/{id}/liberar', [PtaResultsController::class, 'update'])
            ->name('results.liberar');

        // Rechazar o quitar rechazo por administrador
        Route::put('/results/{id}/rechazar', [PtaResultsController::class, 'rechazar'])
            ->name('results.rechazar');

        // Análisis administrativo
        Route::get('/analysis', [PtaResultsController::class, 'analysis'])
            ->name('analysis');

        // Descargar PDF del análisis
        Route::get('/analysis/pdf', [PtaResultsController::class, 'analysisPDF'])
            ->name('analysis.pdf');

        // ── 2da Pasada — vista de edición diferida ──
        Route::get('/segunda-pasada', [PtaResultsController::class, 'segPasadaIndex'])
            ->name('segunda_pasada');
        Route::post('/segunda-pasada/update', [PtaResultsController::class, 'segPasadaUpdate'])
            ->name('segunda_pasada.update');
    });
});

/* ===========================
   Reporte General de Producción
=========================== */
Route::middleware(['auth', 'perfil:1,2,3,10'])->prefix('reportes')->name('reportes.')->group(function () {
    // Vista del formulario de re-envío manual
    Route::get('/reenvio', [ReporteProduccionController::class, 'showReenvio'])
        ->name('reenvio');

    // Acción POST: re-enviar correo manualmente
    Route::post('/reenviar', [ReporteProduccionController::class, 'reenviarCorreo'])
        ->name('produccion.reenviar');

});

// Acción GET: descargar PDF del reporte (fuera del grupo auth para mayor compatibilidad)
Route::get('/reportes/descargar-pdf/{fecha}', [ReporteProduccionController::class, 'descargarPDF'])
    ->name('reportes.descargar_pdf');

/* ===========================
   Envío de Reportes PTA
=========================== */
Route::middleware(['auth', 'perfil:1,2,3,10'])->prefix('reportes/pta')->name('reportes.pta')->group(function () {
    // Vista principal con selector OT/Clase + historial de envíos
    Route::get('/', [EnvioPtaController::class, 'index'])
        ->name('');

    // Acción POST: generar PDF y enviar correo
    Route::post('/enviar', [EnvioPtaController::class, 'enviar'])
        ->name('.enviar');
});

/* ===========================
   Módulo de Dibujos / Planos PDF (DIBUJOS_GIS)
=========================== */

Route::middleware(['auth'])->prefix('dibujos')->name('dibujos.')->group(function () {
    Route::get('/estructura', [DibujosPdfController::class, 'getStructure'])->name('estructura');
    Route::get('/archivos', [DibujosPdfController::class, 'getFiles'])->name('archivos');
    Route::get('/serve', [DibujosPdfController::class, 'serveFile'])->name('serve');
});

Route::middleware(['auth', 'perfil:1,3,4,5,10'])->prefix('dibujos')->name('dibujos.')->group(function () {

    // ── Vista de administración ──
    Route::get('/manage', [DibujosPdfController::class, 'showManage'])
        ->name('manage');

    // ── CRUD Administración ──
    Route::post('/createFolder', [DibujosPdfController::class, 'createFolder'])
        ->name('createFolder');

    Route::post('/upload', [DibujosPdfController::class, 'uploadPdf'])
        ->name('upload');

    Route::post('/delete', [DibujosPdfController::class, 'deletePdf'])
        ->name('delete');

    Route::post('/replace', [DibujosPdfController::class, 'replacePdf'])
        ->name('replace');

    // ── Log de auditoría (últimas 50 entradas) ──
    Route::get('/log', [DibujosPdfController::class, 'getLog'])->name('log');
    Route::post('/deleteFolder', [DibujosPdfController::class, 'deleteFolder'])->name('deleteFolder');
    Route::post('/deleteParent', [DibujosPdfController::class, 'deleteParent'])->name('deleteParent');
});
    
/* ===========================
   Módulo de Dibujos de Fundición (FUNDICION_GIS)
=========================== */

Route::middleware(['auth'])->prefix('fundicion')->name('fundicion.')->group(function () {
    Route::get('/estructura', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'getStructure'])->name('estructura');
    Route::get('/archivos', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'getFiles'])->name('archivos');
    Route::get('/total-archivos', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'getTotalFiles'])->name('total_archivos');
    Route::get('/serve', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'serveFile'])->name('serve');
});

Route::middleware(['auth', 'perfil:1,3,4,5,10'])->prefix('fundicion')->name('fundicion.')->group(function () {
    Route::get('/manage', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'showManage'])->name('manage');
    
    Route::post('/createFolder', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'createFolder'])->name('createFolder');
    Route::post('/upload', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'uploadPdf'])->name('upload');
    Route::post('/send-alert', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'sendEmailAlert'])->name('send_alert');
    Route::post('/save-ayudas', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'saveAyudas'])->name('save_ayudas');
    Route::post('/unlink-ayudas', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'unlinkAyudas'])->name('unlink_ayudas');
    Route::post('/delete', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'deletePdf'])->name('delete');
    Route::post('/replace', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'replacePdf'])->name('replace');
    Route::get('/log', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'getLog'])->name('log');
    Route::post('/deleteFolder', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'deleteFolder'])->name('deleteFolder');
    Route::post('/deleteParent', [\App\Http\Controllers\DibujosFundicionPdfController::class, 'deleteParent'])->name('deleteParent');
});

/* ===========================
   Módulo de Programas CNC (PROGRAMAS_MAQUINADOS)
=========================== */

// ── Rutas de lectura autenticadas ──
Route::middleware(['auth'])->prefix('programas')->name('programas.')->group(function () {
    Route::get('/estructura',       [ProgramasCncController::class, 'getStructure'])->name('estructura');
    Route::get('/archivos',         [ProgramasCncController::class, 'getFiles'])->name('archivos');
    Route::get('/serve',            [ProgramasCncController::class, 'serveFile'])->name('serve');
    Route::get('/procesos-clase',   [ProgramasCncController::class, 'getProcesosForClase'])->name('procesos_clase');
});

// ── Rutas protegidas (CRUD, Master/Supervisor/Diseño/Sistemas) ──
Route::middleware(['auth', 'perfil:1,3,5,10'])->prefix('programas')->name('programas.')->group(function () {
    Route::get('/manage',           [ProgramasCncController::class, 'showManage'])->name('manage');
    Route::get('/log',              [ProgramasCncController::class, 'getLog'])->name('log');
    Route::post('/createFolder',    [ProgramasCncController::class, 'createFolder'])->name('createFolder');
    Route::post('/upload',          [ProgramasCncController::class, 'uploadProgram'])->name('upload');
    Route::post('/delete',          [ProgramasCncController::class, 'deleteProgram'])->name('delete');
    Route::post('/deleteFolder',    [ProgramasCncController::class, 'deleteFolder'])->name('deleteFolder');
    Route::post('/deleteParent',    [ProgramasCncController::class, 'deleteParent'])->name('deleteParent');
});

// ── Programas de Soldadura PTA (PROGRAMAS_SOLDADURA_PTA) ──
Route::middleware(['auth'])->prefix('pta/programas')->name('pta.programas.')->group(function () {
    Route::get('/listar',   [\App\Http\Controllers\SoldaduraPTAController::class, 'listPrograms'])->name('list');
    Route::post('/subir',   [\App\Http\Controllers\SoldaduraPTAController::class, 'uploadProgram'])->name('upload');
    Route::post('/asignar', [\App\Http\Controllers\SoldaduraPTAController::class, 'assignProgram'])->name('assign');
});

/* ===========================
   Vista Almacén — Dibujos de Fundición
   Acceso: Departamentos de Almacén únicamente.
=========================== */
Route::middleware(['auth', 'perfil:1,2,7,10'])->prefix('almacen/fundicion')->name('almacen.fundicion.')->group(function () {
    // Vista principal con tabla histórica + buscador + filtros de fecha
    Route::get('/', [\App\Http\Controllers\AlmacenFundicionController::class, 'index'])
        ->name('index');

    // API: lista de archivos de una OT desde FUNDICION_ALMACEN
    Route::get('/archivos', [\App\Http\Controllers\AlmacenFundicionController::class, 'getFiles'])
        ->name('archivos');

    // API: Comparación de cambios pendientes
    Route::get('/pending-comparison', [\App\Http\Controllers\AlmacenFundicionController::class, 'getPendingChangesComparison'])
        ->name('pending_comparison');

    // API: Resolver cambios pendientes
    Route::post('/resolve-changes', [\App\Http\Controllers\AlmacenFundicionController::class, 'resolvePendingChanges'])
        ->name('resolve_changes');

    // Servir PDF protegido desde el directorio aislado
    Route::get('/serve', [\App\Http\Controllers\AlmacenFundicionController::class, 'serveFile'])
        ->name('serve');

    // Eliminar PDF (Otros documentos / preordenes)
    Route::post('/delete-file', [\App\Http\Controllers\AlmacenFundicionController::class, 'deleteFile'])
        ->name('deleteFile');

    // --- NUEVAS RUTAS: Control de Modelos ---
    Route::post('/confirmar-modelo', [\App\Http\Controllers\AlmacenFundicionController::class, 'updateModelStatus'])
        ->name('confirmarModelo');

    Route::get('/ot-data', [\App\Http\Controllers\AlmacenFundicionController::class, 'getOtData'])
        ->name('getOtData');

    Route::get('/pending-preordenes', [\App\Http\Controllers\AlmacenFundicionController::class, 'getPendingPreOrdenes'])
        ->name('getPendingPreOrdenes');

    Route::post('/store-preorden', [\App\Http\Controllers\AlmacenFundicionController::class, 'storePreOrden'])
        ->name('storePreOrden');

    Route::post('/send-email-preorden', [\App\Http\Controllers\AlmacenFundicionController::class, 'sendEmailPreOrden'])
        ->name('sendEmailPreOrden');

    Route::post('/confirmar-recepcion-rechazo', [\App\Http\Controllers\AlmacenFundicionController::class, 'confirmarRecepcionRechazo'])
        ->name('confirmarRecepcionRechazo');

    Route::post('/iniciar-casting', [\App\Http\Controllers\AlmacenFundicionController::class, 'iniciarCasting'])
        ->name('iniciarCasting');

    Route::post('/procesar-rechazos', [\App\Http\Controllers\AlmacenFundicionController::class, 'procesarRechazos'])
        ->name('procesarRechazos');
});

/* ===========================
   Vista Calidad — Dibujos de Fundición
   Acceso: Departamentos de Calidad únicamente.
=========================== */
Route::middleware(['auth', 'perfil:1,8,10'])->prefix('calidad/fundicion')->name('calidad.fundicion.')->group(function () {
    // Vista principal con tabla histórica + buscador + filtros de fecha
    Route::get('/', [\App\Http\Controllers\CalidadFundicionController::class, 'index'])
        ->name('index');

    // API: lista de archivos de una OT
    Route::get('/archivos', [\App\Http\Controllers\CalidadFundicionController::class, 'getFiles'])
        ->name('archivos');

    // Servir PDF protegido
    Route::get('/serve', [\App\Http\Controllers\CalidadFundicionController::class, 'serveFile'])
        ->name('serve');

    // Eliminar PDF
    Route::post('/delete-file', [\App\Http\Controllers\CalidadFundicionController::class, 'deleteFile'])
        ->name('deleteFile');

    // --- RUTAS: Liberacion de Modelos (Calidad) ---
    Route::get('/liberacion', [\App\Http\Controllers\CalidadFundicionController::class, 'getLiberacion'])
        ->name('getLiberacion');

    Route::post('/submit-liberacion', [\App\Http\Controllers\CalidadFundicionController::class, 'submitLiberacion'])
        ->name('submitLiberacion');

    Route::post('/generate-scar', [\App\Http\Controllers\CalidadFundicionController::class, 'generateScar'])
        ->name('generateScar');

    Route::get('/get-scar', [\App\Http\Controllers\CalidadFundicionController::class, 'getScar'])
        ->name('getScar');

    Route::post('/send-scar-alert', [\App\Http\Controllers\CalidadFundicionController::class, 'sendScarAlert'])
        ->name('sendScarAlert');

    Route::post('/enviar-alerta-liberacion', [\App\Http\Controllers\CalidadFundicionController::class, 'enviarAlertaLiberacion'])
        ->name('enviarAlertaLiberacion');
});

/* ===========================
   Módulo de Manuales (MANUALES_GIS)
=========================== */

Route::middleware(['auth'])->prefix('manuales')->name('manuales.')->group(function () {
    Route::get('/estructura', [\App\Http\Controllers\ManualesPdfController::class, 'getStructure'])->name('estructura');
    Route::get('/archivos', [\App\Http\Controllers\ManualesPdfController::class, 'getFiles'])->name('archivos');
    Route::get('/serve', [\App\Http\Controllers\ManualesPdfController::class, 'serveFile'])->name('serve');
});

Route::middleware(['auth', 'perfil:1,3,4,5,10'])->prefix('manuales')->name('manuales.')->group(function () {
    Route::get('/manage', [\App\Http\Controllers\ManualesPdfController::class, 'showManage'])->name('manage');
    
    Route::post('/createFolder', [\App\Http\Controllers\ManualesPdfController::class, 'createFolder'])->name('createFolder');
    Route::post('/upload', [\App\Http\Controllers\ManualesPdfController::class, 'uploadPdf'])->name('upload');
    Route::post('/delete', [\App\Http\Controllers\ManualesPdfController::class, 'deletePdf'])->name('delete');
    Route::post('/replace', [\App\Http\Controllers\ManualesPdfController::class, 'replacePdf'])->name('replace');
    Route::get('/log', [\App\Http\Controllers\ManualesPdfController::class, 'getLog'])->name('log');
    Route::post('/deleteFolder', [\App\Http\Controllers\ManualesPdfController::class, 'deleteFolder'])->name('deleteFolder');
    Route::post('/deleteParent', [\App\Http\Controllers\ManualesPdfController::class, 'deleteFolder'])->name('deleteParent'); // Manuales solo tiene un nivel
});

/* ===========================
   Módulo de Ayudas Visuales (AYUDAS_GIS)
=========================== */

Route::middleware(['auth'])->prefix('ayudas')->name('ayudas.')->group(function () {
    Route::get('/estructura', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'getStructure'])->name('estructura');
    Route::get('/archivos', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'getFiles'])->name('archivos');
    Route::get('/serve', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'serveFile'])->name('serve');
});

Route::middleware(['auth', 'perfil:1,3,4,5,10'])->prefix('ayudas')->name('ayudas.')->group(function () {
    Route::get('/manage', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'showManage'])->name('manage');
    
    Route::post('/createFolder', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'createFolder'])->name('createFolder');
    Route::post('/upload', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'uploadPdf'])->name('upload');
    Route::post('/delete', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'deletePdf'])->name('delete');
    Route::post('/replace', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'replacePdf'])->name('replace');
    Route::get('/log', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'getLog'])->name('log');
    Route::post('/deleteFolder', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'deleteFolder'])->name('deleteFolder');
    Route::post('/deleteParent', [\App\Http\Controllers\AyudasVisualesPdfController::class, 'deleteParent'])->name('deleteParent');
});

/* ===========================
   Módulo de Ayudas Visuales (Fundición)
=========================== */

Route::middleware(['auth'])->prefix('ayudas_fundicion')->name('ayudas_fundicion.')->group(function () {
    Route::get('/estructura', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'getStructure'])->name('estructura');
    Route::get('/archivos', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'getFiles'])->name('archivos');
    Route::get('/serve', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'serveFile'])->name('serve');
});

Route::middleware(['auth', 'perfil:1,3,4,5,10'])->prefix('ayudas_fundicion')->name('ayudas_fundicion.')->group(function () {
    Route::get('/manage', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'showManage'])->name('manage');
    
    Route::post('/createFolder', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'createFolder'])->name('createFolder');
    Route::post('/upload', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'uploadPdf'])->name('upload');
    Route::post('/delete', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'deletePdf'])->name('delete');
    Route::post('/replace', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'replacePdf'])->name('replace');
    Route::get('/log', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'getLog'])->name('log');
    Route::post('/deleteFolder', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'deleteFolder'])->name('deleteFolder');
    Route::post('/deleteParent', [\App\Http\Controllers\AyudasVisualesFundicionPdfController::class, 'deleteParent'])->name('deleteParent');
});

//Rutas para la captura de medidas en el sistema web de metrología
// Route::prefix('metrology')->group(function () {
//     Route::get('/metaPzas', [CalidadDashboardController::class, 'index'])->name('calidadDashboard.index');

//     //Rutas para obtener y procesar datos de las piezas de la orden de trabajo de manera automatica
//     Route::get('/metaPzas/obtener', [CalidadDashboardController::class, 'automaticData'])->name('calidadDashboard.obtener');

//     #---------------- RUTAS SECUNDARIAS USADAS EN EL FLUJO ----------------#
//     Route::get('/measurements_web/OT/{workOrderId}', [MeasurementsWebController::class, 'searchInfoOt'])->name('searchInfoOt');
//     Route::post('/measurements_web/save_C_nominal', [MeasurementsWebController::class, 'register_C_Nominal'])->name('register_C_Nominal'); //Register nominal quotas and tolerances  of the piece in DB 
// });

// Logs Controller (Limitado a 60 peticiones por minuto para evitar saturación de red)
Route::middleware(['auth', 'throttle:60,1'])->group(function () {
    Route::get('/system-logs-report', [SystemLogController::class, 'index'])->name('systemLogsReport');
    Route::post('/system-logs', [SystemLogController::class, 'store'])->name('system.logs.store');
    Route::post('/system-logs/purge', [SystemLogController::class, 'purge'])->name('system.logs.purge');

    // Visor diagnóstico de laravel.log (exclusivo para perfil 1 Administrador y 3 Master)
    Route::get('/server-error-log', function () {
        if (!auth()->check() || !in_array((int) auth()->user()->perfil, [1, 3])) {
            abort(403, 'Acceso denegado');
        }
        $today = date('Y-m-d');
        $dailyPath = storage_path("logs/laravel-{$today}.log");
        $logPath = file_exists($dailyPath) ? $dailyPath : storage_path('logs/laravel.log');
        if (!file_exists($logPath)) {
            return response('No se encontró el archivo de log en ' . $logPath, 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $lines = @file($logPath);
        if ($lines === false || empty($lines)) {
            return response('El archivo de log está vacío.', 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $lastLines = array_slice($lines, -350);
        return response(implode('', $lastLines), 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    })->name('server.error.log');

    // Diagnóstico y mantenimiento del servidor (perfiles 1 Master, 2 Admin, 3 Supervisor, 10 Sistemas)
    Route::get('/server-maintenance/{action}', function (string $action) {
        if (!auth()->check() || !in_array((int) auth()->user()->perfil, [1, 2, 3, 10])) {
            abort(403, 'Acceso denegado');
        }
        $output = '';
        try {
            switch ($action) {
                case 'optimize-clear':
                    \Illuminate\Support\Facades\Artisan::call('optimize:clear');
                    $output = \Illuminate\Support\Facades\Artisan::output();
                    break;
                case 'storage-link':
                    \Illuminate\Support\Facades\Artisan::call('storage:link');
                    $output = \Illuminate\Support\Facades\Artisan::output();
                    break;
                case 'status':
                    $phpVer = PHP_VERSION;
                    $dbConn = \Illuminate\Support\Facades\DB::connection()->getPdo() ? 'Conectado OK' : 'Error';
                    $storageLinked = is_link(public_path('storage')) || file_exists(public_path('storage'));
                    $output = "PHP Version: {$phpVer}\nBase de Datos: {$dbConn}\nStorage Link (public/storage): " . ($storageLinked ? 'OK' : 'No link') . "\n";
                    break;
                default:
                    return response("Acción no reconocida.\nDisponibles: status, optimize-clear, storage-link", 400, ['Content-Type' => 'text/plain; charset=utf-8']);
            }
            return response($output, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error en server-maintenance: ' . $e->getMessage());
            $msg = config('app.debug') ? 'Error: ' . $e->getMessage() : 'Error interno al ejecutar la tarea de mantenimiento.';
            return response($msg, 500, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
    })->name('server.maintenance');
});

use App\Http\Controllers\ProductivityController;

// Monitoreo de Productividad (Alertas 3 Niveles)
Route::middleware(['auth'])->group(function () {
    Route::post('/productivity/ping', [ProductivityController::class, 'ping'])->name('productivity.ping');
    Route::post('/productivity/unlock', [ProductivityController::class, 'unlock'])->name('productivity.unlock');
});

/* ===========================
   Vista Calidad — Dibujos y Ayudas Visuales de Maquinados (Solo Lectura)
   Acceso: Calidad (4) y Administrador (1).
=========================== */

Route::middleware(['auth', 'perfil:1,2,7,8,10'])->prefix('calidad/maquinados')->name('calidad.maquinados.')->group(function () {
    // Vista principal: tres tablas (Dibujos, Ayudas, Inactivos)
    Route::get('/', [\App\Http\Controllers\CalidadMaquinadosController::class, 'index'])
        ->name('index');

    // Servir archivo protegido por ID (validado contra BD)
    Route::get('/serve', [\App\Http\Controllers\CalidadMaquinadosController::class, 'serveFile'])
        ->name('serve');

    // API JSON (para uso futuro o filtrado dinámico)
    Route::get('/docs', [\App\Http\Controllers\CalidadMaquinadosController::class, 'getDocs'])
        ->name('docs');

    // Sincronización manual bajo demanda
    Route::post('/sync', [\App\Http\Controllers\CalidadMaquinadosController::class, 'sync'])
        ->name('sync');
});

/* ===========================
   Módulo: Herramientas Tecamac
   Acceso: Administrador (1) y Calidad (4)
=========================== */

Route::middleware(['auth', 'perfil:1,2,3,5,7,8,10'])->prefix('herramientas/tecamac')->name('herramientas.tecamac.')->group(function () {
    // Vista principal
    Route::get('/', [HerramientasTecamacController::class, 'index'])
        ->name('index');

    // CRUD completo (solo Almacén — verificado en el controlador)
    Route::post('/', [HerramientasTecamacController::class, 'store'])
        ->name('store');
    Route::post('/{id}', [HerramientasTecamacController::class, 'update'])
        ->name('update');
    Route::delete('/{id}', [HerramientasTecamacController::class, 'destroy'])
        ->name('destroy');
    Route::post('/{id}/reactivar', [HerramientasTecamacController::class, 'reactivar'])
        ->name('reactivar');

    // Actualizar solo stock mín/máx (Admin o Almacén — verificado en el controlador)
    Route::patch('/{id}/stock', [HerramientasTecamacController::class, 'updateStock'])
        ->name('updateStock');

    // Gestión individual de imágenes (solo Almacén — verificado en el controlador)
    Route::patch('/imagen/{imgId}/rename', [HerramientasTecamacController::class, 'renameImagen'])
        ->name('imagen.rename');
    Route::post('/imagen/{imgId}/replace', [HerramientasTecamacController::class, 'replaceImagen'])
        ->name('imagen.replace');
});

/* ===========================
   Vista Calidad — RInternoSalidas
   Registro de trazabilidad de piezas enviadas a RAZA.
   Acceso: Administrador (1), Master (3) y Calidad (4).
=========================== */
Route::middleware(['auth', 'perfil:1,8,10'])->prefix('calidad/r-interno-salidas')->name('calidad.r_interno_salidas.')->group(function () {
    // Vista principal: buscador de OT + tabla de reportes existentes
    Route::get('/', [RInternoSalidasController::class, 'index'])
        ->name('index');

    // AJAX: obtener log de auditoría del reporte (debe ir antes que /{ot}/{clase})
    Route::get('/{id}/log', [RInternoSalidasController::class, 'getLog'])
        ->where('id', '[0-9]+')
        ->name('log');


    // AJAX: autoguardado de celda individual
    Route::post('/autosave', [RInternoSalidasController::class, 'autosave'])
        ->name('autosave');

    // AJAX: guardar observaciones
    Route::post('/observaciones', [RInternoSalidasController::class, 'updateObservaciones'])
        ->name('observaciones');

    // AJAX: actualizar encabezado (consignación, fecha)
    Route::post('/update-header', [RInternoSalidasController::class, 'updateHeader'])
        ->name('updateHeader');

    // AJAX: actualización masiva por rango de piezas
    Route::post('/bulk-update', [RInternoSalidasController::class, 'bulkUpdate'])
        ->name('bulk');

    // Generar PDF y descargar
    Route::get('/{id}/pdf', [RInternoSalidasController::class, 'generatePdf'])
        ->where('id', '[0-9]+')
        ->name('pdf');

    // Descargar un PDF específico
    Route::get('/{id}/pdf/{pdf_id}/download', [RInternoSalidasController::class, 'downloadPdf'])
        ->where(['id' => '[0-9]+', 'pdf_id' => '[0-9]+'])
        ->name('pdf.download');



    // Vista del reporte específico (crea o carga según OT + clase) - DEBE IR AL FINAL
    Route::get('/{ot}/{clase}', [RInternoSalidasController::class, 'show'])
        ->name('show');
});

/* ===========================
   Rutas directas para apertura externa (Excel / Visores)
=========================== */
Route::get('calidad/inspeccion-visual/open-file/{id}', [InspeccionVisualController::class, 'openFile'])
    ->name('calidad.inspeccion_visual.open_file');
Route::get('calidad/inspeccion-dimensional/open-file/{id}', [InspeccionDimensionalController::class, 'openFile'])
    ->name('calidad.inspeccion_dimensional.open_file');

/* ===========================
   Vista Calidad — Inspección Visual
   Acceso: Administrador (1), Master (3) y Calidad (4).
=========================== */
Route::middleware(['auth', 'perfil:1,8,10'])->prefix('calidad/inspeccion-visual')->name('calidad.inspeccion_visual.')->group(function () {
    Route::get('/', [InspeccionVisualController::class, 'index'])
        ->name('index');
    Route::get('/pdf/{id}', [InspeccionVisualController::class, 'generatePdf'])
        ->name('pdf');
    Route::get('/pdf/{id}/download/{pdf_id}', [InspeccionVisualController::class, 'downloadPdf'])
        ->name('pdf.download');
    Route::get('/pdf/{id}/view/{pdf_id}', [InspeccionVisualController::class, 'viewPdf'])
        ->name('pdf.view');
    Route::post('/pdf/delete', [InspeccionVisualController::class, 'deletePdf'])
        ->name('pdf.delete');
    Route::get('/view-archivo/{id}', [InspeccionVisualController::class, 'viewArchivo'])
        ->name('view_archivo');
    Route::get('/download-archivo/{id}', [InspeccionVisualController::class, 'downloadArchivo'])
        ->name('download_archivo');
    Route::post('/autosave-medida', [InspeccionVisualController::class, 'autosaveMedida'])
        ->name('autosave_medida');
    Route::post('/add-row', [InspeccionVisualController::class, 'addRow'])
        ->name('add_row');
    Route::post('/delete-row', [InspeccionVisualController::class, 'deleteRow'])
        ->name('delete_row');
    Route::post('/update-header', [InspeccionVisualController::class, 'updateHeader'])
        ->name('update_header');
    Route::post('/upload-archivo', [InspeccionVisualController::class, 'uploadArchivo'])
        ->name('upload_archivo');
    Route::post('/delete-archivo', [InspeccionVisualController::class, 'deleteArchivo'])
        ->name('delete_archivo');
    Route::get('/{ot}/{clase}', [InspeccionVisualController::class, 'show'])
        ->name('show');
});

/* ===========================
   Vista Calidad — Inspección Dimensional
   Acceso: Administrador (1), Master (3) y Calidad (4).
=========================== */
Route::middleware(['auth', 'perfil:1,8,10'])->prefix('calidad/inspeccion-dimensional')->name('calidad.inspeccion_dimensional.')->group(function () {
    Route::get('/', [InspeccionDimensionalController::class, 'index'])
        ->name('index');
    Route::get('/pdf/{id}', [InspeccionDimensionalController::class, 'generatePdf'])
        ->name('pdf');
    Route::get('/pdf/{id}/download/{pdf_id}', [InspeccionDimensionalController::class, 'downloadPdf'])
        ->name('pdf.download');
    Route::get('/pdf/{id}/view/{pdf_id}', [InspeccionDimensionalController::class, 'viewPdf'])
        ->name('pdf.view');
    Route::post('/pdf/delete', [InspeccionDimensionalController::class, 'deletePdf'])
        ->name('pdf.delete');
    Route::get('/view-excel/{id}', [InspeccionDimensionalController::class, 'viewExcel'])
        ->name('view_excel');
    Route::get('/download-excel/{id}', [InspeccionDimensionalController::class, 'downloadExcel'])
        ->name('download_excel');
    Route::post('/autosave-medida', [InspeccionDimensionalController::class, 'autosaveMedida'])
        ->name('autosave_medida');
    Route::post('/add-row', [InspeccionDimensionalController::class, 'addRow'])
        ->name('add_row');
    Route::post('/delete-row', [InspeccionDimensionalController::class, 'deleteRow'])
        ->name('delete_row');
    Route::post('/upload-excel', [InspeccionDimensionalController::class, 'uploadExcel'])
        ->name('upload_excel');
    Route::post('/delete-excel', [InspeccionDimensionalController::class, 'deleteExcel'])
        ->name('delete_excel');
    Route::post('/update-header', [InspeccionDimensionalController::class, 'updateHeader'])
        ->name('update_header');
    Route::post('/update-nominal-tolerancia', [InspeccionDimensionalController::class, 'updateNominalTolerancia'])
        ->name('update_nominal_tolerancia');
    Route::post('/update-parametros', [InspeccionDimensionalController::class, 'updateParametros'])
        ->name('update_parametros');
    Route::get('/{ot}/{clase}', [InspeccionDimensionalController::class, 'show'])
        ->name('show');
});

/* ===========================
   Catálogo de Materiales (F-ING-TDM)
   Acceso: Master (1), Administrador (2), Almacén (7) y Sistemas (10).
=========================== */
Route::middleware(['auth', 'perfil:1,2,7,10'])
    ->prefix('materiales')
    ->name('materiales.')
    ->controller(MaterialController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::patch('/{id}/toggle', 'toggleStatus')->whereNumber('id')->name('toggle');
        Route::get('/{id}/composicion', 'verComposicion')->whereNumber('id')->name('composicion');
    });

/* ===========================
   Módulo de Formatos Imprimibles
   Acceso exclusivo: Master (1), Administrador (2) y Sistemas (10 / 0).
=========================== */
Route::middleware(['auth', 'perfil:1,2,10'])
    ->prefix('formatos')
    ->name('formatos.')
    ->controller(FormatoController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::patch('/{id}/toggle', 'toggleStatus')->whereNumber('id')->name('toggle');
        Route::get('/{id}/pdf', 'serve')->whereNumber('id')->name('pdf');
        Route::post('/{id}/generar', 'generateFilled')->whereNumber('id')->name('generar');
    });

/* ===========================
   Catálogo de Clases y Procesos
   Acceso: Master (1), Ingeniería (4), Diseño y Programación (5) y Sistemas (10 / 0).
=========================== */
Route::middleware(['auth', 'perfil:1,4,5,10'])
    ->prefix('catalogo-clases-procesos')
    ->controller(CatalogoClasesProcesosController::class)
    ->group(function () {
        Route::get('/', 'index')->name('catalogo.clases_procesos.index');

        Route::post('/clases', 'storeClase')->name('catalogo.clases.store');
        Route::put('/clases/{id}', 'updateClase')->whereNumber('id')->name('catalogo.clases.update');
        Route::patch('/clases/{id}/toggle', 'toggleClase')->whereNumber('id')->name('catalogo.clases.toggle');
        Route::delete('/clases/{id}', 'destroyClase')->whereNumber('id')->name('catalogo.clases.destroy');

        Route::post('/procesos', 'storeProceso')->name('catalogo.procesos.store');
        Route::put('/procesos/{id}', 'updateProceso')->whereNumber('id')->name('catalogo.procesos.update');
        Route::patch('/procesos/{id}/toggle', 'toggleProceso')->whereNumber('id')->name('catalogo.procesos.toggle');
        Route::delete('/procesos/{id}', 'destroyProceso')->whereNumber('id')->name('catalogo.procesos.destroy');
    });

/* ===========================
   Dashboard de Monitoreo — Perfil Sistemas (10 / 0)
=========================== */
Route::middleware(['auth', 'perfil:10'])
    ->prefix('sistemas/monitoring')
    ->controller(\App\Http\Controllers\SistemasMonitoringController::class)
    ->group(function () {
        Route::get('/metrics', 'metrics')->name('sistemas.monitoring.metrics');
        Route::post('/prune-performance', 'prunePerformanceLogs')->name('sistemas.monitoring.prune');
    });

/*
|--------------------------------------------------------------------------
| Fallback para imágenes legacy sin subdirectorio o con rutas anteriores
|--------------------------------------------------------------------------
| Resuelve automáticamente solicitudes a /images/{filename} o /images/{folder}/{filename}
| buscando en las nuevas carpetas (Shadow_Icons, Light_Icons, Color_Icons, etc.)
| evitando errores 404 por rutas en caché o enlaces anteriores.
*/
Route::get('/images/{filename}', function (string $filename) {
    if (str_contains($filename, '..') || str_contains($filename, '/')) {
        abort(404);
    }
    $rel = function_exists('icon_path') ? icon_path($filename, null) : null;
    if ($rel && file_exists(public_path($rel))) {
        return response()->file(public_path($rel));
    }
    foreach ([
        'Shadow_Icons',
        'Light_Icons',
        'Color_Icons/Generales',
        'Color_Icons/Usuarios',
        'Color_Icons/Vistas',
        'logos',
        'fondos',
        'calidad',
        'planta'
    ] as $sub) {
        $filePath = public_path("images/{$sub}/{$filename}");
        if (file_exists($filePath)) {
            return response()->file($filePath);
        }
    }
    abort(404);
})->where('filename', '[A-Za-z0-9_\-\.\s\(\)]+');

Route::get('/images/{folder}/{filename}', function (string $folder, string $filename) {
    if (str_contains($filename, '..') || str_contains($filename, '/')) {
        abort(404);
    }
    $direct = public_path("images/{$folder}/{$filename}");
    if (file_exists($direct)) {
        return response()->file($direct);
    }
    $rel = function_exists('icon_path') ? icon_path($filename, null) : null;
    if ($rel && file_exists(public_path($rel))) {
        return response()->file(public_path($rel));
    }
    abort(404);
})->where('folder', 'iconos|usuarios|vistas')->where('filename', '[A-Za-z0-9_\-\.\s\(\)]+');

