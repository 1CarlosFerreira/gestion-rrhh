<?php

namespace App\Policies;

use App\Models\DocumentoGenerado;
use App\Models\Tramite;
use App\Models\User;
use App\Services\Ausencias\AutoridadAusenciaService;
use App\Services\Ausencias\ContextoAusenciaService;

class TramiteAusenciaPolicy
{
    public function __construct(private readonly ContextoAusenciaService $contexto, private readonly AutoridadAusenciaService $autoridad) {}

    public function create(User $actor): bool
    {
        return $actor->active && $actor->hasRole('Solicitante')
            && $actor->can('tramites.crear') && $actor->can('ausencias.crear')
            && $this->contexto->contextosSolicitantes($actor)->isNotEmpty();
    }

    public function view(User $actor, Tramite $tramite): bool
    {
        return $tramite->tipoTramite?->codigo === 'AUSENCIA'
            && ($tramite->estadoTramite?->codigo !== 'APROBADA' || $this->viewHistory($actor, $tramite))
            && $tramite->unidadOrganizacional !== null
            && $this->contexto->puedeVer($actor, $tramite->unidadOrganizacional);
    }

    public function viewSummary(User $actor, Tramite $tramite): bool
    {
        return $tramite->tipoTramite?->codigo === 'AUSENCIA'
            && ($tramite->estadoTramite?->codigo !== 'APROBADA' || $this->viewHistory($actor, $tramite))
            && $tramite->unidadOrganizacional !== null
            && $tramite->ausencia?->unidadDotacion !== null
            && $this->contexto->puedeVerResumen($actor, $tramite->unidadOrganizacional, $tramite->ausencia->unidadDotacion);
    }

    public function update(User $actor, Tramite $tramite): bool
    {
        return $actor->hasRole('Solicitante') && $actor->can('ausencias.editar')
            && in_array($tramite->estadoTramite?->codigo, ['BORRADOR', 'DEVUELTA_PARA_CORRECCION'], true) && $this->view($actor, $tramite);
    }

    public function authorizeChief(User $actor, Tramite $tramite, ?array $contextoAutoridad = null): bool
    {
        if (! $actor->active || ! $actor->can('ausencias.autorizar_jefatura')
            || $tramite->tipoTramite?->codigo !== 'AUSENCIA'
            || $tramite->estadoTramite?->codigo !== 'ENVIADA_JEFATURA'
            || $tramite->ausencia === null || $tramite->ausencia->funcionario_id === $actor->persona_id) {
            return false;
        }

        return $this->autoridad->resolver($tramite->ausencia, $contextoAutoridad)?->persona?->user?->is($actor) === true;
    }

    public function validatePeopleManagement(User $actor, Tramite $tramite): bool
    {
        return $actor->active && $actor->hasRole('Gestión de Personas')
            && $actor->can('ausencias.validar_gp')
            && $tramite->tipoTramite?->codigo === 'AUSENCIA'
            && $tramite->estadoTramite?->codigo === 'ENVIADA_GESTION_PERSONAS'
            && $tramite->ausencia !== null
            && $tramite->ausencia->funcionario_id !== $actor->persona_id;
    }

    public function viewHistory(User $actor, Tramite $tramite, ?array $contextoAutoridad = null): bool
    {
        if (! $actor->active || ! $actor->can('ausencias.ver_historial')
            || $tramite->tipoTramite?->codigo !== 'AUSENCIA'
            || $tramite->estadoTramite?->codigo !== 'APROBADA' || $tramite->ausencia === null) {
            return false;
        }

        if ($actor->hasRole('Gestión de Personas') && $tramite->ausencia->funcionario_id !== $actor->persona_id) {
            return true;
        }

        if ($actor->hasRole('Solicitante') && $tramite->unidadOrganizacional !== null
            && $this->contexto->puedeVer($actor, $tramite->unidadOrganizacional)) {
            return true;
        }

        return $actor->can('ausencias.autorizar_jefatura')
            && $this->autoridad->resolver($tramite->ausencia, $contextoAutoridad)?->persona?->user?->is($actor) === true;
    }

    public function generateDocument(User $actor, Tramite $tramite): bool
    {
        return $actor->hasRole('Gestión de Personas') && $actor->can('ausencias.validar_gp')
            && $tramite->ausencia !== null && $tramite->ausencia->funcionario_id !== $actor->persona_id
            && $actor->can('tramites.adjuntos.descargar') && $this->viewHistory($actor, $tramite);
    }

    public function viewGeneratedDocument(User $actor, Tramite $tramite, DocumentoGenerado $documento): bool
    {
        if ($documento->tramite_id !== $tramite->id || $documento->adjunto?->tramite_id !== $tramite->id
            || $documento->adjunto?->mime_type !== 'application/pdf' || $documento->adjunto?->status !== 'ACTIVO') {
            return false;
        }

        return $this->generateDocument($actor, $tramite)
            || ($actor->can('tramites.adjuntos.descargar') && $this->view($actor, $tramite)
                && $tramite->estadoTramite?->codigo === 'APROBADA' && $documento->status === 'VIGENTE'
                && ($documento->metadata['funcionario']['id'] ?? null) === $tramite->ausencia?->funcionario_id);
    }
}
