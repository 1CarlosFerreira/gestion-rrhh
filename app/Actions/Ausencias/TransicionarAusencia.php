<?php

namespace App\Actions\Ausencias;

use App\Actions\Tramites\TransicionarTramite;
use App\Models\Tramite;
use App\Models\User;
use App\Services\Ausencias\AutoridadAusenciaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TransicionarAusencia
{
    public function __construct(private readonly TransicionarTramite $transicionar, private readonly AutoridadAusenciaService $autoridad) {}

    public function guardarYEnviar(Tramite $tramite, array $datos, User $actor, ActualizarBorradorAusencia $actualizar): Tramite
    {
        return DB::transaction(function () use ($tramite, $datos, $actor, $actualizar): Tramite {
            $actualizar->execute($tramite, $datos, $actor);

            return $this->enviar($tramite, $actor);
        });
    }

    public function enviar(Tramite $tramite, User $actor): Tramite
    {
        return DB::transaction(function () use ($tramite, $actor): Tramite {
            $tramite = $this->bloquear($tramite);
            Gate::forUser($actor)->authorize('editar-ausencia', $tramite);
            $ausencia = $tramite->ausencia;
            $responsable = $ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA' ? null : $this->autoridad->resolver($ausencia);
            $userResponsable = $responsable?->persona?->user;
            $metadata = [
                'autoridad_inicial_responsabilidad_id' => $responsable?->id,
                'autoridad_inicial_user_id' => $userResponsable?->id,
                'modalidad' => $ausencia->modalidad_entrada,
            ];
            $ausencia->update([
                'autoridad_inicial_responsabilidad_id' => $responsable?->id,
                'autoridad_inicial_user_id' => $userResponsable?->id,
                'autoridad_inicial_at' => now(),
            ]);
            if ($tramite->submitted_at === null) {
                $tramite->update(['submitted_at' => now()]);
            }
            $accion = $ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA' || $userResponsable?->is($actor)
                ? 'ENVIAR_A_GP' : 'ENVIAR_A_JEFATURA';
            if ($responsable !== null && $userResponsable?->is($actor)) {
                $metadata['autorizacion_jefatura_en_envio'] = true;
            }

            return $this->transicionar->execute($tramite, $accion, $actor, null, $metadata);
        });
    }

    public function decidir(Tramite $tramite, User $actor, string $accion, ?string $observacion = null, bool $antecedenteValidado = false): Tramite
    {
        return DB::transaction(function () use ($tramite, $actor, $accion, $observacion, $antecedenteValidado): Tramite {
            $tramite = $this->bloquear($tramite);
            $ausencia = $tramite->ausencia;
            $metadata = [];
            if (in_array($accion, ['AUTORIZAR_JEFATURA', 'DEVOLVER_JEFATURA'], true)) {
                Gate::forUser($actor)->authorize('autorizar-jefatura-ausencia', $tramite);
                $actual = $this->autoridad->resolver($ausencia);
                $metadata = [
                    'autoridad_inicial_responsabilidad_id' => $ausencia->autoridad_inicial_responsabilidad_id,
                    'autoridad_actual_responsabilidad_id' => $actual?->id,
                    'autoridad_cambiada' => $actual?->id !== $ausencia->autoridad_inicial_responsabilidad_id,
                    'actor_efectivo_user_id' => $actor->id,
                ];
            } else {
                Gate::forUser($actor)->authorize('validar-gp-ausencia', $tramite);
                $metadata = ['actor_efectivo_user_id' => $actor->id, 'antecedente_validado' => $antecedenteValidado];
            }

            return $this->transicionar->execute($tramite, $accion, $actor, $observacion, $metadata);
        });
    }

    private function bloquear(Tramite $tramite): Tramite
    {
        return Tramite::query()->with(['tipoTramite', 'estadoTramite', 'ausencia.unidadDotacion', 'ausencia.funcionario', 'unidadOrganizacional'])
            ->lockForUpdate()->findOrFail($tramite->id);
    }
}
