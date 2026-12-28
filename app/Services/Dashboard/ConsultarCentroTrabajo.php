<?php

namespace App\Services\Dashboard;

use App\Models\ContratoRespaldo;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAsignacion;
use App\Models\SolicitudRespaldo;
use App\Models\Tramite;
use App\Models\User;
use App\Services\Accesos\AccesoOperativoService;
use App\Services\Ausencias\ConsultarBandejasAusencia;
use App\Services\Reemplazos\AlcanceSolicitudReemplazoService;
use App\Services\Respaldos\AlcanceContratacion;
use App\Services\Respaldos\AutoridadRespaldoService;
use App\Services\SolicitudesContrato\ContextoSolicitudContratoService;
use Illuminate\Database\Eloquent\Builder;

class ConsultarCentroTrabajo
{
    public const PROCESOS = ['AUSENCIA' => 'Ausencias', 'RESPALDO_ADMINISTRATIVO' => 'Banco de respaldos', 'SOLICITUD_RESPALDO' => 'Solicitudes de respaldo', 'CONTRATO_RESPALDO' => 'Contrataciones', 'REEMPLAZO' => 'Reemplazos V2/V3'];

    public function __construct(private readonly ConsultarBandejasAusencia $ausencias, private readonly AccesoOperativoService $accesos, private readonly AlcanceSolicitudReemplazoService $alcanceReemplazos, private readonly ContextoSolicitudContratoService $contextoReemplazos, private readonly AutoridadRespaldoService $autoridadRespaldo, private readonly AlcanceContratacion $alcanceContratacion) {}

    public function tareas(User $actor, array $filtros = []): Builder
    {
        return $this->consulta($actor, true, $filtros);
    }

    public function seguimiento(User $actor, array $filtros = []): Builder
    {
        return $this->consulta($actor, false, $filtros)
            ->whereNotIn('tramites.id', $this->consulta($actor, true, [])->reorder()->select('tramites.id'));
    }

    private function consulta(User $actor, bool $tareas, array $filtros): Builder
    {
        $query = Tramite::query()->with(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'ausencia', 'respaldoAdministrativo.formalizacion', 'solicitudRespaldo', 'contratoRespaldo.formalizacion.incorporacion', 'contratoRespaldo.firmaRegistrada', 'contratoRespaldo.ultimoRetraso']);
        $query->select('tramites.*')->selectRaw('tramites.unidad_organizacional_id as unidad_trabajo_id');
        if (! $actor->active) {
            return $query->whereRaw('1 = 0');
        }

        $unidades = $this->accesos->unidadesAccesibles($actor, now())->pluck('id');
        $unidadesReemplazos = $this->alcanceReemplazos->unidadesAutorizadas($actor, today())->pluck('id');
        $puedeIniciar = $tareas && $actor->can('solicitudes_respaldo.ver_recibidas') && $actor->can('viewAny', ContratoRespaldo::class) && $actor->can('contratos_respaldo.crear');
        $elegibles = fn ($q) => $q->elegiblesParaContratacion()->whereIn('respaldo_asignaciones.unidad_receptora_id', $unidades);
        $unidadSql = 'tramites.unidad_organizacional_id';
        $unidadBindings = [];
        if ($puedeIniciar) {
            $receptora = $elegibles(RespaldoAsignacion::query())->whereHas('respaldo', fn (Builder $q) => $q->whereColumn('respaldos_administrativos.tramite_id', 'tramites.id'))->select('respaldo_asignaciones.unidad_receptora_id')->limit(1);
            $unidadSql = 'COALESCE(('.$receptora->toSql().'), tramites.unidad_organizacional_id)';
            $unidadBindings = $receptora->getBindings();
            $query->select('tramites.*')->selectRaw($unidadSql.' as unidad_trabajo_id', $unidadBindings)
                ->with(['respaldoAdministrativo.asignaciones' => fn ($q) => $elegibles($q)->with('unidadReceptora')]);
        }
        $query->where(function (Builder $visible) use ($actor, $tareas, $unidades, $unidadesReemplazos, $puedeIniciar, $elegibles): void {
            $visible->whereRaw('1 = 0');
            if ($puedeIniciar) {
                $visible->orWhereHas('respaldoAdministrativo.asignaciones', $elegibles);
            }
            $bandejas = $tareas
                ? array_filter([
                    $actor->hasRole('Solicitante') && $actor->can('ausencias.editar') ? 'por_completar' : null,
                    $actor->can('ausencias.autorizar_jefatura') ? 'por_decidir' : null,
                    $actor->hasRole('Gestión de Personas') && $actor->can('ausencias.validar_gp') ? 'por_validar' : null,
                ])
                : array_filter([
                    $actor->can('ausencias.ver') ? 'resumen' : null,
                    $actor->can('ausencias.ver_historial') ? 'historial' : null,
                ]);
            $idsAusencia = collect($bandejas)->flatMap(fn (string $b) => $this->ausencias->ids($actor, $b))->unique()->all();
            if ($idsAusencia !== []) {
                $visible->orWhere(fn (Builder $a) => $a->whereIn('id', $idsAusencia)
                    ->when($tareas, fn (Builder $q) => $q->whereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', '!=', 'BORRADOR'))));
            }

            if ($actor->can('viewAny', RespaldoAdministrativo::class)) {
                $puedeAutorizar = $actor->can('respaldos.autorizar_externo') && $this->autoridadRespaldo->resolver()?->persona?->user?->id === $actor->id;
                $visible->orWhere(fn (Builder $q) => $this->tipo($q, 'RESPALDO_ADMINISTRATIVO')->whereHas('respaldoAdministrativo')
                    ->when($tareas, fn (Builder $q) => $q->where(fn (Builder $r) => $r->whereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'PENDIENTE_AUTORIZACION'))->orWhereHas('respaldoAdministrativo.correccionPendiente'))
                        ->when(! $puedeAutorizar, fn (Builder $q) => $q->whereRaw('1 = 0'))));
            }

            if ($actor->can('viewAny', SolicitudRespaldo::class)) {
                $gp = $actor->can('reviewAny', SolicitudRespaldo::class);
                $visible->orWhere(fn (Builder $q) => $this->tipo($q, 'SOLICITUD_RESPALDO')
                    ->whereHas('solicitudRespaldo', fn (Builder $s) => $s->when(! $gp, fn (Builder $s) => $s->whereIn('unidad_solicitante_id', $unidades)))
                    ->when($tareas, fn (Builder $q) => $q->where(function (Builder $s) use ($actor, $gp): void {
                        $s->whereRaw('1 = 0');
                        if ($gp && $actor->canAny(['solicitudes_respaldo.decidir', 'solicitudes_respaldo.asignar'])) {
                            $s->orWhereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'ENVIADA_GESTION_PERSONAS'));
                        }
                        if ($actor->can('solicitudes_respaldo.editar')) {
                            $s->orWhere(fn (Builder $r) => $r->where('created_by', $actor->id)->whereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'DEVUELTA_PARA_CORRECCION')));
                        }
                    })));
            }

            if ($actor->can('viewAny', ContratoRespaldo::class)) {
                $gp = $actor->can('reviewAny', ContratoRespaldo::class);
                $jefaturas = $this->alcanceContratacion->unidadesJefatura($actor);
                if ($jefaturas->isNotEmpty()) {
                    $visible->orWhere(fn (Builder $q) => $this->tipo($q, 'CONTRATO_RESPALDO')
                        ->whereHas('contratoRespaldo', fn (Builder $c) => $this->alcanceContratacion->deJefatura($c, $actor, $jefaturas, $tareas)));
                }
                $visible->orWhere(fn (Builder $q) => $this->tipo($q, 'CONTRATO_RESPALDO')
                    ->whereHas('contratoRespaldo', fn (Builder $c) => $c->when(! $gp, fn (Builder $c) => $c->whereIn('unidad_receptora_id', $actor->can('contratos_respaldo.ver') ? $unidades : [])))
                    ->when($tareas, fn (Builder $q) => $q->where(function (Builder $c) use ($actor, $gp): void {
                        $c->whereRaw('1 = 0');
                        if ($gp && $actor->can('contratos_respaldo.decidir')) {
                            $c->orWhereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'ENVIADA_GP'));
                        }
                        if ($gp && $actor->can('contratos_respaldo.documentar')) {
                            $c->orWhere(fn (Builder $d) => $d->whereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'APROBADA_PARA_DOCUMENTO'))
                                ->whereHas('contratoRespaldo', fn (Builder $v) => $v->whereDoesntHave('firmaRegistrada')));
                        }
                        if ($gp) {
                            $c->orWhereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'NO_PRESENTACION'));
                            if ($actor->can('contratos_respaldo.formalizar') && $actor->can('contratos_respaldo.registrar_firma') && $actor->can('contratos_respaldo.documentar')) {
                                $c->orWhereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'APROBADA_PARA_DOCUMENTO'));
                            }
                        }
                        if ($actor->can('contratos_respaldo.editar')) {
                            $c->orWhereHas('estadoTramite', fn (Builder $e) => $e->whereIn('codigo', ['BORRADOR', 'DEVUELTA_PARA_CORRECCION']));
                        }
                    })));
            }

            if ($actor->canAny(['tramites.ver_unidades', 'reemplazos.revisar', 'tramites.ver_todos'])) {
                $visible->orWhere(function (Builder $q) use ($actor, $tareas, $unidadesReemplazos, $unidades): void {
                    $this->tipo($q, 'REEMPLAZO')->whereHas('reemplazo');
                    if (! ($tareas && $actor->can('reemplazos.alcance_global') && $actor->can('reemplazos.revisar'))) {
                        $this->contextoReemplazos->filtrarVisibles($q, $actor, today(), $unidadesReemplazos);
                    }
                    if ($tareas) {
                        $q->where(fn (Builder $modalidad) => $modalidad->whereDoesntHave('solicitudContrato')->orWhereHas('solicitudContrato', fn (Builder $c) => $c->where('modalidad', 'TRANSITORIA')));
                        $q->where(function (Builder $r) use ($actor, $unidades, $unidadesReemplazos): void {
                            $r->whereRaw('1 = 0');
                            if ($actor->can('reemplazos.revisar')) {
                                $estados = ['ENVIADA_GESTION_PERSONAS', 'EN_REVISION'];
                                $r->orWhere(fn (Builder $revision) => $revision
                                    ->when(! $actor->can('reemplazos.alcance_global'), fn (Builder $v) => $v->where(fn (Builder $scope) => $scope->where(fn (Builder $legacy) => $legacy->whereDoesntHave('solicitudContrato')->whereIn('unidad_organizacional_id', $unidades))->orWhereHas('solicitudContrato', fn (Builder $c) => $c->whereIn('unidad_solicitante_id', $unidades))))
                                    ->whereHas('estadoTramite', fn (Builder $e) => $e->whereIn('codigo', $estados)));
                                if ($actor->can('reemplazos.generar_documento')) {
                                    $r->orWhere(fn (Builder $doc) => $doc->whereDoesntHave('solicitudContrato')->whereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'LISTA_GENERAR_DOCUMENTO'))
                                        ->when(! $actor->can('reemplazos.alcance_global'), fn (Builder $v) => $v->whereIn('unidad_organizacional_id', $unidades)));
                                }
                            }
                            if ($actor->hasRole('Solicitante') && $actor->can('reemplazos.crear')) {
                                $r->orWhere(fn (Builder $correccion) => $correccion->whereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', 'DEVUELTA_PARA_CORRECCION'))
                                    ->where(fn (Builder $v) => $v->where(fn (Builder $legacy) => $legacy->whereDoesntHave('solicitudContrato')->whereIn('unidad_organizacional_id', $unidadesReemplazos))
                                        ->orWhereHas('solicitudContrato', fn (Builder $c) => $c->whereIn('unidad_solicitante_id', $unidades))));
                            }
                        });
                    }
                });
            }
        });

        return $query->when($filtros['proceso'] ?? null, fn (Builder $q, string $v) => $q->where(function (Builder $p) use ($v, $puedeIniciar, $elegibles): void {
            $p->whereHas('tipoTramite', fn (Builder $t) => $t->where('codigo', $v));
            if ($puedeIniciar && $v === 'CONTRATO_RESPALDO') {
                $p->orWhereHas('respaldoAdministrativo.asignaciones', $elegibles);
            } elseif ($puedeIniciar && $v === 'RESPALDO_ADMINISTRATIVO') {
                $p->whereDoesntHave('respaldoAdministrativo.asignaciones', $elegibles);
            }
        }))
            ->when($filtros['estado'] ?? null, fn (Builder $q, string $v) => $q->whereHas('estadoTramite', fn (Builder $e) => $e->where('codigo', $v)))
            ->when($filtros['unidad'] ?? null, fn (Builder $q, int $v) => $q->whereRaw($unidadSql.' = ?', [...$unidadBindings, $v]))
            ->when($filtros['codigo'] ?? null, fn (Builder $q, string $v) => $q->where('codigo', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $v).'%'))
            ->orderByDesc('updated_at')->orderByDesc('id');
    }

    private function tipo(Builder $query, string $codigo): Builder
    {
        return $query->whereHas('tipoTramite', fn (Builder $t) => $t->where('codigo', $codigo));
    }
}
