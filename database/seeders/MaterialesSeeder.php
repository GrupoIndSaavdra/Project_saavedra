<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MaterialesSeeder extends Seeder
{
    /**
     * Carga inicial de los 14 materiales base (nombres actuales del sistema
     * + descripción, uso y compra de la tabla oficial F-ING-TDM).
     * Seguro e idempotente para producción: no sobrescribe registros editados ni desactivados.
     */
    public function run(): void
    {
        if (! Schema::hasTable('materiales')) {
            return;
        }

        $now = now();

        $materiales = [
            [
                'nombre'      => 'HG - SS10',
                'descripcion' => 'H.G. CLASE 30',
                'uso'         => 'MOLDURA Y EQUIPO',
                'compra'      => 'INTERNO / EXTERNO',
            ],
            [
                'nombre'      => 'HG - SS10CR',
                'descripcion' => 'H.G. CON Cr Y Ni.',
                'uso'         => 'MOLDURA Y EQUIPO',
                'compra'      => 'INTERNO',
            ],
            [
                'nombre'      => 'HG - SS20',
                'descripcion' => 'H.G. TIPO IO 96, TIENE V, Ti, Mo.',
                'uso'         => 'MOLDURA Y EQUIPO',
                'compra'      => 'INTERNO',
            ],
            [
                'nombre'      => 'HG - 50V',
                'descripcion' => 'H.G. VERMICULAR PARA MOLDURA',
                'uso'         => 'MOLDURA',
                'compra'      => 'INTERNO',
            ],
            [
                'nombre'      => 'HG - DUCTIL 654512',
                'descripcion' => 'HIERRO NODULAR 65-45-12',
                'uso'         => 'EQUIPO P/MOLDURA',
                'compra'      => 'EXTERNO',
            ],
            [
                'nombre'      => 'SSMF - MINOX',
                'descripcion' => 'BRONCE AL ALUMINIO',
                'uso'         => 'MOLDURA Y EQUIPO',
                'compra'      => 'INTERNO',
            ],
            [
                'nombre'      => 'DAMERON',
                'descripcion' => 'ALEACION EN BASE NIQUEL (ORIGINAL)',
                'uso'         => 'EQUIPO P/MOLDURA',
                'compra'      => 'EXTERNO',
            ],
            [
                'nombre'      => 'DAMERON - SSMF',
                'descripcion' => 'ALEACION EN BASE NIQUEL (ALEACION SSMF)',
                'uso'         => 'EQUIPO P/MOLDURA',
                'compra'      => 'INTERNO',
            ],
            [
                'nombre'      => '1018',
                'descripcion' => 'ACERO BAJO CARBON, GRADO AISI 1018',
                'uso'         => 'ACCESORIOS',
                'compra'      => 'EXTERNO',
            ],
            [
                'nombre'      => '4140',
                'descripcion' => 'ACERO MEDIO CARBON, GRADO AISI 4140',
                'uso'         => 'ACCESORIOS',
                'compra'      => 'EXTERNO',
            ],
            [
                'nombre'      => 'INOX 304',
                'descripcion' => 'ACERO INOX. AISI 304',
                'uso'         => 'ACCESORIOS',
                'compra'      => 'EXTERNO',
            ],
            [
                'nombre'      => 'INOX 316',
                'descripcion' => 'ACERO INOX. AISI 316',
                'uso'         => 'ACCESORIOS',
                'compra'      => 'EXTERNO',
            ],
            [
                'nombre'      => 'INOX 416',
                'descripcion' => 'ACERO INOX. AISI 416',
                'uso'         => 'ACCESORIOS',
                'compra'      => 'EXTERNO',
            ],
            [
                'nombre'      => 'ALUMINIO',
                'descripcion' => 'ALUMINIO DE LA SERIE 6000',
                'uso'         => 'ACCESORIOS',
                'compra'      => 'EXTERNO',
            ],
        ];

        foreach ($materiales as $item) {
            $existing = DB::table('materiales')
                ->where('nombre', '=', $item['nombre'], 'and')
                ->first();

            if (! $existing) {
                DB::table('materiales')->insert([
                    'nombre'      => $item['nombre'],
                    'descripcion' => $item['descripcion'],
                    'uso'         => $item['uso'],
                    'compra'      => $item['compra'],
                    'activo'      => true,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]);
            } else {
                $updates = [];
                if (empty($existing->descripcion)) {
                    $updates['descripcion'] = $item['descripcion'];
                }
                if (empty($existing->uso)) {
                    $updates['uso'] = $item['uso'];
                }
                if (empty($existing->compra)) {
                    $updates['compra'] = $item['compra'];
                }

                if (! empty($updates)) {
                    $updates['updated_at'] = $now;
                    DB::table('materiales')
                        ->where('id', '=', $existing->id, 'and')
                        ->update($updates);
                }
            }
        }
    }
}
