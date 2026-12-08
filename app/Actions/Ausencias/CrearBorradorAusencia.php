<?php

namespace App\Actions\Ausencias;

use App\Actions\Tramites\CrearTramite;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\User;
use App\Services\Ausencias\ContextoAusenciaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CrearBorradorAusencia
{
    public function __construct(private readonly CrearTramite $crearTramite, private readonly ContextoAusenciaService $contexto) {}

    public function execute(array $entrada, User $actor): Tramite
    {
        return DB::transaction(function () use ($entrada, $actor): Tramite {
            Gate::forUser($actor)->authorize('crear-ausencia');
            $datos = $this->contexto->preparar($actor, $entrada);
            $tipo = TipoTramite::query()->where('codigo', 'AUSENCIA')->where('activo', true)->firstOrFail();
            $tramite = $this->crearTramite->execute($tipo, $actor);
            $tramite->update(['unidad_organizacional_id' => $datos['unidad_solicitante_id']]);
            unset($datos['unidad_solicitante_id']);
            $tramite->ausencia()->create($datos);

            return $tramite->refresh()->load('ausencia');
        });
    }
}
