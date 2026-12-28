<?php

namespace App\Services\Respaldos;

use App\Contracts\Tramites\TramiteTransitionGuard;
use App\Models\ContratoRespaldo;
use App\Models\Tramite;
use App\Models\TransicionEstado;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ContratoRespaldoTransitionGuard implements TramiteTransitionGuard
{
    public function __construct(private readonly OperacionContratoRespaldo $operacion) {}

    public function validate(Tramite $tramite, TransicionEstado $transicion, User $actor, ?string $observacion, array $metadata): void
    {
        if ($tramite->tipoTramite()->value('codigo') !== 'CONTRATO_RESPALDO') {
            return;
        }
        $contrato = ContratoRespaldo::query()->with(['tramite.estadoTramite', 'unidadReceptora'])->where('tramite_id', $tramite->id)->firstOrFail();
        $accion = $transicion->codigo_accion;
        if (! $this->operacion->corresponde($contrato->id, $accion, $actor->id)) {
            throw new AuthorizationException('La transición requiere la operación contractual.');
        }
        if (in_array($accion, ['CONFIRMAR_INCORPORACION', 'INFORMAR_RETRASO', 'INFORMAR_NO_PRESENTACION'], true)) {
            Gate::forUser($actor)->authorize('incorporate', $contrato);
            $resultado = $contrato->formalizacion->incorporacion;
            $esperada = match ($accion) {
                'CONFIRMAR_INCORPORACION' => $resultado?->vinculo_id !== null && $resultado->registrado_por === $actor->id,
                'INFORMAR_NO_PRESENTACION' => $resultado?->fecha_no_presentacion !== null && $resultado->registrado_por === $actor->id,
                'INFORMAR_RETRASO' => $resultado === null,
            };
            if (! $esperada) {
                throw new AuthorizationException('La decisión de incorporación no corresponde a la transición.');
            }

            return;
        }
        if ($accion === 'FORMALIZAR') {
            Gate::forUser($actor)->authorize('formalize', $contrato);
            if (! $contrato->formalizacion()->where('formalizado_por', $actor->id)->where('respaldo_id', $contrato->respaldo_id)->exists()) {
                throw new AuthorizationException('No consta una validación de la evidencia.');
            }
        } elseif (in_array($accion, ['ENVIAR', 'REENVIAR'], true)) {
            Gate::forUser($actor)->authorize('send', $contrato);
        } elseif (in_array($accion, ['DEVOLVER', 'APROBAR'], true)) {
            Gate::forUser($actor)->authorize('decide', $contrato);
        } elseif ($accion === 'CANCELAR') {
            Gate::forUser($actor)->authorize('cancel', $contrato);
        } elseif ($accion === 'DEVOLVER_DOCUMENTO') {
            Gate::forUser($actor)->authorize('document', $contrato);
        } else {
            throw new AuthorizationException('Acción contractual no permitida.');
        }
        if ($accion !== 'CANCELAR') {
            if (! DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $contrato->respaldo_id)->where('asignacion_id', $contrato->asignacion_id)->exists()
                || ! DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $contrato->respaldo_id)->where('asignacion_id', $contrato->asignacion_id)->exists()) {
                throw ValidationException::withMessages(['contrato' => 'La asignación y reserva contractual deben continuar activas.']);
            }
        }
        if (in_array($accion, ['ENVIAR', 'REENVIAR', 'APROBAR'], true)
            && ($contrato->candidato_persona_id === null || $contrato->fecha_desde === null || $contrato->fecha_hasta === null
                || blank($contrato->cargo) || $contrato->estamento_id === null || $contrato->calidad_contractual_id === null
                || $contrato->jornada_horas === null
                || ! DB::table('reservas_contrato_persona_activas')->where('contrato_id', $contrato->id)->exists())) {
            throw ValidationException::withMessages(['contrato' => 'Complete condiciones y confirme el candidato antes de enviar o aprobar.']);
        }
    }
}
