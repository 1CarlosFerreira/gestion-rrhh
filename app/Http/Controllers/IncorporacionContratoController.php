<?php

namespace App\Http\Controllers;

use App\Actions\Respaldos\GestionarIncorporacionContrato;
use App\Http\Requests\Respaldos\IncorporacionContratoRequest;
use App\Models\ContratoRespaldo;
use Illuminate\Http\RedirectResponse;

class IncorporacionContratoController extends Controller
{
    public function __construct(private readonly GestionarIncorporacionContrato $accion) {}

    public function confirmar(IncorporacionContratoRequest $request, ContratoRespaldo $contrato): RedirectResponse
    {
        $this->accion->confirmar($contrato, $request->user(), $request->validated());

        return back()->with('status', 'Incorporación confirmada y vínculo registrado en Dotación.');
    }

    public function retrasar(IncorporacionContratoRequest $request, ContratoRespaldo $contrato): RedirectResponse
    {
        $this->accion->retrasar($contrato, $request->user(), $request->validated());

        return back()->with('status', 'Retraso informado. La incorporación sigue pendiente.');
    }

    public function noPresentacion(IncorporacionContratoRequest $request, ContratoRespaldo $contrato): RedirectResponse
    {
        $this->accion->noPresentacion($contrato, $request->user(), $request->validated());

        return back()->with('status', 'No presentación registrada para revisión de Gestión de Personas.');
    }
}
