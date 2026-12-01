@if(isset($documentManifest) && $documentManifest !== null)
    <style>
        .ot-doc-annex { page-break-before: always; font-family: Helvetica, Arial, sans-serif; font-size: 9px; color: #1e293b; }
        .ot-doc-annex h2 { font-size: 15px; color: #033966; margin: 0 0 8px; }
        .ot-doc-annex p { margin: 4px 0 8px; }
        .ot-doc-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .ot-doc-table thead { display: table-header-group; }
        .ot-doc-table th { background: #033966; color: #fff; text-align: left; }
        .ot-doc-table th, .ot-doc-table td { border: 1px solid #cbd5e1; padding: 5px; vertical-align: top; word-wrap: break-word; }
        .ot-doc-table tr { page-break-inside: avoid; }
        .ot-doc-meta { color: #475569; font-size: 8px; }
        .ot-doc-warning { color: #92400e; }
    </style>
    <div class="ot-doc-annex">
        <h2>Anexo: documentos asociados a la Orden de Trabajo</h2>
        <p><strong>OT {{ $workOrder->id }} — {{ $molding->nombre ?? 'Sin moldura' }}</strong></p>
        <p>
            Inventario al {{ $documentManifest['generated_at']->format('d/m/Y H:i') }}
            ({{ config('app.timezone') }}).
            Total: {{ count($documentManifest['documents']) }} documento(s), incluidas las versiones guardadas.
        </p>
        <p class="ot-doc-meta">
            La fecha indica su origen: creación del PDF, registro en BD o última carga registrada en auditoría.
            “Sin fecha verificable” significa que no existe evidencia suficiente para fechar el archivo;
            la fecha de copia o modificación del servidor no se usa como fecha de creación.
            Los reportes de piezas y PTA generados al consultar no se cuentan como adjuntos guardados.
        </p>
        @if($documentManifest['errors'])
            <p class="ot-doc-warning">
                Inventario parcial: no se pudo consultar {{ implode(', ', $documentManifest['errors']) }}.
                Revise el registro del sistema antes de considerar completo este listado.
            </p>
        @endif
        <table class="ot-doc-table">
            <thead>
                <tr>
                    <th style="width: 4%;">N.º</th>
                    <th style="width: 21%;">Tipo de documento</th>
                    <th style="width: 10%;">Clase</th>
                    <th style="width: 37%;">Nombre del archivo / versión</th>
                    <th style="width: 20%;">Fecha de creación / registro / carga</th>
                    <th style="width: 8%;">Estado</th>
                </tr>
            </thead>
            <tbody>
                @forelse($documentManifest['documents'] as $document)
                    <tr>
                        <td>{{ $loop->iteration }}</td>
                        <td>{{ $document['type'] }}</td>
                        <td>{{ $document['class'] ?: 'General' }}</td>
                        <td>{{ $document['name'] }}<br><span class="ot-doc-meta">{{ $document['detail'] }}</span></td>
                        <td>
                            {{ $document['date'] ?: 'Sin fecha verificable' }}
                            @if($document['date'])<br><span class="ot-doc-meta">{{ $document['date_source'] }}</span>@endif
                        </td>
                        <td>{{ $document['available'] ? 'Disponible' : 'No localizado' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6">No hay documentos adjuntos registrados para esta OT.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endif
