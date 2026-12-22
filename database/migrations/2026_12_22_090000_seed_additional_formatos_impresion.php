<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('formatos_impresion') || ! Schema::hasTable('formato_campos')) {
            return;
        }

        $now = now();

        $formatos = [
            [
                'nombre'      => 'Salida de Material de Maquinados Tecámac',
                'codigo'      => 'F-PRO-SMT',
                'categoria'   => 'Producción',
                'descripcion' => 'Formato oficial de Planta Maquinados Tecámac para control y autorización de salida de material (1 por hoja Carta Vertical).',
                'vista_pdf'   => 'pdf.formatos.salida_material',
                'orientacion' => 'portrait',
                'campos'      => [
                    ['clave' => 'codigo',         'etiqueta' => 'Código',            'valor' => 'F-PRO-SMT', 'placeholder' => 'Ej. F-PRO-SMT', 'requerido' => true, 'orden' => 1],
                    ['clave' => 'version',        'etiqueta' => 'Versión',           'valor' => '03',        'placeholder' => 'Ej. 03',        'requerido' => true, 'orden' => 2],
                    ['clave' => 'fecha_revision', 'etiqueta' => 'Fecha de Revisión', 'valor' => '07-07-23',  'placeholder' => 'Ej. 07-07-23',  'requerido' => true, 'orden' => 3],
                ],
            ],
            [
                'nombre'      => 'Control de Tiempo Extra (2 por hoja)',
                'codigo'      => 'F-REH-CTE',
                'categoria'   => 'Recursos Humanos',
                'descripcion' => 'Formato oficial de registro y autorización de tiempo extra del personal (2 formatos por hoja Carta Horizontal).',
                'vista_pdf'   => 'pdf.formatos.control_tiempo_extra',
                'orientacion' => 'landscape',
                'campos'      => [
                    ['clave' => 'codigo',         'etiqueta' => 'Código',            'valor' => 'F-REH-CTE',  'placeholder' => 'Ej. F-REH-CTE',  'requerido' => true, 'orden' => 1],
                    ['clave' => 'version',        'etiqueta' => 'Versión',           'valor' => '3',          'placeholder' => 'Ej. 3',          'requerido' => true, 'orden' => 2],
                    ['clave' => 'fecha_revision', 'etiqueta' => 'Fecha de Revisión', 'valor' => '27/10/2020', 'placeholder' => 'Ej. 27/10/2020', 'requerido' => true, 'orden' => 3],
                ],
            ],
            [
                'nombre'      => 'Rechazo de Material (2 por hoja)',
                'codigo'      => '4ALM-18',
                'categoria'   => 'Almacén',
                'descripcion' => 'Formato oficial para registro de rechazo de material y solicitud de reposición (2 formatos por hoja Carta Vertical).',
                'vista_pdf'   => 'pdf.formatos.rechazo_material',
                'orientacion' => 'portrait',
                'campos'      => [
                    ['clave' => 'codigo',            'etiqueta' => 'Código',               'valor' => '4ALM-18',   'placeholder' => 'Ej. 4ALM-18',   'requerido' => true, 'orden' => 1],
                    ['clave' => 'fecha_elaboracion', 'etiqueta' => 'Fecha de Elaboración', 'valor' => '29-dic-25', 'placeholder' => 'Ej. 29-dic-25', 'requerido' => true, 'orden' => 2],
                    ['clave' => 'fecha_revision',    'etiqueta' => 'Fecha de Revisión',    'valor' => '05-ene-26', 'placeholder' => 'Ej. 05-ene-26', 'requerido' => true, 'orden' => 3],
                    ['clave' => 'fecha_aprobacion',  'etiqueta' => 'Fecha de Aprobación',  'valor' => '06-ene-26', 'placeholder' => 'Ej. 06-ene-26', 'requerido' => true, 'orden' => 4],
                    ['clave' => 'nivel_revision',    'etiqueta' => 'Nivel de Revisión',    'valor' => '0',         'placeholder' => 'Ej. 0',         'requerido' => true, 'orden' => 5],
                ],
            ],
            [
                'nombre'      => 'Reporte Diario de Reparaciones (2 por hoja)',
                'codigo'      => '4PRT-02',
                'categoria'   => 'Producción',
                'descripcion' => 'Formato oficial para registro diario de reparaciones y soldadura en piezas de moldura (2 reportes por hoja Carta Horizontal).',
                'vista_pdf'   => 'pdf.formatos.reporte_diario_reparaciones',
                'orientacion' => 'landscape',
                'campos'      => [
                    ['clave' => 'codigo',            'etiqueta' => 'Código',               'valor' => '4PRT-02',    'placeholder' => 'Ej. 4PRT-02',    'requerido' => true, 'orden' => 1],
                    ['clave' => 'fecha_elaboracion', 'etiqueta' => 'Fecha de Elaboración', 'valor' => '28/11/2025', 'placeholder' => 'Ej. 28/11/2025', 'requerido' => true, 'orden' => 2],
                    ['clave' => 'fecha_revision',    'etiqueta' => 'Fecha de Revisión',    'valor' => '28/11/2025', 'placeholder' => 'Ej. 28/11/2025', 'requerido' => true, 'orden' => 3],
                    ['clave' => 'fecha_aprobacion',  'etiqueta' => 'Fecha de Aprobación',  'valor' => '01/12/2025', 'placeholder' => 'Ej. 01/12/2025', 'requerido' => true, 'orden' => 4],
                    ['clave' => 'nivel_revision',    'etiqueta' => 'Nivel de Revisión',    'valor' => '0',          'placeholder' => 'Ej. 0',          'requerido' => true, 'orden' => 5],
                ],
            ],
        ];

        foreach ($formatos as $item) {
            $formatoId = DB::table('formatos_impresion')
                ->where('vista_pdf', '=', $item['vista_pdf'], 'and')
                ->value('id');

            if (! $formatoId) {
                $formatoId = DB::table('formatos_impresion')->insertGetId([
                    'nombre'         => $item['nombre'],
                    'codigo'         => $item['codigo'],
                    'categoria'      => $item['categoria'],
                    'descripcion'    => $item['descripcion'],
                    'tipo_origen'    => 'plantilla',
                    'vista_pdf'      => $item['vista_pdf'],
                    'orientacion'    => $item['orientacion'],
                    'archivo_path'   => null,
                    'archivo_nombre' => null,
                    'archivo_size'   => null,
                    'activo'         => true,
                    'created_by'     => null,
                    'updated_by'     => null,
                    'created_at'     => $now,
                    'updated_at'     => $now,
                ]);
            }

            foreach ($item['campos'] as $campo) {
                $exists = DB::table('formato_campos')
                    ->where('formato_id', '=', $formatoId, 'and')
                    ->where('clave', '=', $campo['clave'], 'and')
                    ->exists();

                if (! $exists) {
                    DB::table('formato_campos')->insert([
                        'formato_id'  => $formatoId,
                        'clave'       => $campo['clave'],
                        'etiqueta'    => $campo['etiqueta'],
                        'valor'       => $campo['valor'],
                        'tipo_input'  => 'text',
                        'placeholder' => $campo['placeholder'],
                        'requerido'   => $campo['requerido'],
                        'orden'       => $campo['orden'],
                        'created_at'  => $now,
                        'updated_at'  => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('formatos_impresion')) {
            return;
        }

        DB::table('formatos_impresion')
            ->whereIn('vista_pdf', [
                'pdf.formatos.salida_material',
                'pdf.formatos.control_tiempo_extra',
                'pdf.formatos.rechazo_material',
                'pdf.formatos.reporte_diario_reparaciones',
            ])
            ->delete();
    }
};
