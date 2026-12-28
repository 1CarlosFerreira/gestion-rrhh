<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContratoRespaldo;
use App\Models\Persona;
use App\Models\PersonaUnidadVinculo;
use App\Models\TramiteAusencia;
use App\Models\TramiteHistorial;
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
        $vinculos = PersonaUnidadVinculo::query()->with(['unidad', 'estamento', 'profesion', 'calidadContractual', 'tramiteOrigen.contratoRespaldo.unidadReceptora', 'tramiteOrigen.contratoRespaldo.tramite.estadoTramite'])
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
        $contratosPagina = ContratoRespaldo::query()->with(['tramite.estadoTramite', 'unidadReceptora', 'formalizacion.incorporacion.registradoPor',
            'tramite.historial' => fn ($query) => $query->where('action_code', 'INFORMAR_RETRASO')->reorder('occurred_at')->orderBy('id'),
            'ultimoRetraso', 'firmaRegistrada'])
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
            ->whereIn('c.id', $contratoIds)->selectRaw("c.id, COALESCE(c.fecha_desde, c.created_at) as fecha, 'Inicio contractual previsto' as tipo, t.codigo as referencia");
        $formalizaciones = DB::table('contratos_respaldo as c')->join('tramites as t', 't.id', '=', 'c.tramite_id')
            ->join('contrato_formalizaciones as f', 'f.contrato_id', '=', 'c.id')->whereIn('c.id', $contratoIds);
        $formalizacion = (clone $formalizaciones)->selectRaw("f.id, f.formalizado_at as fecha, 'Contratación formalizada' as tipo, t.codigo as referencia");
        $retrasos = (clone $formalizaciones)->join('tramite_historial as h', 'h.tramite_id', '=', 't.id')
            ->where('h.action_code', 'INFORMAR_RETRASO')->selectRaw("h.id, h.occurred_at as fecha, 'Retraso informado' as tipo, t.codigo as referencia");
        $ingresos = $formalizaciones->join('contrato_incorporaciones as i', 'i.formalizacion_id', '=', 'f.id')->whereNotNull('i.fecha_efectiva');
        $efectiva = (clone $ingresos)->selectRaw("i.id, i.fecha_efectiva as fecha, 'Incorporación efectiva' as tipo, t.codigo as referencia");
        $confirmacion = $ingresos->selectRaw("i.id, i.registrado_at as fecha, 'Incorporación confirmada' as tipo, t.codigo as referencia");
        $inicioReemplazo = DB::table('tramite_reemplazos as r')->join('tramites as t', 't.id', '=', 'r.tramite_id')
            ->whereIn('r.id', $reemplazoIds)->selectRaw("r.id, COALESCE(r.fecha_reemplazante_desde, r.created_at) as fecha, 'Reemplazo' as tipo, t.codigo as referencia");
        $eventos = DB::query()->fromSub($inicioVinculo->unionAll($inicioAusencia)->unionAll($inicioContrato)->unionAll($inicioReemplazo)
            ->unionAll($formalizacion)->unionAll($retrasos)->unionAll($efectiva)->unionAll($confirmacion), 'eventos')
            ->whereNotNull('fecha')->orderByDesc('fecha')
            ->orderByRaw("CASE tipo WHEN 'Incorporación confirmada' THEN 1 WHEN 'Retraso informado' THEN 2 WHEN 'Contratación formalizada' THEN 3 ELSE 4 END")
            ->orderBy('tipo')->orderByDesc('id')->paginate(20, ['*'], 'eventos');

        $avisosPorId = TramiteHistorial::query()
            ->whereIn('id', $eventos->getCollection()->where('tipo', 'Retraso informado')->pluck('id'))
            ->where('action_code', 'INFORMAR_RETRASO')
            ->get(['id', 'metadata', 'observation'])->keyBy('id');

        $documentos = app(ConsultarDocumentosPersona::class)->consultar($persona, $ausenciaIds, $reemplazoIds);

        return view('admin.personas.trayectoria', compact('avisosPorId', 'documentos', 'persona', 'vinculos', 'ausenciasPagina', 'contratosPagina', 'reemplazosPagina', 'eventos'));
    }
}
