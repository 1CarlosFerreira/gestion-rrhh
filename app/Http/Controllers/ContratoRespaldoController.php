<?php

namespace App\Http\Controllers;

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Http\Requests\Respaldos\GuardarContratoRespaldoRequest;
use App\Models\CalidadContractual;
use App\Models\ContratoRespaldo;
use App\Models\Estamento;
use App\Models\Persona;
use App\Models\Profesion;
use App\Models\RespaldoAsignacion;
use App\Services\Accesos\AccesoOperativoService;
use App\Services\Respaldos\AlcanceContratacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ContratoRespaldoController extends Controller
{
    public function index(Request $request, AccesoOperativoService $accesos, AlcanceContratacion $alcance): View
    {
        Gate::authorize('viewAny', ContratoRespaldo::class);
        $gp = Gate::allows('reviewAny', ContratoRespaldo::class);
        $ids = $accesos->unidadesAccesibles($request->user(), now())->pluck('id');
        $filtros = $request->validate(['asignacion' => ['nullable', 'integer', 'min:1']]);
        $actor = $request->user();
        $jefaturas = $alcance->unidadesJefatura($actor);
        $contratos = ContratoRespaldo::query()->with(['tramite.estadoTramite', 'unidadReceptora', 'formalizacion.incorporacion', 'ultimoRetraso', 'firmaRegistrada'])
            ->when(! $gp, fn ($q) => $q->where(fn ($c) => $c
                ->whereIn('unidad_receptora_id', $actor->can('contratos_respaldo.ver') ? $ids : [])
                ->orWhere(fn ($j) => $alcance->deJefatura($j, $actor, $jefaturas, false))))
            ->when($filtros['asignacion'] ?? null, fn ($q, $id) => $q->where('asignacion_id', $id))
            ->orderByDesc('id')->paginate(20)->withQueryString();
        $asignaciones = $request->user()->can('contratos_respaldo.crear')
            ? RespaldoAsignacion::query()->with(['respaldo.tramite', 'unidadReceptora'])
                ->elegiblesParaContratacion()->whereIn('unidad_receptora_id', $ids)
                ->when($filtros['asignacion'] ?? null, fn ($q, $id) => $q->whereKey($id))
                ->orderByDesc('id')->limit(50)->get() : collect();

        return view('contratos-respaldo.index', compact('contratos', 'asignaciones', 'gp'));
    }

    public function store(Request $request, GestionarContratosRespaldo $accion): RedirectResponse
    {
        $datos = $request->validate(['asignacion_id' => ['required', 'integer', 'exists:respaldo_asignaciones,id']]);
        $contrato = $accion->crear($request->user(), RespaldoAsignacion::findOrFail($datos['asignacion_id']));

        return redirect()->route('contratos-respaldo.show', $contrato);
    }

    public function show(Request $request, ContratoRespaldo $contrato): View
    {
        Gate::authorize('view', $contrato);
        $contrato->load([
            'tramite.estadoTramite', 'tramite.creador', 'tramite.historial.usuario', 'tramite.historial.estadoDestino',
            'unidadReceptora', 'asignacion.solicitud.tramite.creador', 'asignacion.version',
            'respaldo.tramite', 'candidato', 'estamento', 'profesion', 'calidadContractual',
            'reservasRespaldo', 'reservasPersona', 'tramite.documentosGenerados.plantilla', 'tramite.documentosGenerados.adjunto',
            'formalizacion.incorporacion', 'ultimoRetraso', 'firmaRegistrada.adjunto', 'firmaRegistrada.documento.adjunto',
        ]);
        $estamentos = Estamento::query()->where('activo', true)->orderBy('nombre')->get();
        $profesiones = Profesion::query()->where('activo', true)->orderBy('nombre')->get();
        $calidades = CalidadContractual::query()->where('activo', true)->orderBy('nombre')->get();
        $termino = $request->user()->can('update', $contrato) ? trim((string) $request->query('buscar_candidato', '')) : '';
        $candidatos = $termino === '' ? collect() : Persona::query()->where('active', true)
            ->buscar($termino)->orderBy('apellido_paterno')->limit(50)->get();
        if ($contrato->candidato !== null && ! $candidatos->contains('id', $contrato->candidato->id)) {
            $candidatos->prepend($contrato->candidato);
        }

        return view('contratos-respaldo.show', compact('contrato', 'estamentos', 'profesiones', 'calidades', 'candidatos', 'termino'));
    }

    public function update(GuardarContratoRespaldoRequest $request, ContratoRespaldo $contrato, GestionarContratosRespaldo $accion): RedirectResponse
    {
        $accion->guardar($contrato, $request->user(), $request->validated());

        return back()->with('status', 'Condiciones contractuales actualizadas.');
    }

    public function send(Request $request, ContratoRespaldo $contrato, GestionarContratosRespaldo $accion): RedirectResponse
    {
        $codigo = $contrato->tramite->estadoTramite?->codigo === 'DEVUELTA_PARA_CORRECCION' ? 'REENVIAR' : 'ENVIAR';
        $accion->transitar($contrato, $request->user(), $codigo);

        return back()->with('status', 'Contrato enviado a Gestión de Personas.');
    }

    public function decide(Request $request, ContratoRespaldo $contrato, GestionarContratosRespaldo $accion): RedirectResponse
    {
        $datos = $request->validate([
            'decision' => ['required', 'in:DEVOLVER,APROBAR'],
            'motivo' => ['required_if:decision,DEVOLVER', 'nullable', 'string', 'max:2000'],
            'grado_eus' => ['nullable', 'integer', 'between:1,65535'],
        ]);
        $accion->transitar($contrato, $request->user(), $datos['decision'], $datos['motivo'] ?? null, $datos['grado_eus'] ?? null);

        return back()->with('status', 'Decisión registrada.');
    }

    public function cancel(Request $request, ContratoRespaldo $contrato, GestionarContratosRespaldo $accion): RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:2000'], 'liberar_asignacion' => ['required', 'boolean']]);
        $accion->cancelar($contrato, $request->user(), $datos['motivo'], (bool) $datos['liberar_asignacion']);

        return back()->with('status', 'Contrato cancelado y reservas liberadas.');
    }
}
