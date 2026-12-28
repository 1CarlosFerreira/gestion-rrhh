<?php

namespace App\Http\Controllers;

use App\Actions\Respaldos\AdministrarRespaldo;
use App\Http\Requests\GuardarRespaldoExternoRequest;
use App\Models\Persona;
use App\Models\RespaldoAdministrativo;
use App\Models\Tramite;
use App\Models\TramiteAdjunto;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RespaldoAdministrativoController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', RespaldoAdministrativo::class);
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'], 'origen' => ['nullable', 'in:AUSENCIA,EXTERNO'],
            'estado' => ['nullable', 'in:PENDIENTE_AUTORIZACION,DISPONIBLE,CONSUMIDO,RECHAZADO'],
            'unidad' => ['nullable', 'integer'], 'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $buscar = trim($filtros['buscar'] ?? '');
        $respaldos = RespaldoAdministrativo::query()->with(['formalizacion', 'tramite.estadoTramite', 'vigente.funcionario', 'vigente.unidad'])
            ->when($filtros['origen'] ?? null, fn ($q, $origen) => $q->where('origen', $origen))
            ->when($filtros['estado'] ?? null, fn ($q, $estado) => $estado === 'CONSUMIDO'
                ? $q->whereHas('formalizacion')
                : $q->whereDoesntHave('formalizacion')->whereHas('tramite.estadoTramite', fn ($e) => $e->where('codigo', $estado)))
            ->when($buscar !== '', function ($q) use ($buscar): void {
                $q->where(function ($q) use ($buscar): void {
                    $q->whereHas('tramite', fn ($t) => $t->where('codigo', 'like', $buscar.'%'))
                        ->orWhereHas('vigente', fn ($v) => $v->where('referencia_acto', 'like', '%'.$buscar.'%')
                            ->orWhereHas('funcionario', fn ($p) => $p->buscar($buscar)));
                });
            })
            ->when($filtros['unidad'] ?? null, fn ($q, $id) => $q->whereHas('vigente', fn ($v) => $v->where('unidad_origen_id', $id)))
            ->when($filtros['fecha_desde'] ?? null, fn ($q, $fecha) => $q->whereHas('vigente', fn ($v) => $v->whereDate('fecha_hasta', '>=', $fecha)))
            ->when($filtros['fecha_hasta'] ?? null, fn ($q, $fecha) => $q->whereHas('vigente', fn ($v) => $v->whereDate('fecha_desde', '<=', $fecha)))
            ->orderByDesc('id')->paginate(15)->withQueryString();

        return view('respaldos.index', ['respaldos' => $respaldos, 'filtros' => $filtros, 'unidades' => UnidadOrganizacional::query()->orderBy('nombre')->get()]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', RespaldoAdministrativo::class);
        $buscar = trim((string) $request->query('buscar', ''));
        $ausencias = TramiteAusencia::query()->with(['tramite', 'funcionario', 'unidadDotacion'])
            ->whereHas('tramite.estadoTramite', fn ($q) => $q->where('codigo', 'APROBADA'))
            ->whereDoesntHave('respaldoAdministrativo')
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')->from('respaldo_transitorio_versiones as version')
                    ->whereColumn('version.funcionario_origen_id', 'tramite_ausencias.funcionario_id')
                    ->whereColumn('version.fecha_desde', '<=', 'tramite_ausencias.fecha_hasta')
                    ->whereColumn('version.fecha_hasta', '>=', 'tramite_ausencias.fecha_desde')
                    ->whereNotExists(fn ($posterior) => $posterior->selectRaw('1')->from('respaldo_transitorio_versiones as siguiente')
                        ->whereColumn('siguiente.respaldo_id', 'version.respaldo_id')->whereColumn('siguiente.version', '>', 'version.version'));
            })
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')->from('respaldos_administrativos as respaldo')
                    ->join('respaldo_administrativo_versiones as version', 'version.id', '=', 'respaldo.version_vigente_id')
                    ->join('tramites as tramite', 'tramite.id', '=', 'respaldo.tramite_id')
                    ->join('estados_tramite as estado', 'estado.id', '=', 'tramite.estado_tramite_id')
                    ->whereIn('estado.codigo', ['DISPONIBLE', 'PENDIENTE_AUTORIZACION'])
                    ->whereColumn('version.funcionario_origen_id', 'tramite_ausencias.funcionario_id')
                    ->whereColumn('version.fecha_desde', '<=', 'tramite_ausencias.fecha_hasta')
                    ->whereColumn('version.fecha_hasta', '>=', 'tramite_ausencias.fecha_desde');
            })
            ->when($buscar !== '', fn ($q) => $q->whereHas('tramite', fn ($t) => $t->where('codigo', 'like', $buscar.'%')))
            ->orderByDesc('id')->paginate(15)->withQueryString();

        return view('respaldos.create', ['ausencias' => $ausencias]);
    }

    public function storeInternal(Tramite $ausencia, Request $request, AdministrarRespaldo $administrar): RedirectResponse
    {
        Gate::authorize('create', RespaldoAdministrativo::class);
        abort_unless($ausencia->tipoTramite?->codigo === 'AUSENCIA', 404);
        $respaldo = $administrar->registrarInterno($ausencia->ausencia()->firstOrFail(), $request->user());

        return redirect()->route('respaldos.show', $respaldo->tramite)->with('status', 'Respaldo registrado.');
    }

    public function createExternal(): View
    {
        Gate::authorize('create', RespaldoAdministrativo::class);

        return view('respaldos.external', ['personas' => Persona::query()->where('active', true)->orderBy('apellido_paterno')->get(),
            'unidades' => UnidadOrganizacional::query()->where('activo', true)->orderBy('nombre')->get(), 'respaldo' => null]);
    }

    public function storeExternal(GuardarRespaldoExternoRequest $request, AdministrarRespaldo $administrar): RedirectResponse
    {
        $respaldo = $administrar->proponerExterno($request->safe()->except('archivo'), $request->file('archivo'), $request->user());

        return redirect()->route('respaldos.show', $respaldo->tramite)->with('status', 'Propuesta registrada.');
    }

    public function show(Tramite $tramite): View
    {
        $respaldo = $this->respaldo($tramite);
        Gate::authorize('view', $respaldo);
        $respaldo->load(['tramite.estadoTramite', 'ausencia.tramite', 'vigente.funcionario', 'vigente.unidad', 'vigente.evidencia',
            'correccionPendiente.propuesta.funcionario', 'correccionPendiente.propuesta.evidencia']);

        return view('respaldos.show', ['respaldo' => $respaldo]);
    }

    public function history(Tramite $tramite): View
    {
        $respaldo = $this->respaldo($tramite);
        Gate::authorize('history', $respaldo);

        return view('respaldos.history', ['respaldo' => $respaldo->load('tramite'),
            'versiones' => $respaldo->versiones()->with('evidencia')->orderBy('numero')->get(),
            'historial' => $tramite->historial()->with('usuario')->get()]);
    }

    public function decide(Tramite $tramite, Request $request, AdministrarRespaldo $administrar): RedirectResponse
    {
        $respaldo = $this->respaldo($tramite);
        Gate::authorize('decide', $respaldo);
        $datos = $request->validate(['decision' => ['required', 'in:AUTORIZAR,RECHAZAR'], 'motivo' => ['nullable', 'string', 'max:5000']]);
        if ($datos['decision'] === 'RECHAZAR' && blank($datos['motivo'] ?? null)) {
            throw ValidationException::withMessages(['motivo' => 'El rechazo requiere motivo.']);
        }
        $administrar->decidirExterno($respaldo, $request->user(), $datos['decision'] === 'AUTORIZAR', $datos['motivo'] ?? null);

        return back()->with('status', 'Decisión registrada.');
    }

    public function correctInternal(Tramite $tramite, Request $request, AdministrarRespaldo $administrar): RedirectResponse
    {
        $respaldo = $this->respaldo($tramite);
        Gate::authorize('correct', $respaldo);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:5000']]);
        $administrar->corregirInterno($respaldo, $request->user(), $datos['motivo']);

        return back()->with('status', 'Corrección registrada.');
    }

    public function correctExternalForm(Tramite $tramite): View
    {
        $respaldo = $this->respaldo($tramite);
        Gate::authorize('correct', $respaldo);
        abort_unless($respaldo->origen === 'EXTERNO', 404);

        return view('respaldos.external', ['respaldo' => $respaldo->load('vigente'),
            'personas' => Persona::query()->where('active', true)->orderBy('apellido_paterno')->get(),
            'unidades' => UnidadOrganizacional::query()->where('activo', true)->orderBy('nombre')->get()]);
    }

    public function correctExternal(Tramite $tramite, GuardarRespaldoExternoRequest $request, AdministrarRespaldo $administrar): RedirectResponse
    {
        $respaldo = $this->respaldo($tramite);
        Gate::authorize('correct', $respaldo);
        $administrar->proponerCorreccion($respaldo, $request->user(), $request->safe()->except('archivo'), $request->file('archivo'));

        return redirect()->route('respaldos.show', $tramite)->with('status', 'Corrección propuesta.');
    }

    public function decideCorrection(Tramite $tramite, Request $request, AdministrarRespaldo $administrar): RedirectResponse
    {
        $respaldo = $this->respaldo($tramite);
        Gate::authorize('decide', $respaldo);
        $datos = $request->validate(['decision' => ['required', 'in:AUTORIZAR,RECHAZAR'], 'motivo' => ['nullable', 'string', 'max:5000']]);
        $administrar->decidirCorreccion($respaldo, $request->user(), $datos['decision'] === 'AUTORIZAR', $datos['motivo'] ?? null);

        return back()->with('status', 'Corrección resuelta.');
    }

    public function download(Tramite $tramite, TramiteAdjunto $adjunto): StreamedResponse
    {
        $respaldo = $this->respaldo($tramite);
        Gate::authorize('documents', $respaldo);
        abort_unless($adjunto->tramite_id === $tramite->id && $respaldo->versiones()->where('evidencia_adjunto_id', $adjunto->id)->exists(), 404);
        abort_unless(Storage::disk('private')->exists($adjunto->storage_path), 404);

        return Storage::disk('private')->download($adjunto->storage_path, $adjunto->original_name, ['Content-Type' => $adjunto->mime_type]);
    }

    private function respaldo(Tramite $tramite): RespaldoAdministrativo
    {
        abort_unless($tramite->tipoTramite?->codigo === 'RESPALDO_ADMINISTRATIVO', 404);

        return $tramite->respaldoAdministrativo()->firstOrFail();
    }
}
