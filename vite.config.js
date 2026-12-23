import { defineConfig } from "vite";
import laravel from "laravel-vite-plugin";

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Base global — Paleta GIS, Poppins, utilidades compartidas
                "resources/css/global.css",
                "resources/css/tailwind.css",

                //Layout messages
                "resources/css/layouts/partials/messages.css",
                "resources/js/layouts/partials/messages.js",

                //Layout appMenu
                "resources/css/layouts/appMenu.css",
                "resources/js/layouts/appMenu.js",
                "resources/js/layouts/productivity.js",

                //View home
                "resources/css/home.css",
                "resources/js/home.js",

                //View Sistemas Monitoring Dashboard
                "resources/css/sistemas/dashboard.css",
                "resources/js/sistemas/dashboard.js",

                //View login
                "resources/css/auth/login.css",
                "resources/js/auth/login.js",

                //View moldings
                "resources/css/moldings_views/create_molding.css",
                "resources/css/moldings_views/edit_molding.css",
                "resources/js/moldings_views/edit_molding.js",

                //Views OT
                "resources/css/wo_views/manage_wo.css",
                "resources/css/wo_views/show_wo.css",
                'resources/css/wo_views/show_wo_almacen.css',
                'resources/css/wo_views/create_master_wo.css',
                'resources/css/wo_views/priorities.css',
                'resources/css/wo_views/priorities_tracking.css',
                'resources/js/wo_views/priorities_pdf.js',
                'resources/js/wo_views/manage_wo.js',
                'resources/js/wo_views/show_wo_master.js',
                'resources/js/wo_views/show_wo_programacion.js',
                'resources/js/wo_views/show_wo_almacen.js',
                'resources/js/wo_views/create_master_wo.js',

                //Views pieces
                "resources/css/pieces_views/piecesInProgress_view.css",
                "resources/js/pieces_views/piecesInProgress_view.js",
                "resources/css/pieces_views/piecesInProgress_beta.css",
                "resources/js/pieces_views/piecesInProgress_beta.js",
                "resources/css/pieces_views/piecesInProgress_beta_detail.css",
                "resources/js/pieces_views/piecesInProgress_beta_detail.js",
                "resources/css/pieces_views/priorityManager_view.css",
                "resources/js/pieces_views/priorityManager_view.js",

                "resources/js/pieces_views/piecesReport/piecesReport_view.js",
                "resources/css/pieces_views/piecesReport/chosenPiece.css",
                'resources/css/pieces_views/releasePieces/releasePieces_view.css',
                'resources/js/pieces_views/releasePieces/releasePieces_view.js',
                "resources/js/pieces_views/releasePieces/releasePieces.js",
                "resources/css/pieces_views/piecesReport/adminPieces.css",
                'resources/js/pieces_views/piecesReport/adminPieces.js',

                //Views users
                "resources/css/users_views/createUser.css",
                "resources/css/users_views/recoverPassword.css",
                'resources/css/users_views/productionData.css',
                'resources/js/users_views/productionData.js',
                'resources/css/users_views/organigrama.css',
                'resources/js/users_views/organigrama.js',

                //Views processes
                "resources/css/processes_views/cNominals_view.css",
                "resources/js/processes_views/cNominals_view.js",
                "resources/js/processes_views/Process.js",
                "resources/css/processes_views/productionTimes.css",
                "resources/js/processes_views/productionTimes.js",
                "resources/css/processes_views/processProduction.css",
                "resources/js/processes_views/processProduction.js",
                "resources/css/processes_views/operator_reports.css",
                "resources/js/processes_views/operator_reports.js",

                //Views machines
                'resources/css/machines_views/machinesOccupied.css',
                'resources/js/machines_views/machinesOccupied.js',
                'resources/css/pieces_views/piecesOccupied.css',
                'resources/js/pieces_views/piecesOccupied.js',

                'resources/css/maquinas2.css',
                'resources/css/viewUsers.css',
                'resources/js/viewUsers.js',

                //Generar QR individual
                'resources/js/TrackingSoldadura/generarQRSoldadura.js',
                'resources/js/TrackingSoldadura/registerSoldadura.js',
                'resources/js/TrackingSoldadura/soldadura.js',
                'resources/css/trackingSoldadura_views/generarQRIndividual.css',
                'resources/css/trackingSoldadura_views/generarQRLote.css',
                'resources/css/trackingSoldadura_views/recepcionPlanta.css',
                'resources/css/trackingSoldadura_views/regenerarQR.css',
                'resources/css/trackingSoldadura/trackingSoldadura.css',

                //Liberar soldadura
                'resources/js/libs/html5-qrcode.min.js',
                'resources/css/trackingSoldadura_views/liberarQRPlanta.css',
                'resources/js/TrackingSoldadura/liberarSoldadura.js',

                //Views PTA
                'resources/css/processes_views/soldaduraPTA_table_partial.css',
                'resources/css/pta_views/analysis.css',
                'resources/css/pta_views/analysis_pdf.css',
                'resources/css/pta_views/results.css',
                'resources/css/pta_views/segunda_pasada.css',
                'resources/css/pieces_views/piecesReport/soldaduraExtraInfoPdf.css',
                'resources/css/pieces_views/piecesReport/soldaduraPTAExtraInfoPdf.css',

                //Views Reporte Diario
                'resources/css/reportes/email.css',
                'resources/css/reportes/reenvio.css',
                'resources/css/reportes/envio_pta.css',

                //Módulo Documentacion Técnica
                'resources/css/wo_views/manage_dibujos.css',
                'resources/css/wo_views/manage_fundicion.css',
                'resources/css/wo_views/manage_manuales.css',
                'resources/css/wo_views/manage_ayudas.css',
                'resources/css/wo_views/manage_ayudas_fundicion.css',
                'resources/css/wo_views/manage_programas.css',
                'resources/js/wo_views/manage_dibujos.js',
                'resources/js/wo_views/manage_fundicion.js',
                'resources/js/wo_views/manage_manuales.js',
                'resources/js/wo_views/manage_ayudas.js',
                'resources/js/wo_views/manage_ayudas_fundicion.js',
                'resources/js/wo_views/manage_programas.js',

                //Vista Almacén/Calidad — Dibujos de Fundición
                'resources/css/almacen_views/almacen_fundicion.css',
                'resources/js/almacen_views/almacen_fundicion.js',
                'resources/css/almacen_views/calidad_fundicion.css',
                'resources/js/almacen_views/calidad_fundicion.js',

                //Vista Calidad — Dibujos y Ayudas de Maquinados
                'resources/css/calidad_views/calidad_maquinados.css',
                'resources/js/calidad_views/calidad_maquinados.js',

                // Vista Calidad — Salida de Molduras
                'resources/css/calidad_views/r_interno_salidas.css',
                'resources/js/calidad_views/r_interno_salidas.js',

                // Vista Calidad — Inspección Visual
                'resources/css/calidad_views/inspeccion_visual.css',
                'resources/js/calidad_views/inspeccion_visual.js',

                // Vista Calidad — Reporte Dimensional
                'resources/css/calidad_views/inspeccion_dimensional.css',
                'resources/js/calidad_views/inspeccion_dimensional.js',

                // Views systemLogs
                "resources/css/reports/systemLogs.css",
                "resources/js/reports/systemLogs.js",

                // Vista Herramientas Tecamac
                'resources/css/herramientas_views/herramientas_tecamac.css',
                'resources/js/herramientas_views/herramientas_tecamac.js',

                // Catálogo de Materiales (F-ING-TDM)
                'resources/css/materiales_views/materiales.css',
                'resources/js/materiales_views/materiales.js',

                // Módulo de Formatos Imprimibles (Master / Administración / Sistemas)
                'resources/css/formatos_views/formatos.css',
                'resources/js/formatos_views/formatos.js',

                // Catálogo de Clases y Procesos (Master / Sistemas)
                'resources/css/catalogo_views/clases_procesos.css',
                'resources/js/catalogo_views/clases_procesos.js',
            ],
            refresh: true,
        }),
    ],
    build: {
        emptyOutDir: false,
        chunkSizeWarningLimit: 1500,
    },
});
