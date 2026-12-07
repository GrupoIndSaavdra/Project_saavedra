<?php

namespace App\Http\Controllers;

use App\Models\Clase;
use App\Models\Moldura;
use App\Models\Orden_trabajo;

class ProgresoProcesosController extends Controller
{
    public function show()
    {
        $ot = $this->almacenarDatos();
        if ($ot != 0) {
            return view('processesAdmin.verProcesos', ['ot' => $ot]);
        }

        return view('processesAdmin.verProcesos');
    }

    /**
     * @return array<int, array<int, mixed>>|int
     */
    public function almacenarDatos()
    {
        $clases = Clase::query()
            ->with('piezas')
            ->where('finalizada', '=', 0, 'and')
            ->get();
        if ($clases->isEmpty()) {
            return 0;
        }

        $ordenesMap = Orden_trabajo::all()->keyBy('id');
        $moldurasMap = Moldura::all()->keyBy('id');
        $woController = new WOController();

        $ot = [];

        foreach ($clases as $clase) {
            $ordenT = $ordenesMap->get($clase->id_ot);
            $moldura = $ordenT ? $moldurasMap->get($ordenT->id_moldura) : null;

            $fila = array_fill(0, 26, 0);
            $fila[0] = $ordenT ? $ordenT->id : null;
            $fila[1] = $moldura ? $moldura->nombre : '?';
            $fila[2] = $clase->nombre.' '.$clase->tamanio;

            $processMap = [
                3 => 'Cepillado',
                4 => 'Desbaste Exterior',
                5 => 'Revision Laterales',
                6 => 'Primera Operacion',
                7 => 'Barreno Maniobra',
                8 => 'Segunda Operacion',
                9 => 'Soldadura y Soldadura PTA',
                10 => 'Rectificado',
                11 => 'Asentado',
                12 => 'Calificado',
                14 => 'Barreno Profundidad',
                15 => 'Cavidades',
                16 => 'Copiado',
                17 => 'Operacion Equipo_1 operacion',
                18 => 'Operacion Equipo_2 operacion',
            ];

            foreach ($processMap as $colIndex => $procName) {
                $badData = [];
                $pieces = $woController->getPieces($clase, $procName, $badData);
                $fila[$colIndex] = $pieces['good'] ?? 0;
            }

            // Acabado Bombillo / Molde
            $badAcabado = [];
            $acabadoProc = $clase->getBaseType() === 'Molde' ? 'Acabado Molde' : 'Acabado Bombillo';
            $acabadoPieces = $woController->getPieces($clase, $acabadoProc, $badAcabado);
            $fila[13] = $acabadoPieces['good'] ?? 0;

            $fila[25] = $clase->pedido;
            $ot[] = $fila;
        }

        return ! empty($ot) ? $ot : 0;
    }
}
