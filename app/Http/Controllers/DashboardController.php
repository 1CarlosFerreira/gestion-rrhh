<?php

namespace App\Http\Controllers;

use App\Models\ContratoRespaldo;
use App\Models\RespaldoAdministrativo;
use App\Models\SolicitudRespaldo;
use App\Services\Dashboard\ConsultarCentroTrabajo;
use App\Services\Dashboard\PresentarCentroTrabajo;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, ConsultarCentroTrabajo $centro, PresentarCentroTrabajo $presentar): View
    {
        $actor = $request->user();
        $consultaTareas = $centro->tareas($actor);
        $consultaSeguimiento = $centro->seguimiento($actor);
        $totalTareas = (clone $consultaTareas)->count();
        $totalSeguimiento = (clone $consultaSeguimiento)->count();
        $tareas = (clone $consultaTareas)->limit(5)->get()->map(fn ($tramite) => $presentar->fila($tramite, $actor, true));
        $seguimiento = (clone $consultaSeguimiento)->limit(5)->get()->map(fn ($tramite) => $presentar->fila($tramite, $actor, false));
        $accesos = collect([
            $actor->can('crear-ausencia') ? ['Nueva ausencia', route('ausencias.create')] : null,
            $actor->can('crear-reemplazo') ? ['Nuevo reemplazo', route('reemplazos.create')] : null,
            $actor->can('viewAny', RespaldoAdministrativo::class) ? ['Banco de respaldos', route('respaldos.index')] : null,
            $actor->can('viewAny', SolicitudRespaldo::class) ? ['Solicitudes de respaldo', route('solicitudes-respaldo.index')] : null,
            $actor->active && $actor->can('solicitudes_respaldo.ver_recibidas') ? ['Respaldos recibidos', route('solicitudes-respaldo.recibidas')] : null,
            $actor->can('viewAny', ContratoRespaldo::class) ? ['Contrataciones', route('contratos-respaldo.index')] : null,
            $actor->can('admin.usuarios') ? ['Usuarios', route('admin.usuarios.index')] : null,
            $actor->can('admin.roles_permisos') ? ['Roles y permisos', route('admin.roles-permisos.index')] : null,
            $actor->can('accesos_operativos.ver') ? ['Accesos operativos', route('admin.accesos.index')] : null,
            $actor->can('calidades_contractuales.ver') ? ['Calidades contractuales', route('admin.calidades.index')] : null,
            $actor->can('tipos_unidad_organizacional.gestionar') ? ['Tipos organizacionales', route('admin.tipos-organizacionales.index')] : null,
        ])->filter()->values();

        return view('dashboard', compact('totalTareas', 'totalSeguimiento', 'tareas', 'seguimiento', 'accesos'));
    }
}
