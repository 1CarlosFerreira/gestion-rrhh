<?php

namespace App\Http\Controllers;

use App\Actions\Ausencias\ActualizarBorradorAusencia;
use App\Actions\Ausencias\CrearBorradorAusencia;
use App\Actions\Ausencias\TransicionarAusencia;
use App\Http\Requests\Ausencias\BuscarCandidatosAusenciaRequest;
use App\Http\Requests\Ausencias\BuscarFuncionariosAusenciaRequest;
use App\Http\Requests\Ausencias\DecidirAusenciaRequest;
use App\Http\Requests\Ausencias\GuardarBorradorAusenciaRequest;
use App\Models\MotivoAusencia;
use App\Models\Persona;
use App\Models\PersonaUnidadVinculo;
use App\Models\Tramite;
use App\Policies\TramiteAusenciaPolicy;
use App\Services\Ausencias\AutoridadAusenciaService;
use App\Services\Ausencias\ContextoAusenciaService;
use App\Support\Rut\Rut;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class AusenciaController extends Controller
{
    public function index(Request $request, ContextoAusenciaService $contexto): View
    {
        $user = $request->user();
        abort_unless($user->active && ($user->can('ausencias.ver') || $user->can('ausencias.autorizar_jefatura') || ($user->hasRole('Gestión de Personas') && $user->can('ausencias.validar_gp'))), 403);
        $solicitantes = $contexto->contextosSolicitantes($user)->pluck('id');
        $dotaciones = $contexto->unidadesConResumen($user)->pluck('id');
        $candidatos = Tramite::query()
            ->whereHas('tipoTramite', fn ($query) => $query->where('codigo', 'AUSENCIA'))
            ->whereHas('ausencia')
            ->where(fn ($query) => $query->whereIn('unidad_organizacional_id', $solicitantes)
                ->orWhereHas('ausencia', fn ($detalle) => $detalle->whereIn('unidad_dotacion_id', $dotaciones))
                ->orWhereHas('estadoTramite', fn ($estado) => $estado->whereIn('codigo', ['ENVIADA_JEFATURA', 'ENVIADA_GESTION_PERSONAS'])))
            ->with(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'ausencia.funcionario', 'ausencia.unidadDotacion'])
            ->get();
        $ids = $candidatos->filter(fn ($tramite) => $contexto->puedeVerResumen($user, $tramite->unidadOrganizacional, $tramite->ausencia->unidadDotacion)
            || Gate::forUser($user)->allows('autorizar-jefatura-ausencia', $tramite)
            || Gate::forUser($user)->allows('validar-gp-ausencia', $tramite))->pluck('id');
        abort_if($ids->isEmpty() && $solicitantes->isEmpty() && $dotaciones->isEmpty() && ! $user->can('ausencias.autorizar_jefatura') && ! $user->can('ausencias.validar_gp'), 403);
        $tramites = Tramite::query()->whereIn('id', $ids)
            ->with(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'ausencia.funcionario', 'ausencia.unidadDotacion'])
            ->latest('updated_at')->paginate(15);
        $perfilListado = $user->can('ausencias.ver') ? 'general'
            : ($user->can('ausencias.autorizar_jefatura') && $user->hasRole('Gestión de Personas') && $user->can('ausencias.validar_gp') ? 'ambas'
                : ($user->hasRole('Gestión de Personas') && $user->can('ausencias.validar_gp') ? 'gp' : 'jefatura'));

        return view('ausencias.index', compact('tramites', 'perfilListado'));
    }

    public function resumen(Request $request, Tramite $tramite, TramiteAusenciaPolicy $policy): View
    {
        $tramite->load(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'ausencia.funcionario', 'ausencia.unidadDotacion']);
        abort_unless($policy->viewSummary($request->user(), $tramite), 403);

        return view('ausencias.resumen', compact('tramite'));
    }

    public function create(Request $request, ContextoAusenciaService $contexto): View
    {
        Gate::authorize('crear-ausencia');

        return $this->form($request, $contexto);
    }

    public function store(GuardarBorradorAusenciaRequest $request, CrearBorradorAusencia $crear): RedirectResponse
    {
        $tramite = $crear->execute($request->validated(), $request->user());

        return redirect()->route('ausencias.edit', $tramite)->with('status', "Trámite {$tramite->codigo}: borrador guardado. Etapa siguiente: completar antecedentes y enviar.")->with('status_user_id', $request->user()->id);
    }

    public function edit(Request $request, Tramite $tramite, ContextoAusenciaService $contexto): View
    {
        Gate::authorize('editar-ausencia', $tramite);

        return $this->form($request, $contexto, $tramite->load(['ausencia.funcionario', 'ausencia.candidatoRegistrado', 'ausencia.unidadDotacion', 'unidadOrganizacional']));
    }

    public function update(GuardarBorradorAusenciaRequest $request, Tramite $tramite, ActualizarBorradorAusencia $actualizar, TransicionarAusencia $transicionar): RedirectResponse
    {
        $datos = $request->validated();
        $reenviar = ($datos['intencion'] ?? null) === 'reenviar';
        unset($datos['intencion']);
        if ($reenviar) {
            $resultado = $transicionar->guardarYEnviar($tramite, $datos, $request->user(), $actualizar);

            return redirect()->route('ausencias.index')->with('status', "Trámite {$tramite->codigo}: antecedentes guardados y ausencia reenviada. Etapa siguiente: {$this->etapaEnvio($resultado)}.")->with('status_user_id', $request->user()->id);
        }

        $actualizar->execute($tramite, $datos, $request->user());

        $mensaje = $tramite->estadoTramite?->codigo === 'DEVUELTA_PARA_CORRECCION'
            ? "Trámite {$tramite->codigo}: correcciones guardadas. Etapa siguiente: reenviar la ausencia."
            : "Trámite {$tramite->codigo}: borrador guardado. Etapa siguiente: enviar la ausencia.";

        return redirect()->route('ausencias.edit', $tramite)->with('status', $mensaje)->with('status_user_id', $request->user()->id);
    }

    public function enviar(Request $request, Tramite $tramite, TransicionarAusencia $accion): RedirectResponse
    {
        $resultado = $accion->enviar($tramite, $request->user());

        return redirect()->route('ausencias.index')->with('status', "Trámite {$tramite->codigo}: ausencia enviada. Etapa siguiente: {$this->etapaEnvio($resultado)}.")->with('status_user_id', $request->user()->id);
    }

    public function decision(Request $request, Tramite $tramite, AutoridadAusenciaService $autoridades): View
    {
        $tramite->load(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'creador.persona', 'ausencia.funcionario', 'ausencia.unidadDotacion', 'ausencia.motivo', 'ausencia.candidatoRegistrado']);
        abort_unless(Gate::forUser($request->user())->allows('autorizar-jefatura-ausencia', $tramite)
            || Gate::forUser($request->user())->allows('validar-gp-ausencia', $tramite), 403);

        $tramite->load(['historial.usuario.persona', 'historial.estadoDestino']);
        $vinculo = PersonaUnidadVinculo::query()->with(['estamento', 'calidadContractual'])
            ->where('persona_id', $tramite->ausencia->funcionario_id)
            ->where('unidad_organizacional_id', $tramite->ausencia->unidad_dotacion_id)
            ->vigentesEn($tramite->ausencia->fecha_desde)->orderByDesc('vigente_desde')->first();
        $puedeVerAdjuntos = $request->user()->can('tramites.adjuntos.descargar') && Gate::forUser($request->user())->allows('view', $tramite);
        $adjuntos = $puedeVerAdjuntos ? $tramite->adjuntos()->with('tipoDocumento')->get() : collect();
        $autoridad = $tramite->estadoTramite?->codigo === 'ENVIADA_JEFATURA'
            ? $autoridades->resolver($tramite->ausencia) : null;
        $calidadAutoridad = $autoridad?->persona?->user?->is($request->user())
            ? ($autoridad->unidad_organizacional_id === $tramite->ausencia->unidad_dotacion_id ? $autoridad->tipo->value : 'SUPERIOR_COMPETENTE') : null;

        return view('ausencias.decision', compact('tramite', 'vinculo', 'adjuntos', 'calidadAutoridad'));
    }

    public function decidir(DecidirAusenciaRequest $request, Tramite $tramite, TransicionarAusencia $accion): RedirectResponse
    {
        $datos = $request->validated();
        $accion->decidir($tramite, $request->user(), $datos['accion'], $datos['observacion'] ?? null, (bool) ($datos['antecedente_validado'] ?? false));

        $mensaje = match ($datos['accion']) {
            'AUTORIZAR_JEFATURA' => "Trámite {$tramite->codigo}: ausencia autorizada por jefatura. Etapa siguiente: validación de Gestión de Personas.",
            'VALIDAR_GP' => "Trámite {$tramite->codigo}: ausencia validada por Gestión de Personas. Etapa siguiente: ninguna decisión pendiente en este flujo; estado Aprobada.",
            default => "Trámite {$tramite->codigo}: ausencia devuelta con observación. Etapa siguiente: corrección por el solicitante.",
        };

        return redirect()->route('ausencias.index')->with('status', $mensaje)->with('status_user_id', $request->user()->id);
    }

    public function funcionarios(BuscarFuncionariosAusenciaRequest $request, ContextoAusenciaService $contexto): JsonResponse
    {
        $datos = $request->validated();
        $unidad = $contexto->unidadesDotacion($request->user(), (int) $datos['unidad_solicitante_id'])
            ->firstWhere('id', (int) $datos['unidad_dotacion_id']);
        abort_if($unidad === null, 403);

        $consulta = Persona::query()
            ->with(['vinculosDotacion' => fn ($query) => $query->where('unidad_organizacional_id', $unidad->id)->vigentesEn($datos['fecha_desde'])->with(['estamento', 'calidadContractual'])->orderByDesc('vigente_desde')])
            ->where('active', true)
            ->whereHas('vinculosDotacion', fn ($query) => $query->where('unidad_organizacional_id', $unidad->id)->vigentesEn($datos['fecha_desde']));

        if (isset($datos['funcionario_id'])) {
            $consulta->whereKey($datos['funcionario_id']);
        } elseif (($buscar = trim($datos['buscar'] ?? '')) !== '') {
            $terminos = preg_split('/\s+/u', $buscar);
            if (count($terminos) > 1) {
                if (count($terminos) > 4) {
                    return response()->json(['data' => [], 'pagina' => 1, 'ultima_pagina' => 1]);
                }
                foreach ($terminos as $termino) {
                    $consulta->where(fn ($query) => $query->where('nombres', 'like', '%'.$termino.'%')
                        ->orWhere('apellido_paterno', 'like', '%'.$termino.'%')
                        ->orWhere('apellido_materno', 'like', '%'.$termino.'%'));
                }
            } else {
                $rut = mb_strtoupper(preg_replace('/[.\s-]+/u', '', $buscar));
                $consulta->where(fn ($query) => $query->where('nombres', 'like', '%'.$buscar.'%')
                    ->orWhere('apellido_paterno', 'like', '%'.$buscar.'%')
                    ->orWhere('apellido_materno', 'like', '%'.$buscar.'%')
                    ->orWhereRaw("REPLACE(rut, '-', '') LIKE ?", [$rut.'%']));
            }
        }

        $consulta->orderBy('apellido_paterno')->orderBy('apellido_materno')->orderBy('nombres')->orderBy('id');
        $pagina = isset($datos['funcionario_id']) ? null : $consulta->paginate(20, ['id', 'rut', 'nombres', 'apellido_paterno', 'apellido_materno'], 'pagina', (int) ($datos['pagina'] ?? 1));
        $personas = ($pagina ? $pagina->getCollection() : $consulta->limit(1)->get(['id', 'rut', 'nombres', 'apellido_paterno', 'apellido_materno']))
            ->map(fn (Persona $persona) => [
                'id' => $persona->id,
                'nombre' => $persona->nombre_completo,
                'rut' => $this->rutProtegido($persona->rut),
                'antecedente' => $this->antecedente($persona->vinculosDotacion->first(), $unidad->nombre),
            ]);

        return response()->json($pagina ? ['data' => $personas, 'pagina' => $pagina->currentPage(), 'ultima_pagina' => $pagina->lastPage()] : $personas);
    }

    public function candidatos(BuscarCandidatosAusenciaRequest $request): JsonResponse
    {
        $rut = $request->validated('rut');
        if (! Rut::validate($rut)) {
            return response()->json([]);
        }
        $persona = Persona::query()->where('active', true)->where('rut', Rut::normalize($rut))->first(['id', 'rut', 'nombres', 'apellido_paterno', 'apellido_materno']);

        return response()->json($persona === null ? [] : [['id' => $persona->id, 'nombre' => $persona->nombre_completo, 'rut' => $this->rutProtegido($persona->rut)]]);
    }

    private function form(Request $request, ContextoAusenciaService $contexto, ?Tramite $tramite = null): View
    {
        $contextos = $contexto->contextosSolicitantes($request->user());
        $detalle = $tramite?->ausencia;
        $solicitanteValor = old('unidad_solicitante_id', $tramite?->unidad_organizacional_id ?? '');
        $dotacionValor = old('unidad_dotacion_id', $detalle?->unidad_dotacion_id ?? '');
        $funcionarioValor = old('funcionario_id', $detalle?->funcionario_id ?? '');
        $solicitanteInicial = $contextos->count() === 1
            ? (string) $contextos->first()->id
            : (is_scalar($solicitanteValor) ? (string) $solicitanteValor : '');
        $dotacionInicial = is_scalar($dotacionValor) ? (string) $dotacionValor : '';
        $funcionarioInicial = is_scalar($funcionarioValor) ? (string) $funcionarioValor : '';
        $fechaInicial = old('fecha_desde', $detalle?->fecha_desde?->toDateString() ?? '');
        $solicitanteId = (int) $solicitanteInicial;
        $unidades = $solicitanteId && $contextos->contains('id', $solicitanteId)
            ? $contexto->unidadesDotacion($request->user(), $solicitanteId)
            : collect();
        if ($unidades->count() === 1
            && ! array_key_exists('unidad_dotacion_id', $request->session()->getOldInput())
            && $detalle?->unidad_dotacion_id === null) {
            $dotacionInicial = (string) $unidades->first()->id;
        }
        $unidadesPorContexto = $contextos->mapWithKeys(fn ($unidad) => [
            $unidad->id => $contexto->unidadesDotacion($request->user(), $unidad->id)
                ->map(fn ($dotacion) => ['id' => $dotacion->id, 'nombre' => $dotacion->nombre])->values()->all(),
        ]);
        $unidadEfectiva = $unidades->firstWhere('id', (int) $dotacionInicial);
        $fechaValida = is_string($fechaInicial) && Validator::make(
            ['fecha_desde' => $fechaInicial], ['fecha_desde' => ['required', 'date_format:Y-m-d']],
        )->passes();
        $funcionario = $unidadEfectiva !== null && $fechaValida && ctype_digit($funcionarioInicial)
            ? Persona::query()->whereKey((int) $funcionarioInicial)->where('active', true)
                ->whereHas('vinculosDotacion', fn ($query) => $query
                    ->where('unidad_organizacional_id', $unidadEfectiva->id)->vigentesEn($fechaInicial))
                ->first(['id', 'nombres', 'apellido_paterno', 'apellido_materno'])
            : null;
        $vinculo = $funcionario === null ? null : PersonaUnidadVinculo::query()
            ->with(['estamento', 'calidadContractual'])
            ->where('persona_id', $funcionario->id)
            ->where('unidad_organizacional_id', $unidadEfectiva->id)
            ->vigentesEn($fechaInicial)
            ->orderByDesc('vigente_desde')->first();
        $antecedenteInicial = $vinculo ? $this->antecedente($vinculo, $unidadEfectiva->nombre) : null;
        $funcionarioNombre = $vinculo ? $funcionario->nombre_completo : null;
        $funcionarioValidoInicial = $vinculo !== null;
        $funcionarioAdvertenciaInicial = $funcionarioInicial !== '' && ! $funcionarioValidoInicial
            ? 'El funcionario seleccionado no tiene vínculo vigente en el contexto, unidad y fecha indicados. Ajuste los datos o seleccione otro explícitamente.'
            : '';
        $motivos = MotivoAusencia::query()->where('activo', true)->orderBy('orden')->orderBy('nombre')->get();

        return view('ausencias.form', compact('tramite', 'detalle', 'contextos', 'unidades', 'unidadesPorContexto', 'motivos', 'solicitanteInicial', 'dotacionInicial', 'funcionarioInicial', 'fechaInicial', 'funcionarioNombre', 'funcionarioValidoInicial', 'funcionarioAdvertenciaInicial', 'antecedenteInicial'));
    }

    private function antecedente(?PersonaUnidadVinculo $vinculo, ?string $unidad): array
    {
        return [
            'unidad' => $unidad,
            'estamento' => $vinculo?->estamento?->nombre,
            'calidad' => $vinculo?->calidadContractual?->nombre,
            'cargo' => $vinculo?->cargo_funcion,
        ];
    }

    private function rutProtegido(string $rut): string
    {
        return '***'.mb_substr($rut, -4);
    }

    private function etapaEnvio(Tramite $tramite): string
    {
        return $tramite->estadoTramite?->codigo === 'ENVIADA_GESTION_PERSONAS'
            ? 'validación de Gestión de Personas' : 'decisión de jefatura';
    }
}
