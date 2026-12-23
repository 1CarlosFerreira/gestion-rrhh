<?php

namespace App\Http\Controllers;

use App\Http\Requests\CentroTrabajoRequest;
use App\Models\EstadoTramite;
use App\Models\UnidadOrganizacional;
use App\Services\Dashboard\ConsultarCentroTrabajo;
use App\Services\Dashboard\PresentarCentroTrabajo;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CentroTrabajoController extends Controller
{
    public function tareas(CentroTrabajoRequest $request, ConsultarCentroTrabajo $centro, PresentarCentroTrabajo $presentar): View
    {
        return $this->listar($request, $centro, $presentar, true);
    }

    public function seguimiento(CentroTrabajoRequest $request, ConsultarCentroTrabajo $centro, PresentarCentroTrabajo $presentar): View
    {
        return $this->listar($request, $centro, $presentar, false);
    }

    private function listar(CentroTrabajoRequest $request, ConsultarCentroTrabajo $centro, PresentarCentroTrabajo $presentar, bool $tareas): View
    {
        $filtros = $request->validated();
        $consulta = $tareas ? $centro->tareas($request->user(), $filtros) : $centro->seguimiento($request->user(), $filtros);
        $universo = $tareas ? $centro->tareas($request->user()) : $centro->seguimiento($request->user());
        $unidades = UnidadOrganizacional::query()->whereIn('id', DB::query()->fromSub((clone $universo)->reorder(), 'trabajo')->select('unidad_trabajo_id'))->orderBy('nombre')->get(['id', 'nombre']);
        $estados = EstadoTramite::query()->whereIn('id', (clone $universo)->reorder()->select('estado_tramite_id'))->orderBy('nombre')->get(['codigo', 'nombre'])->unique('codigo');
        $registros = $consulta->paginate(20)->withQueryString();
        $filas = $registros->getCollection()->map(fn ($tramite) => $presentar->fila($tramite, $request->user(), $tareas));

        return view('centro-trabajo.index', compact('registros', 'filas', 'filtros', 'tareas', 'unidades', 'estados') + ['procesos' => ConsultarCentroTrabajo::PROCESOS]);
    }
}
