<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('formatos_impresion')) {
            Schema::create('formatos_impresion', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 160);
                $table->string('codigo', 50)->nullable()->index();
                $table->string('categoria', 80)->default('General')->index();
                $table->string('descripcion', 300)->nullable();
                $table->string('tipo_origen', 20)->default('archivo')->index(); // plantilla | archivo
                $table->string('vista_pdf', 120)->nullable();
                $table->string('orientacion', 15)->default('landscape'); // landscape | portrait
                $table->string('archivo_path', 255)->nullable();
                $table->string('archivo_nombre', 255)->nullable();
                $table->unsignedBigInteger('archivo_size')->nullable();
                $table->boolean('activo')->default(true)->index();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('formato_campos')) {
            Schema::create('formato_campos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('formato_id');
                $table->string('clave', 60);
                $table->string('etiqueta', 100);
                $table->string('valor', 255)->nullable();
                $table->string('tipo_input', 20)->default('text'); // text | number
                $table->string('placeholder', 120)->nullable();
                $table->boolean('requerido')->default(false);
                $table->unsignedSmallInteger('orden')->default(0);
                $table->timestamps();

                $table->unique(['formato_id', 'clave'], 'formato_campos_formato_clave_unique');
                $table->foreign('formato_id', 'formato_campos_formato_id_foreign')
                    ->references('id')
                    ->on('formatos_impresion')
                    ->onDelete('cascade');
            });
        }

        $this->seedInitialFormats();
    }

    public function down(): void
    {
        Schema::dropIfExists('formato_campos');
        Schema::dropIfExists('formatos_impresion');
    }

    private function seedInitialFormats(): void
    {
        $now = now();

        // 1. Requisición Interna Insumos, Herramientas y Materiales (F-ALT-REI)
        $reqId = DB::table('formatos_impresion')
            ->where('vista_pdf', '=', 'pdf.formatos.requisicion_interna', 'and')
            ->value('id');

        if (! $reqId) {
            $reqId = DB::table('formatos_impresion')->insertGetId([
                'nombre'         => 'Requisición Interna Insumos, Herramientas y Materiales',
                'codigo'         => 'F-ALT-REI',
                'categoria'      => 'Almacén',
                'descripcion'    => 'Formato oficial de Almacén Tecámac para solicitud interna de insumos, herramientas y materiales (1 formato por hoja Carta Horizontal).',
                'tipo_origen'    => 'plantilla',
                'vista_pdf'      => 'pdf.formatos.requisicion_interna',
                'orientacion'    => 'landscape',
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

        $reqFields = [
            [
                'clave'       => 'codigo',
                'etiqueta'    => 'Código',
                'valor'       => 'F-ALT-REI',
                'tipo_input'  => 'text',
                'placeholder' => 'Ej. F-ALT-REI',
                'requerido'   => true,
                'orden'       => 1,
            ],
            [
                'clave'       => 'version',
                'etiqueta'    => 'Versión',
                'valor'       => '3',
                'tipo_input'  => 'text',
                'placeholder' => 'Ej. 3',
                'requerido'   => false,
                'orden'       => 2,
            ],
            [
                'clave'       => 'fecha_revision',
                'etiqueta'    => 'Fecha de Revisión',
                'valor'       => '12 Febrero 2024',
                'tipo_input'  => 'text',
                'placeholder' => 'Ej. 12 Febrero 2024',
                'requerido'   => true,
                'orden'       => 3,
            ],
            [
                'clave'       => 'folio',
                'etiqueta'    => 'Folio',
                'valor'       => null,
                'tipo_input'  => 'text',
                'placeholder' => 'Dejar vacío para llenar a mano',
                'requerido'   => false,
                'orden'       => 4,
            ],
        ];

        foreach ($reqFields as $field) {
            $exists = DB::table('formato_campos')
                ->where('formato_id', '=', $reqId, 'and')
                ->where('clave', '=', $field['clave'], 'and')
                ->exists();

            if (! $exists) {
                DB::table('formato_campos')->insert(array_merge($field, [
                    'formato_id' => $reqId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        // 2. Vale de Consumo (4ALM-02 — 4 por hoja)
        $valeId = DB::table('formatos_impresion')
            ->where('vista_pdf', '=', 'pdf.formatos.vale_consumo', 'and')
            ->value('id');

        if (! $valeId) {
            $valeId = DB::table('formatos_impresion')->insertGetId([
                'nombre'         => 'Vale de Consumo (4 por hoja)',
                'codigo'         => '4ALM-02',
                'categoria'      => 'Almacén',
                'descripcion'    => 'Formato oficial de Vale de Consumo en cuadrícula 2×2 listo para imprimir y cortar (4 vales por hoja Carta Horizontal).',
                'tipo_origen'    => 'plantilla',
                'vista_pdf'      => 'pdf.formatos.vale_consumo',
                'orientacion'    => 'landscape',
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

        $valeFields = [
            [
                'clave'       => 'codigo',
                'etiqueta'    => 'Código',
                'valor'       => '4ALM-02',
                'tipo_input'  => 'text',
                'placeholder' => 'Ej. 4ALM-02',
                'requerido'   => true,
                'orden'       => 1,
            ],
            [
                'clave'       => 'fecha_elaboracion',
                'etiqueta'    => 'Fecha de Elaboración',
                'valor'       => '12-sep-25',
                'tipo_input'  => 'text',
                'placeholder' => 'Ej. 12-sep-25',
                'requerido'   => true,
                'orden'       => 2,
            ],
            [
                'clave'       => 'fecha_revision',
                'etiqueta'    => 'Fecha de Revisión',
                'valor'       => '12-sep-25',
                'tipo_input'  => 'text',
                'placeholder' => 'Ej. 12-sep-25',
                'requerido'   => true,
                'orden'       => 3,
            ],
            [
                'clave'       => 'fecha_aprobacion',
                'etiqueta'    => 'Fecha de Aprobación',
                'valor'       => '14-oct-25',
                'tipo_input'  => 'text',
                'placeholder' => 'Ej. 14-oct-25',
                'requerido'   => true,
                'orden'       => 4,
            ],
            [
                'clave'       => 'nivel_revision',
                'etiqueta'    => 'Nivel de Revisión',
                'valor'       => '0',
                'tipo_input'  => 'text',
                'placeholder' => 'Ej. 0',
                'requerido'   => true,
                'orden'       => 5,
            ],
        ];

        foreach ($valeFields as $field) {
            $exists = DB::table('formato_campos')
                ->where('formato_id', '=', $valeId, 'and')
                ->where('clave', '=', $field['clave'], 'and')
                ->exists();

            if (! $exists) {
                DB::table('formato_campos')->insert(array_merge($field, [
                    'formato_id' => $valeId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }
    }
};
