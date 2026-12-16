<?php

namespace App\Services\Respaldos;

use App\Contracts\Tramites\TramiteTransitionGuard;
use App\Models\Tramite;
use App\Models\TransicionEstado;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RespaldoTransitionGuard implements TramiteTransitionGuard
{
    public function __construct(
        private readonly AutoridadRespaldoService $autoridad,
        private readonly ConflictosPeriodosTransitorios $conflictos,
        private readonly OperacionTransicionRespaldo $operacion,
        private readonly ValidarEvidenciaRespaldo $evidencia,
    ) {}

    public function validate(Tramite $tramite, TransicionEstado $transicion, User $user, ?string $observation, array $metadata): void
    {
        if ($tramite->tipoTramite()->value('codigo') !== 'RESPALDO_ADMINISTRATIVO') {
            return;
        }

        $accion = $transicion->codigo_accion;
        if (! in_array($accion, ['AUTORIZAR_EXTERNO', 'RECHAZAR_EXTERNO'], true)) {
            throw ValidationException::withMessages(['action_code' => 'Acción de respaldo no autorizada.']);
        }

        $respaldo = $tramite->respaldoAdministrativo()->with(['vigente.evidencia', 'tramite.estadoTramite'])->firstOrFail();
        Gate::forUser($user)->authorize('decide', $respaldo);
        $responsabilidad = $this->autoridad->resolver();
        $version = $respaldo->vigente;
        if ($respaldo->origen !== 'EXTERNO' || $tramite->estadoTramite?->codigo !== 'PENDIENTE_AUTORIZACION'
            || $tramite->created_by === $user->id || $version === null || $version->respaldo_id !== $respaldo->id
            || $respaldo->correccionPendiente()->exists()) {
            throw new AuthorizationException('La propuesta externa no admite esta decisión.');
        }
        if ($responsabilidad === null || (int) ($metadata['responsabilidad_id'] ?? 0) !== $responsabilidad->id
            || (int) ($metadata['version_id'] ?? 0) !== $version->id
            || ! $this->operacion->corresponde($tramite->id, $accion, $user->id, $version->id, $version->funcionario_origen_id)) {
            throw new AuthorizationException('La decisión requiere su operación de dominio y autoridad vigentes.');
        }
        if ($accion === 'RECHAZAR_EXTERNO') {
            if (blank($observation)) {
                throw ValidationException::withMessages(['observation' => 'El rechazo requiere motivo.']);
            }

            return;
        }

        $this->evidencia->validar($version, $tramite->id);
        if ($this->conflictos->respaldoAdministrativoBajoBloqueo($version->funcionario_origen_id, $version->fecha_desde->toDateString(), $version->fecha_hasta->toDateString(), $respaldo->id)) {
            throw ValidationException::withMessages(['fecha_desde' => 'Existe un respaldo superpuesto en el Banco o V3; se requiere revisión.']);
        }
    }
}
