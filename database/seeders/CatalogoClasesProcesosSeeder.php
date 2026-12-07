<?php

namespace Database\Seeders;

use App\Models\CatalogoClase;
use App\Models\CatalogoProceso;
use App\Models\Clase;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CatalogoClasesProcesosSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('catalogo_clases') || ! Schema::hasTable('catalogo_procesos')) {
            return;
        }

        // 1. Sembrar los 24 procesos nativos en su secuencia oficial
        $nativeProcesses = [
            ['clave_columna' => 'cepillado',                    'nombre_display' => 'Cepillado',                      'orden_secuencia' => 1,  'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'desbaste_exterior',            'nombre_display' => 'Desbaste Exterior',              'orden_secuencia' => 2,  'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'revision_laterales',           'nombre_display' => 'Revision Laterales',             'orden_secuencia' => 3,  'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'pOperacion',                   'nombre_display' => 'Primera Operacion',              'orden_secuencia' => 4,  'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'barreno_maniobra',             'nombre_display' => 'Barreno Maniobra',               'orden_secuencia' => 5,  'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'sOperacion',                   'nombre_display' => 'Segunda Operacion',              'orden_secuencia' => 6,  'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'operacionEquipo',              'nombre_display' => 'Operacion Equipo',               'orden_secuencia' => 7,  'tiene_cotas' => true,  'tiene_subprocesos' => true],
            ['clave_columna' => 'soldadura',                    'nombre_display' => 'Soldadura',                      'orden_secuencia' => 8,  'tiene_cotas' => false, 'tiene_subprocesos' => false],
            ['clave_columna' => 'soldaduraPTA',                 'nombre_display' => 'Soldadura PTA',                  'orden_secuencia' => 9,  'tiene_cotas' => false, 'tiene_subprocesos' => false],
            ['clave_columna' => 'rectificado',                  'nombre_display' => 'Rectificado',                    'orden_secuencia' => 10, 'tiene_cotas' => false, 'tiene_subprocesos' => false],
            ['clave_columna' => 'asentado',                     'nombre_display' => 'Asentado',                       'orden_secuencia' => 11, 'tiene_cotas' => false, 'tiene_subprocesos' => false],
            ['clave_columna' => 'calificado',                   'nombre_display' => 'Calificado',                     'orden_secuencia' => 12, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'acabadoBombillo',              'nombre_display' => 'Acabado Bombillo',               'orden_secuencia' => 13, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'acabadoMolde',                 'nombre_display' => 'Acabado Molde',                  'orden_secuencia' => 14, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'barreno_profundidad',          'nombre_display' => 'Barreno Profundidad',            'orden_secuencia' => 15, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'cavidades',                    'nombre_display' => 'Cavidades',                      'orden_secuencia' => 16, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'copiado',                      'nombre_display' => 'Copiado',                        'orden_secuencia' => 17, 'tiene_cotas' => true,  'tiene_subprocesos' => true],
            ['clave_columna' => 'offSet',                       'nombre_display' => 'Off Set',                        'orden_secuencia' => 18, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'palomas',                      'nombre_display' => 'Palomas',                        'orden_secuencia' => 19, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'rebajes',                      'nombre_display' => 'Rebajes',                        'orden_secuencia' => 20, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'grabado',                      'nombre_display' => 'Grabado',                        'orden_secuencia' => 21, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'embudoCM',                     'nombre_display' => 'Embudo CM',                      'orden_secuencia' => 22, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'primeraOperacionCabezaSoplo',  'nombre_display' => 'Primera Operacion Cabeza Soplo', 'orden_secuencia' => 23, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
            ['clave_columna' => 'segundaOperacionCabezaSoplo',  'nombre_display' => 'Segunda Operacion Cabeza Soplo', 'orden_secuencia' => 24, 'tiene_cotas' => true,  'tiene_subprocesos' => false],
        ];

        $procByKey = [];
        foreach ($nativeProcesses as $proc) {
            $model = CatalogoProceso::firstOrCreate(
                ['clave_columna' => $proc['clave_columna']],
                [
                    'nombre_display'    => $proc['nombre_display'],
                    'orden_secuencia'   => $proc['orden_secuencia'],
                    'tiene_cotas'       => $proc['tiene_cotas'],
                    'tiene_subprocesos' => $proc['tiene_subprocesos'],
                    'es_nativo'         => true,
                    'activo'            => true,
                ]
            );
            $procByKey[$proc['clave_columna']] = $model;
        }

        // 2. Sembrar las 39 clases con los códigos oficiales de la tabla de planta (orden ascendente)
        $classesData = [
            [1,  'MOLDE',                                  'M',    'Molde',             true],
            [2,  'FONDO',                                  'F',    'Fondo',             true],
            [3,  'BOMBILLO',                               'B',    'Bombillo',          true],
            [4,  'OBTURADOR',                              'O',    'Obturador',         true],
            [5,  'EMBUDO',                                 'E',    'Embudo',            false],
            [6,  'CORONA',                                 'C',    'Corona',            true],
            [7,  'GUÍA VIAJERA',                           'G',    null,                false],
            [8,  'PISTÓN SS',                              'P',    null,                false],
            [9,  'CABEZA DE SOPLO',                        'CS',   'Cabeza de Soplo',   false],
            [10, 'GUÍA LIMITADORA',                        'G',    null,                false],
            [11, 'CUERPO TEMPLADO',                        'CT',   null,                false],
            [12, 'PISTÓN PS',                              'P',    null,                false],
            [13, 'ENFRIADOR',                              'EN',   null,                false],
            [14, 'PLACA VERTY FLOW',                       'PVF',  null,                false],
            [15, 'GAUGE CENTRADOR DE FONDO',               'GCF',  null,                false],
            [16, 'PIPETAS',                                'PI',   null,                false],
            [17, 'BASE PARA OBTURADOR PS',                 'BOPS', null,                false],
            [18, 'TIP PARA OBTURADOR PS',                  'TOPS', null,                false],
            [30, 'MOLDE SEMIAUTOMÁTICO',                   'MSA',  'Molde',             true],
            [31, 'PLATO PARA MOLDE SEMIAUTOMÁTICO',        'PMSA', 'Plato',             false],
            [32, 'BOMBILLO SEMIAUTOMÁTICO',                'BSA',  'Bombillo',          true],
            [33, 'PLATO PARA BOMBILLO SEMIAUTOMÁTICO',     'PBSA', 'Plato',             false],
            [34, 'PORTA CORONAS SEMIAUTOMÁTICOS',          'PCSA', null,                false],
            [35, 'CORONAS SEMIAUTOMÁTICOS',                'CSA',  'Corona',            true],
            [36, 'GUÍA SEMIAUTOMÁTICA',                    'GSA',  null,                false],
            [37, 'PISTÓN SEMIAUTOMÁTICO',                  'PSA',  null,                false],
            [38, 'PLATO',                                  'PL',   'Plato',             false],
            [40, 'MOLDE PRENSA DIRECTA',                   'MPD',  'Molde',             true],
            [41, 'ANILLO PARA MOLDE DE PRENSA DIRECTA',    'AMPD', null,                false],
            [42, 'PISTÓN PARA MOLDE DE PRENSA DIRECTA',    'PMPD', null,                false],
            [43, 'FONDO PARA MOLDE DE PRENSA DIRECTA',     'FMPD', 'Fondo',             true],
            [44, 'ANILLO CENTRADOR PARA PRENSA DIRECTA',   'ACPD', null,                false],
            [50, 'CUERPO PARA OBTURADOR CON RESORTE',      'COR',  'Obturador',         false],
            [51, 'PLATO PARA FONDO-BIPARTIDO',             'PFB',  'Plato',             false],
            [52, 'CANDADO PARA OBTURADOR-BIPARTIDO',       'CO',   'Candado Obturador', false],
            [53, 'RONDANA DE ALUMINIO',                    'RA',   null,                false],
            [54, 'VÁLVULA HEXAGONAL',                      'VH',   null,                false],
            [55, 'CASQUILLO CANDADO SUPERIOR',             'CCS',  null,                false],
            [56, 'CASQUILLO DE ALTURA',                    'CA',   null,                false],
        ];

        $templatesByBaseType = [
            'Molde' => [
                'cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion',
                'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA',
                'rectificado', 'asentado', 'calificado', 'acabadoMolde',
                'barreno_profundidad', 'cavidades', 'copiado', 'offSet',
                'palomas', 'rebajes', 'grabado',
            ],
            'Bombillo' => [
                'cepillado', 'desbaste_exterior', 'revision_laterales', 'pOperacion',
                'barreno_maniobra', 'sOperacion', 'soldadura', 'soldaduraPTA',
                'rectificado', 'asentado', 'calificado', 'acabadoBombillo',
                'barreno_profundidad', 'cavidades', 'copiado', 'offSet',
                'palomas', 'rebajes', 'grabado',
            ],
            'Fondo' => ['operacionEquipo', 'soldadura', 'soldaduraPTA'],
            'Obturador' => ['operacionEquipo', 'soldadura', 'soldaduraPTA'],
            'Corona' => [
                'cepillado', 'desbaste_exterior', 'pOperacion', 'sOperacion',
                'soldadura', 'soldaduraPTA', 'rectificado', 'asentado', 'calificado',
            ],
            'Plato' => ['barreno_maniobra', 'operacionEquipo'],
            'Embudo' => ['operacionEquipo', 'embudoCM'],
            'Cabeza de Soplo' => ['primeraOperacionCabezaSoplo', 'segundaOperacionCabezaSoplo'],
            'Candado Obturador' => ['operacionEquipo'],
        ];

        foreach ($classesData as [$orden, $nombre, $prefijo, $tipoBase, $welding]) {
            $wasCreated = false;
            $catClase = CatalogoClase::where('nombre', '=', $nombre, 'and')->first();

            if (! $catClase) {
                $catClase = CatalogoClase::create([
                    'orden'              => $orden,
                    'nombre'             => $nombre,
                    'prefijo'            => $prefijo,
                    'tipo_base'          => $tipoBase,
                    'requiere_soldadura' => $welding,
                    'activo'             => true,
                ]);
                $wasCreated = true;
            }

            // Solo sembrar plantilla inicial si la clase acaba de crearse y tiene plantilla por tipo_base
            if ($wasCreated && $tipoBase !== null && isset($templatesByBaseType[$tipoBase])) {
                $syncData = [];
                foreach ($templatesByBaseType[$tipoBase] as $idx => $clave) {
                    if (isset($procByKey[$clave])) {
                        $syncData[$procByKey[$clave]->id] = ['orden' => $idx + 1];
                    }
                }
                if (! empty($syncData)) {
                    $catClase->procesos()->sync($syncData);
                }
            }
        }

        CatalogoClase::clearCache();

        // 3. Backfill seguro de clases.catalogo_clase_id (NO modifica clases.nombre histórico)
        if (Schema::hasTable('clases') && Schema::hasColumn('clases', 'catalogo_clase_id')) {
            Clase::query()
                ->whereNull('catalogo_clase_id')
                ->chunkById(200, function ($chunk) {
                    foreach ($chunk as $clase) {
                        $resolved = CatalogoClase::resolveByNombre($clase->nombre);
                        if ($resolved) {
                            DB::table('clases')
                                ->where('id', '=', $clase->id, 'and')
                                ->update(['catalogo_clase_id' => $resolved->id]);
                        }
                    }
                });
        }

        CatalogoClase::clearCache();
    }
}
