<?php

namespace App\Services\Ausencias;

use App\Contracts\Tramites\TramiteTransitionGuard;
use App\Models\MotivoAusencia;
use App\Models\Persona;
use App\Models\Tramite;
use App\Models\TransicionEstado;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AusenciaTransitionGuard implements TramiteTransitionGuard
{
    public function __construct(private readonly AutoridadAusenciaService $autoridad) {}

    public function validate(Tramite $tramite, TransicionEstado $transicion, User $user, ?string $observation, array $metadata): void
    {
        if ($tramite->tipoTramite()->value('codigo') !== 'AUSENCIA') {
            return;
        }
        $ausencia = $tramite->ausencia()->with(['unidadDotacion', 'funcionario'])->firstOrFail();
        $accion = $transicion->codigo_accion;
        if (in_array($accion, ['ENVIAR_A_JEFATURA', 'ENVIAR_A_GP'], true)) {
            Gate::forUser($user)->authorize('editar-ausencia', $tramite);
            $this->validarEnvio($tramite);
            $responsable = $ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA' ? null : $this->autoridad->resolver($ausencia);
            if ($ausencia->modalidad_entrada !== 'PREVIAMENTE_AUTORIZADA' && $responsable === null) {
                throw ValidationException::withMessages(['autoridad' => 'No existe una jefatura competente vigente para esta ausencia.']);
            }
            $directoGp = $ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA' || $responsable?->persona?->user?->is($user);
            if (($accion === 'ENVIAR_A_GP') !== $directoGp) {
                throw ValidationException::withMessages(['action_code' => 'La ruta de envío no corresponde a la autoridad vigente.']);
            }
            if (($metadata['autoridad_inicial_responsabilidad_id'] ?? null) !== $responsable?->id
                || ($metadata['autoridad_inicial_user_id'] ?? null) !== $responsable?->persona?->user?->id) {
                throw ValidationException::withMessages(['autoridad' => 'La autoridad cambió durante el envío. Intente nuevamente.']);
            }

            return;
        }
        if (in_array($accion, ['AUTORIZAR_JEFATURA', 'DEVOLVER_JEFATURA'], true)) {
            if ((int) $ausencia->funcionario_id === (int) $user->persona_id) {
                throw ValidationException::withMessages(['autoridad' => 'No puede decidir sobre su propia ausencia.']);
            }
            Gate::forUser($user)->authorize('autorizar-jefatura-ausencia', $tramite);
            $actual = $this->autoridad->resolver($ausencia);
            if ($actual === null || (int) ($metadata['autoridad_actual_responsabilidad_id'] ?? 0) !== $actual->id) {
                throw ValidationException::withMessages(['autoridad' => 'La autoridad cambió durante la decisión. Intente nuevamente.']);
            }

            return;
        }
        if (in_array($accion, ['VALIDAR_GP', 'DEVOLVER_GP'], true)) {
            if ((int) $ausencia->funcionario_id === (int) $user->persona_id) {
                throw ValidationException::withMessages(['autoridad' => 'No puede decidir sobre su propia ausencia.']);
            }
            Gate::forUser($user)->authorize('validar-gp-ausencia', $tramite);
            if ($accion === 'VALIDAR_GP' && $ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA'
                && ($metadata['antecedente_validado'] ?? false) !== true) {
                throw ValidationException::withMessages(['antecedente_validado' => 'Confirme la validación del antecedente previo o devuelva la ausencia.']);
            }

            return;
        }
        throw ValidationException::withMessages(['action_code' => 'Acción de ausencia no autorizada.']);
    }

    private function validarEnvio(Tramite $tramite): void
    {
        $ausencia = $tramite->ausencia;
        if ($ausencia === null || ! MotivoAusencia::query()->whereKey($ausencia->motivo_ausencia_id)->where('activo', true)->exists()) {
            throw ValidationException::withMessages(['motivo_ausencia_id' => 'Seleccione un motivo institucional activo antes de enviar.']);
        }
        if ($ausencia->fecha_desde === null || $ausencia->fecha_hasta === null || $ausencia->fecha_hasta->lt($ausencia->fecha_desde)) {
            throw ValidationException::withMessages(['fecha_hasta' => 'Indique un período válido antes de enviar.']);
        }
        if (! Persona::query()->whereKey($ausencia->funcionario_id)->where('active', true)->whereHas('vinculosDotacion', fn ($query) => $query
            ->where('unidad_organizacional_id', $ausencia->unidad_dotacion_id)->vigentesEn($ausencia->fecha_desde))->exists()) {
            throw ValidationException::withMessages(['funcionario_id' => 'El funcionario no tiene dotación vigente al inicio de la ausencia.']);
        }
        if ($ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA' && blank($ausencia->referencia_autorizacion_previa)) {
            throw ValidationException::withMessages(['referencia_autorizacion_previa' => 'Indique la referencia de autorización previa.']);
        }
    }
}
