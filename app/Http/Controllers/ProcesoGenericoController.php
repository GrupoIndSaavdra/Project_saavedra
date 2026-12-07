<?php

namespace App\Http\Controllers;

use App\Models\ProcesoGenerico_pza;

class ProcesoGenericoController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Guarda la captura simple (Cumple Si/No + observaciones) para procesos personalizados (Camino A).
     *
     * @param  mixed  $request
     * @param  int|null  $index
     */
    public function storePiece($request, $index = null)
    {
        if ($index !== null) {
            $pieceId = $request->piece[$index] ?? null;
            if (! $pieceId) {
                return;
            }
            $piece = ProcesoGenerico_pza::query()->find($pieceId);
            if (! $piece) {
                return;
            }

            $piece->fill([
                'cumple'        => $request->cumple[$index] ?? 'Si',
                'observaciones' => $request->observaciones[$index] ?? null,
            ]);

            $errInput = $request->error[$index] ?? 'Ninguno';
            $cumpleInput = $request->cumple[$index] ?? 'Si';
            if ($errInput === 'Fundicion') {
                $piece->error = 'Fundicion';
            } else {
                $piece->error = $cumpleInput === 'Si' ? $errInput : 'Maquinado';
            }
        } else {
            $pieceId = $request->piece;
            if (! $pieceId) {
                return;
            }
            $piece = ProcesoGenerico_pza::query()->find($pieceId);
            if (! $piece) {
                return;
            }

            $piece->fill($request->only(['cumple', 'observaciones']));

            $errInput = $request->error ?? 'Ninguno';
            $cumpleInput = $request->cumple ?? 'Si';
            if ($errInput === 'Fundicion') {
                $piece->error = 'Fundicion';
            } else {
                $piece->error = $cumpleInput === 'Si' ? $errInput : 'Maquinado';
            }
        }

        $piece->estado = 2;
        $piece->save();
    }
}
