<?php

namespace App\Http\Controllers;

use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Http\Requests\Respaldos\AsignarRespaldoRequest;
use App\Http\Requests\Respaldos\GuardarSolicitudRespaldoRequest;
use App\Http\Requests\Respaldos\MotivoSolicitudRespaldoRequest;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAsignacion;
use App\Models\SolicitudRespaldo;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Services\Accesos\AccesoOperativoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SolicitudRespaldoController extends Controller
{
    public function index(Request $request, AccesoOperativoService $accesos): View
    {
        Gate::authorize('viewAny', SolicitudRespaldo::class);
        $gp = Gate::allows('reviewAny', SolicitudRespaldo::class);
        $ids = $accesos->unidadesAccesibles($request->user(), now())->pluck('id');
        $solicitudes = SolicitudRespaldo::query()->with(['tramite.estadoTramite', 'unidadSolicitante', 'unidadReceptora'])
            ->withCount(['asignaciones as cantidad_asignada' => fn ($q) => $q->whereNull('liberado_at')])
            ->when(! $gp, fn ($q) => $q->whereIn('unidad_solicitante_id', $ids))
            ->orderByDesc('id')->paginate(20);

        return view('solicitudes-respaldo.index', compact('solicitudes', 'gp'));
    }

    public function create(Request $request, AccesoOperativoService $accesos): View
    {
        abort_unless($request->user()->can('solicitudes_respaldo.crear'), 403);
        $unidades = $accesos->unidadesAccesibles($request->user(), now());
        $entrada = $request->validate(['ausencia' => ['nullable', 'integer', 'min:1']]);
        $ausencias = TramiteAusencia::query()->with('tramite')->whereHas('tramite.estadoTramite', fn ($q) => $q->where('codigo', 'APROBADA'))
            ->whereHas('tramite', fn ($q) => $q->whereIn('unidad_organizacional_id', $unidades->pluck('id')))
            ->when(isset($entrada['ausencia']), fn ($q) => $q->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$entrada['ausencia']]))
            ->latest('id')->limit(50)->get()
            ->filter(fn ($ausencia) => Gate::forUser($request->user())->allows('ver-historial-ausencia', $ausencia->tramite));

        $ausenciaInicial = $ausencias->firstWhere('id', $entrada['ausencia'] ?? null);

        return view('solicitudes-respaldo.form', compact('unidades', 'ausencias', 'ausenciaInicial'));
    }

    public function store(GuardarSolicitudRespaldoRequest $request, GestionarSolicitudesRespaldo $accion): RedirectResponse
    {
        $solicitud = $accion->crear($request->user(), $request->validated());

        return redirect()->route('solicitudes-respaldo.show', $solicitud)->with('status', 'Borrador registrado.');
    }

    public function edit(Request $request, SolicitudRespaldo $solicitud, AccesoOperativoService $accesos): View
    {
        Gate::authorize('update', $solicitud);
        $unidades = $accesos->unidadesAccesibles($request->user(), now());
        $ausencias = $solicitud->tramite_ausencia_id === null ? collect() : TramiteAusencia::query()
            ->with('tramite')->whereKey($solicitud->tramite_ausencia_id)->get()
            ->filter(fn ($ausencia) => Gate::forUser($request->user())->allows('ver-historial-ausencia', $ausencia->tramite));

        return view('solicitudes-respaldo.form', compact('solicitud', 'unidades', 'ausencias'));
    }

    public function update(GuardarSolicitudRespaldoRequest $request, SolicitudRespaldo $solicitud, GestionarSolicitudesRespaldo $accion): RedirectResponse
    {
        $accion->actualizar($solicitud, $request->user(), $request->validated());

        return redirect()->route('solicitudes-respaldo.show', $solicitud)->with('status', 'Borrador actualizado.');
    }

    public function show(SolicitudRespaldo $solicitud): View
    {
        Gate::authorize('view', $solicitud);
        $solicitud->load(['tramite.estadoTramite', 'tramite.historial', 'unidadSolicitante', 'unidadReceptora', 'asignaciones.respaldo.tramite', 'asignaciones.version', 'asignaciones.unidadReceptora', 'asignaciones.contratoActivo.tramite.estadoTramite', 'asignaciones.contratoActivo.unidadReceptora', 'asignaciones.contratoActivo.formalizacion.incorporacion', 'asignaciones.contratoActivo.ultimoRetraso']);
        $gp = Gate::allows('reviewAny', SolicitudRespaldo::class);
        $compatibles = $gp && $solicitud->tramite->estadoTramite?->codigo === 'ENVIADA_GESTION_PERSONAS'
            ? $this->compatibles($solicitud->fecha_desde->toDateString(), $solicitud->fecha_hasta->toDateString()) : collect();

        $elegibles = RespaldoAsignacion::query()->elegiblesParaContratacion()->whereIn('id', $solicitud->asignaciones->modelKeys())->pluck('id');

        return view('solicitudes-respaldo.show', compact('solicitud', 'gp', 'compatibles', 'elegibles'));
    }

    public function send(Request $request, SolicitudRespaldo $solicitud, GestionarSolicitudesRespaldo $accion): RedirectResponse
    {
        $codigo = $solicitud->tramite->estadoTramite?->codigo === 'DEVUELTA_PARA_CORRECCION' ? 'REENVIAR' : 'ENVIAR';
        $accion->transitar($solicitud, $request->user(), $codigo);

        return back()->with('status', 'Solicitud enviada a Gestión de Personas.');
    }

    public function decide(MotivoSolicitudRespaldoRequest $request, SolicitudRespaldo $solicitud, GestionarSolicitudesRespaldo $accion): RedirectResponse
    {
        abort_unless(in_array($request->input('decision'), ['DEVOLVER', 'RECHAZAR'], true), 422);
        $accion->transitar($solicitud, $request->user(), $request->input('decision'), $request->validated('motivo'));

        return back()->with('status', 'Decisión registrada.');
    }

    public function cancel(MotivoSolicitudRespaldoRequest $request, SolicitudRespaldo $solicitud, GestionarSolicitudesRespaldo $accion): RedirectResponse
    {
        $accion->transitar($solicitud, $request->user(), 'CANCELAR', $request->validated('motivo'));

        return back()->with('status', 'Solicitud cancelada.');
    }

    public function assign(AsignarRespaldoRequest $request, SolicitudRespaldo $solicitud, GestionarSolicitudesRespaldo $accion): RedirectResponse
    {
        $datos = $request->validated();
        $accion->asignar($request->user(), RespaldoAdministrativo::findOrFail($datos['respaldo_id']), $solicitud,
            $datos['unidad_receptora_id'], $datos['fecha_desde'], $datos['fecha_hasta'], $datos['fundamento']);

        return back()->with('status', 'Respaldo asignado.');
    }

    public function direct(Request $request): View
    {
        Gate::authorize('assignDirect', SolicitudRespaldo::class);
        $unidades = UnidadOrganizacional::query()->where('activo', true)->orderBy('nombre')->get();
        $compatibles = collect();
        if ($request->filled(['fecha_desde', 'fecha_hasta'])) {
            $request->validate(['fecha_desde' => ['date_format:Y-m-d'], 'fecha_hasta' => ['date_format:Y-m-d', 'after_or_equal:fecha_desde']]);
            $compatibles = $this->compatibles($request->input('fecha_desde'), $request->input('fecha_hasta'));
        }

        return view('solicitudes-respaldo.direct', compact('unidades', 'compatibles'));
    }

    public function storeDirect(AsignarRespaldoRequest $request, GestionarSolicitudesRespaldo $accion): RedirectResponse
    {
        $datos = $request->validated();
        $accion->asignar($request->user(), RespaldoAdministrativo::findOrFail($datos['respaldo_id']), null,
            $datos['unidad_receptora_id'], $datos['fecha_desde'], $datos['fecha_hasta'], $datos['fundamento']);

        return redirect()->route('solicitudes-respaldo.recibidas')->with('status', 'Asignación directa registrada.');
    }

    public function received(Request $request, AccesoOperativoService $accesos): View
    {
        abort_unless($request->user()->active && $request->user()->can('solicitudes_respaldo.ver_recibidas'), 403);
        $gp = Gate::allows('release', SolicitudRespaldo::class);
        $ids = $accesos->unidadesAccesibles($request->user(), now())->pluck('id');
        $asignaciones = RespaldoAsignacion::query()->with(['respaldo.tramite', 'unidadReceptora', 'version', 'contratoActivo.tramite.estadoTramite', 'contratoActivo.unidadReceptora', 'contratoActivo.formalizacion.incorporacion', 'contratoActivo.ultimoRetraso'])
            ->when(! $gp, fn ($q) => $q->whereIn('unidad_receptora_id', $ids))->orderByDesc('id')->paginate(20);
        $elegibles = RespaldoAsignacion::query()->elegiblesParaContratacion()->whereIn('id', $asignaciones->getCollection()->modelKeys())->pluck('id');

        return view('solicitudes-respaldo.received', compact('asignaciones', 'gp', 'elegibles'));
    }

    public function release(MotivoSolicitudRespaldoRequest $request, RespaldoAsignacion $asignacion, GestionarSolicitudesRespaldo $accion): RedirectResponse
    {
        $accion->liberar($request->user(), $asignacion, $request->validated('motivo'));

        return back()->with('status', 'Asignación liberada.');
    }

    private function compatibles(string $desde, string $hasta)
    {
        return RespaldoAdministrativo::query()->with(['tramite', 'vigente'])
            ->whereHas('tramite.estadoTramite', fn ($q) => $q->where('codigo', 'DISPONIBLE'))
            ->whereHas('vigente', fn ($q) => $q->whereDate('fecha_desde', '<=', $desde)->whereDate('fecha_hasta', '>=', $hasta))
            ->whereDoesntHave('correccionPendiente')->whereDoesntHave('asignaciones', fn ($q) => $q->whereNull('liberado_at'))
            ->orderBy('id')->limit(50)->get();
    }
}
