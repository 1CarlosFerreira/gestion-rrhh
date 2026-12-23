<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContratoRespaldo;
use App\Models\Persona;
use App\Models\PersonaUnidadVinculo;
use App\Models\TramiteAusencia;
use App\Models\TramiteReemplazo;
use App\Policies\TramiteAusenciaPolicy;
use App\Policies\TramiteReemplazoPolicy;
use App\Services\Alcances\AlcanceFuncionalUnidadResolver;
use App\Services\Trayectoria\ConsultarDocumentosPersona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TrayectoriaPersonaController extends Controller
{
    public function __invoke(Request $request, Persona $persona, AlcanceFuncionalUnidadResolver $alcance,
        TramiteAusenciaPolicy $ausenciaPolicy, TramiteReemplazoPolicy $reemplazoPolicy): View
    {
        $actor = $request->user();
        abort_unless($actor->active && $actor->can('personas.ver') && $actor->can('dotacion.ver'), 403);

        $unidadIds = $actor->can('dotacion.ver_todas') ? null : $alcance->unidadesAutorizadas($actor, today())->pluck('id');
        $vinculos = PersonaUnidadVinculo::query()->with(['unidad', 'estamento', 'profesion', 'calidadContractual', 'tramiteOrigen'])
            ->where('persona_id', $persona->id)
            ->when($unidadIds !== null, fn ($q) => $q->whereIn('unidad_organizacional_id', $unidadIds))
            ->orderByDesc('vigente_desde')->orderByDesc('id')->paginate(10, ['*'], 'vinculos');

        $ausenciaIds = [];
        TramiteAusencia::query()->with(['tramite.tipoTramite', 'tramite.estadoTramite', 'tramite.unidadOrganizacional', 'unidadDotacion'])
            ->where('funcionario_id', $persona->id)->chunkById(100, function ($items) use ($actor, $ausenciaPolicy, &$ausenciaIds): void {
                foreach ($items as $item) {
                    if (($actor->can('ausencias.ver') && $ausenciaPolicy->view($actor, $item->tramite))
                        || $ausenciaPolicy->viewHistory($actor, $item->tramite)) {
                        $ausenciaIds[] = $item->id;
                    }
                }
            });
        $ausenciasPagina = TramiteAusencia::query()->with(['tramite.estadoTramite', 'unidadDotacion'])
            ->whereIn('id', $ausenciaIds)->orderByDesc('id')->paginate(10, ['*'], 'ausencias');

        $contratoIds = [];
        ContratoRespaldo::query()->with(['tramite.estadoTramite', 'unidadReceptora'])
            ->where('candidato_persona_id', $persona->id)->chunkById(100, function ($items) use ($actor, &$contratoIds): void {
                foreach ($items as $item) {
                    if (Gate::forUser($actor)->allows('view', $item)) {
                        $contratoIds[] = $item->id;
                    }
                }
            });
        $contratosPagina = ContratoRespaldo::query()->with(['tramite.estadoTramite', 'unidadReceptora'])
            ->whereIn('id', $contratoIds)->orderByDesc('id')->paginate(10, ['*'], 'contratos');

        $reemplazoIds = [];
        TramiteReemplazo::query()->with(['tramite.tipoTramite', 'tramite.estadoTramite', 'tramite.unidadOrganizacional'])
            ->where('reemplazante_id', $persona->id)->chunkById(100, function ($items) use ($actor, $reemplazoPolicy, &$reemplazoIds): void {
                foreach ($items as $item) {
                    if ($reemplazoPolicy->view($actor, $item->tramite)) {
                        $reemplazoIds[] = $item->id;
                    }
                }
            });
        $reemplazosPagina = TramiteReemplazo::query()->with(['tramite.estadoTramite'])
            ->whereIn('id', $reemplazoIds)->orderByDesc('id')->paginate(10, ['*'], 'reemplazos');

        abort_if(! $actor->can('dotacion.ver_todas') && $vinculos->total() === 0
            && $ausenciasPagina->total() === 0 && $contratosPagina->total() === 0 && $reemplazosPagina->total() === 0, 403);

        $inicioVinculo = DB::table('persona_unidad_vinculos as v')->join('unidades_organizacionales as u', 'u.id', '=', 'v.unidad_organizacional_id')
            ->where('v.persona_id', $persona->id)->when($unidadIds !== null, fn ($q) => $q->whereIn('v.unidad_organizacional_id', $unidadIds))
            ->selectRaw("v.id, v.vigente_desde as fecha, 'Inicio de vínculo' as tipo, u.nombre as referencia");
        $inicioAusencia = DB::table('tramite_ausencias as a')->join('tramites as t', 't.id', '=', 'a.tramite_id')
            ->whereIn('a.id', $ausenciaIds)->selectRaw("a.id, a.fecha_desde as fecha, 'Ausencia' as tipo, t.codigo as referencia");
        $inicioContrato = DB::table('contratos_respaldo as c')->join('tramites as t', 't.id', '=', 'c.tramite_id')
            ->whereIn('c.id', $contratoIds)->selectRaw("c.id, COALESCE(c.fecha_desde, c.created_at) as fecha, 'Contratación pendiente de incorporación' as tipo, t.codigo as referencia");
        $inicioReemplazo = DB::table('tramite_reemplazos as r')->join('tramites as t', 't.id', '=', 'r.tramite_id')
            ->whereIn('r.id', $reemplazoIds)->selectRaw("r.id, COALESCE(r.fecha_reemplazante_desde, r.created_at) as fecha, 'Reemplazo' as tipo, t.codigo as referencia");
        $eventos = DB::query()->fromSub($inicioVinculo->unionAll($inicioAusencia)->unionAll($inicioContrato)->unionAll($inicioReemplazo), 'eventos')
            ->whereNotNull('fecha')->orderByDesc('fecha')->orderBy('tipo')->orderByDesc('id')->paginate(20, ['*'], 'eventos');

        $documentos = app(ConsultarDocumentosPersona::class)->consultar($persona, $ausenciaIds, $reemplazoIds);

        return view('admin.personas.trayectoria', compact('documentos', 'persona', 'vinculos', 'ausenciasPagina', 'contratosPagina', 'reemplazosPagina', 'eventos'));
    }
}
