<?php

namespace App\Policies;

use App\Models\Tramite;
use App\Models\User;
use App\Services\Ausencias\ContextoAusenciaService;

class TramiteAusenciaPolicy
{
    public function __construct(private readonly ContextoAusenciaService $contexto) {}

    public function create(User $actor): bool
    {
        return $actor->active && $actor->hasRole('Solicitante')
            && $actor->can('tramites.crear') && $actor->can('ausencias.crear')
            && $this->contexto->contextosSolicitantes($actor)->isNotEmpty();
    }

    public function view(User $actor, Tramite $tramite): bool
    {
        return $tramite->tipoTramite?->codigo === 'AUSENCIA'
            && $tramite->unidadOrganizacional !== null
            && $this->contexto->puedeVer($actor, $tramite->unidadOrganizacional);
    }

    public function viewSummary(User $actor, Tramite $tramite): bool
    {
        return $tramite->tipoTramite?->codigo === 'AUSENCIA'
            && $tramite->unidadOrganizacional !== null
            && $tramite->ausencia?->unidadDotacion !== null
            && $this->contexto->puedeVerResumen($actor, $tramite->unidadOrganizacional, $tramite->ausencia->unidadDotacion);
    }

    public function update(User $actor, Tramite $tramite): bool
    {
        return $actor->hasRole('Solicitante') && $actor->can('ausencias.editar')
            && $tramite->estadoTramite?->codigo === 'BORRADOR' && $this->view($actor, $tramite);
    }
}
