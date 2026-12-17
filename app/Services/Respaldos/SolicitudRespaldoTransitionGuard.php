<?php

namespace App\Services\Respaldos;

use App\Contracts\Tramites\TramiteTransitionGuard;
use App\Models\SolicitudRespaldo;
use App\Models\Tramite;
use App\Models\TransicionEstado;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SolicitudRespaldoTransitionGuard implements TramiteTransitionGuard
{
    public function __construct(private readonly OperacionSolicitudRespaldo $operacion) {}

    public function validate(Tramite $tramite, TransicionEstado $transicion, User $actor, ?string $observacion, array $metadata): void
    {
        if ($tramite->tipoTramite()->value('codigo') !== 'SOLICITUD_RESPALDO') {
            return;
        }
        $solicitud = SolicitudRespaldo::query()->with(['tramite.estadoTramite', 'unidadSolicitante'])->where('tramite_id', $tramite->id)->firstOrFail();
        $accion = $transicion->codigo_accion;
        if (! $this->operacion->corresponde($solicitud->id, $accion, $actor->id)) {
            throw new AuthorizationException('La transición requiere la operación de dominio.');
        }
        if (in_array($accion, ['ENVIAR', 'REENVIAR'], true)) {
            Gate::forUser($actor)->authorize('send', $solicitud);
            if (blank($solicitud->justificacion) || $solicitud->cantidad < 1 || ! $solicitud->unidadReceptora?->activo) {
                throw ValidationException::withMessages(['solicitud' => 'La solicitud no está completa.']);
            }
        } elseif ($accion === 'CANCELAR') {
            Gate::forUser($actor)->authorize('cancel', $solicitud);
            if ($solicitud->cantidadAsignada() !== 0) {
                throw ValidationException::withMessages(['solicitud' => 'Debe liberar las asignaciones antes de cancelar.']);
            }
        } elseif (in_array($accion, ['DEVOLVER', 'RECHAZAR'], true)) {
            Gate::forUser($actor)->authorize('decide', $solicitud);
            if ($solicitud->cantidadAsignada() !== 0) {
                throw ValidationException::withMessages(['solicitud' => 'La solicitud parcialmente atendida conserva sus asignaciones; libérelas antes de decidir.']);
            }
        } elseif ($accion === 'COMPLETAR') {
            Gate::forUser($actor)->authorize('assign', SolicitudRespaldo::class);
            if ($solicitud->saldoPendiente() !== 0) {
                throw ValidationException::withMessages(['solicitud' => 'Aún existe saldo pendiente.']);
            }
        } elseif ($accion === 'REABRIR') {
            Gate::forUser($actor)->authorize('release', SolicitudRespaldo::class);
            if ($solicitud->saldoPendiente() === 0) {
                throw ValidationException::withMessages(['solicitud' => 'La solicitud sigue completamente atendida.']);
            }
        } else {
            throw new AuthorizationException('Acción no permitida para la solicitud.');
        }
    }
}
