<?php

namespace App\Actions\Respaldos;

use App\Actions\Tramites\GenerarCodigoTramite;
use App\Actions\Tramites\TransicionarTramite;
use App\Models\EstadoTramite;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAsignacion;
use App\Models\SolicitudRespaldo;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Services\Accesos\AccesoOperativoService;
use App\Services\Respaldos\OperacionSolicitudRespaldo;
use App\Services\Respaldos\PeriodosInclusivos;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GestionarSolicitudesRespaldo
{
    public function __construct(
        private readonly GenerarCodigoTramite $codigo,
        private readonly TransicionarTramite $transicionar,
        private readonly OperacionSolicitudRespaldo $operacion,
        private readonly PeriodosInclusivos $periodos,
        private readonly TransaccionPeriodosTransitorios $transaccion,
        private readonly AccesoOperativoService $accesos,
    ) {}

    public function crear(User $actor, array $datos): SolicitudRespaldo
    {
        return DB::transaction(function () use ($actor, $datos): SolicitudRespaldo {
            $this->validarDatos($actor, $datos);
            $tipo = TipoTramite::query()->where('codigo', 'SOLICITUD_RESPALDO')->where('activo', true)->firstOrFail();
            $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'BORRADOR')->firstOrFail();
            $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => $this->codigo->execute(),
                'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
                'unidad_organizacional_id' => $datos['unidad_solicitante_id'], 'created_by' => $actor->id]);

            return SolicitudRespaldo::query()->create(['tramite_id' => $tramite->id, ...$datos]);
        });
    }

    public function actualizar(SolicitudRespaldo $solicitud, User $actor, array $datos): void
    {
        DB::transaction(function () use ($solicitud, $actor, $datos): void {
            $solicitud = SolicitudRespaldo::query()->lockForUpdate()->findOrFail($solicitud->id);
            Gate::forUser($actor)->authorize('update', $solicitud);
            $this->validarDatos($actor, $datos);
            if ($solicitud->cantidadAsignada() !== 0) {
                throw ValidationException::withMessages(['solicitud' => 'La solicitud tiene asignaciones activas.']);
            }
            $solicitud->update($datos);
            $solicitud->tramite->update(['unidad_organizacional_id' => $datos['unidad_solicitante_id']]);
        });
    }

    public function transitar(SolicitudRespaldo $solicitud, User $actor, string $accion, ?string $motivo = null): void
    {
        DB::transaction(function () use ($solicitud, $actor, $accion, $motivo): void {
            $solicitud = SolicitudRespaldo::query()->lockForUpdate()->findOrFail($solicitud->id);
            $this->operacion->ejecutar($solicitud->id, $accion, $actor->id,
                fn () => $this->transicionar->execute($solicitud->tramite, $accion, $actor, $motivo));
        });
    }

    public function asignar(User $actor, RespaldoAdministrativo $respaldo, ?SolicitudRespaldo $solicitud, int $unidadId, string $desde, string $hasta, string $fundamento): RespaldoAsignacion
    {
        $version = $respaldo->vigente()->firstOrFail();

        return $this->transaccion->ejecutar([$version->funcionario_origen_id], function () use ($actor, $respaldo, $solicitud, $unidadId, $desde, $hasta, $fundamento, $version): RespaldoAsignacion {
            $respaldo = RespaldoAdministrativo::query()->with(['tramite.estadoTramite', 'vigente'])->lockForUpdate()->findOrFail($respaldo->id);
            $solicitud = $solicitud === null ? null : SolicitudRespaldo::query()->with('tramite.estadoTramite')->lockForUpdate()->findOrFail($solicitud->id);
            Gate::forUser($actor)->authorize($solicitud === null ? 'assignDirect' : 'assign', SolicitudRespaldo::class);
            $unidad = UnidadOrganizacional::query()->whereKey($unidadId)->where('activo', true)->first();
            if ($unidad === null || $respaldo->version_vigente_id !== $version->id
                || $respaldo->tramite->estadoTramite?->codigo !== 'DISPONIBLE'
                || $respaldo->correccionPendiente()->exists()
                || DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $respaldo->id)->exists()) {
                throw ValidationException::withMessages(['respaldo' => 'El respaldo no está disponible para una nueva asignación.']);
            }
            $this->periodos->validar($desde, $hasta);
            if (! $this->periodos->contiene($version->fecha_desde->toDateString(), $version->fecha_hasta->toDateString(), $desde, $hasta)) {
                throw ValidationException::withMessages(['fecha_desde' => 'El respaldo no cubre todo el período indicado.']);
            }
            if ($solicitud !== null && ($solicitud->tramite->estadoTramite?->codigo !== 'ENVIADA_GESTION_PERSONAS'
                || $solicitud->saldoPendiente() < 1 || $solicitud->unidad_receptora_id !== $unidad->id
                || $solicitud->fecha_desde->toDateString() !== $desde || $solicitud->fecha_hasta->toDateString() !== $hasta)) {
                throw ValidationException::withMessages(['solicitud' => 'La solicitud no admite este respaldo o ya no tiene saldo.']);
            }
            if (blank($fundamento)) {
                throw ValidationException::withMessages(['fundamento' => 'Indique el fundamento de la asignación.']);
            }
            $asignacion = RespaldoAsignacion::query()->create([
                'respaldo_id' => $respaldo->id, 'version_id' => $version->id,
                'solicitud_respaldo_id' => $solicitud?->id, 'unidad_receptora_id' => $unidad->id,
                'fecha_desde' => $desde, 'fecha_hasta' => $hasta, 'asignado_por' => $actor->id,
                'asignado_at' => now(), 'fundamento' => trim($fundamento),
            ]);
            DB::table('respaldo_asignaciones_activas')->insert(['respaldo_id' => $respaldo->id, 'asignacion_id' => $asignacion->id]);
            $this->historia($respaldo->tramite, $actor, 'ASIGNAR', $asignacion->id, $fundamento);
            if ($solicitud !== null) {
                $this->historia($solicitud->tramite, $actor, 'ASIGNAR_RESPALDO', $asignacion->id, $fundamento);
                if ($solicitud->saldoPendiente() === 0) {
                    $this->operacion->ejecutar($solicitud->id, 'COMPLETAR', $actor->id,
                        fn () => $this->transicionar->execute($solicitud->tramite, 'COMPLETAR', $actor));
                }
            }

            app(GestionarContratosRespaldo::class)->crearAutomaticoBajoBloqueo($actor, $respaldo, $asignacion);

            return $asignacion;
        });
    }

    public function liberar(User $actor, RespaldoAsignacion $asignacion, string $motivo): void
    {
        $version = $asignacion->version()->firstOrFail();
        $this->transaccion->ejecutar([$version->funcionario_origen_id], function () use ($actor, $asignacion, $motivo): void {
            $respaldo = RespaldoAdministrativo::query()->lockForUpdate()->findOrFail($asignacion->respaldo_id);
            $asignacion = RespaldoAsignacion::query()->lockForUpdate()->findOrFail($asignacion->id);
            $this->liberarBajoBloqueo($actor, $respaldo, $asignacion, $motivo);
        });
    }

    public function liberarBajoBloqueo(User $actor, RespaldoAdministrativo $respaldo, RespaldoAsignacion $asignacion, string $motivo): void
    {
        $solicitud = $asignacion->solicitud_respaldo_id === null ? null : SolicitudRespaldo::query()->lockForUpdate()->findOrFail($asignacion->solicitud_respaldo_id);
        Gate::forUser($actor)->authorize('release', SolicitudRespaldo::class);
        if (blank($motivo) || $asignacion->liberado_at !== null
            || ! DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $respaldo->id)->where('asignacion_id', $asignacion->id)->exists()) {
            throw ValidationException::withMessages(['asignacion' => 'La asignación no está activa o falta el motivo.']);
        }
        if ($respaldo->formalizacion()->exists()) {
            throw ValidationException::withMessages(['asignacion' => 'No se puede liberar un respaldo consumido.']);
        }
        if (DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $respaldo->id)->exists()) {
            throw ValidationException::withMessages(['asignacion' => 'Cancele y libere la reserva contractual antes de liberar la asignación.']);
        }
        $asignacion->update(['liberado_por' => $actor->id, 'liberado_at' => now(), 'motivo_liberacion' => trim($motivo)]);
        DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $respaldo->id)->where('asignacion_id', $asignacion->id)->delete();
        $this->historia($respaldo->tramite, $actor, 'LIBERAR_ASIGNACION', $asignacion->id, $motivo);
        if ($solicitud !== null) {
            $this->historia($solicitud->tramite, $actor, 'LIBERAR_ASIGNACION', $asignacion->id, $motivo);
            if ($solicitud->tramite->estadoTramite?->codigo === 'ATENDIDA') {
                $this->operacion->ejecutar($solicitud->id, 'REABRIR', $actor->id,
                    fn () => $this->transicionar->execute($solicitud->tramite, 'REABRIR', $actor, $motivo));
            }
        }
    }

    private function validarDatos(User $actor, array $datos): void
    {
        $solicitante = UnidadOrganizacional::query()->whereKey($datos['unidad_solicitante_id'])->where('activo', true)->firstOrFail();
        Gate::forUser($actor)->authorize('create', [SolicitudRespaldo::class, $solicitante]);
        $receptora = UnidadOrganizacional::query()->whereKey($datos['unidad_receptora_id'])->where('activo', true)->first();
        if ($receptora === null || ! $this->accesos->tieneAcceso($actor, $receptora, now())) {
            throw ValidationException::withMessages(['unidad_receptora_id' => 'La unidad receptora debe estar en el alcance operativo autorizado.']);
        }
        $this->periodos->validar($datos['fecha_desde'], $datos['fecha_hasta']);
        if ((int) $datos['cantidad'] < 1 || blank($datos['justificacion'])) {
            throw ValidationException::withMessages(['cantidad' => 'Indique cantidad y justificación.']);
        }
        if (($datos['tramite_ausencia_id'] ?? null) !== null) {
            $ausencia = TramiteAusencia::query()->with('tramite.estadoTramite')->findOrFail($datos['tramite_ausencia_id']);
            Gate::forUser($actor)->authorize('ver-historial-ausencia', $ausencia->tramite);
            if ($ausencia->tramite->estadoTramite?->codigo !== 'APROBADA') {
                throw ValidationException::withMessages(['tramite_ausencia_id' => 'La ausencia debe estar aprobada.']);
            }
        }
    }

    private function historia(Tramite $tramite, User $actor, string $accion, int $asignacionId, string $motivo): void
    {
        $tramite->historial()->create(['user_id' => $actor->id, 'action_code' => $accion,
            'to_estado_id' => $tramite->estado_tramite_id,
            'observation' => trim($motivo), 'metadata' => ['asignacion_id' => $asignacionId], 'occurred_at' => now()]);
    }
}
