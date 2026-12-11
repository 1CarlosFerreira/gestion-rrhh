<?php

namespace App\Actions\Ausencias;

use App\Models\Tramite;
use App\Models\User;
use App\Services\Ausencias\ContextoAusenciaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ActualizarBorradorAusencia
{
    public function __construct(private readonly ContextoAusenciaService $contexto) {}

    public function execute(Tramite $tramite, array $entrada, User $actor): Tramite
    {
        return DB::transaction(function () use ($tramite, $entrada, $actor): Tramite {
            $tramite = Tramite::query()->with(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'ausencia'])
                ->lockForUpdate()->findOrFail($tramite->id);
            Gate::forUser($actor)->authorize('editar-ausencia', $tramite);
            if ($tramite->ausencia === null || ! in_array($tramite->estadoTramite?->codigo, ['BORRADOR', 'DEVUELTA_PARA_CORRECCION'], true)) {
                throw ValidationException::withMessages(['tramite' => 'Solo puede editarse un borrador o una solicitud devuelta para corrección.']);
            }
            $datos = $this->contexto->preparar($actor, $entrada);
            $tramite->update(['unidad_organizacional_id' => $datos['unidad_solicitante_id']]);
            unset($datos['unidad_solicitante_id']);
            $tramite->ausencia->update([...$datos, 'updated_by' => $actor->id]);
            $tramite->historial()->create([
                'user_id' => $actor->id,
                'action_code' => 'BORRADOR_AUSENCIA_ACTUALIZADO',
                'occurred_at' => now(),
            ]);

            return $tramite->refresh()->load('ausencia');
        });
    }
}
