<?php

namespace App\Policies;

use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\RespaldoAsignacion;
use App\Models\TramiteAdjunto;
use App\Models\User;
use App\Services\Accesos\AccesoOperativoService;
use App\Services\Responsabilidades\ResponsabilidadInstitucionalService;

class ContratoRespaldoPolicy
{
    public function __construct(private readonly AccesoOperativoService $accesos, private readonly ResponsabilidadInstitucionalService $responsabilidades) {}

    public function reviewAny(User $actor): bool
    {
        return $actor->active && $actor->hasRole('Gestión de Personas') && $actor->can('contratos_respaldo.revisar');
    }

    public function viewAny(User $actor): bool
    {
        return $this->reviewAny($actor) || $this->chiefAccess($actor)
            || ($actor->active && $actor->can('contratos_respaldo.ver'));
    }

    public function create(User $actor, RespaldoAsignacion $asignacion): bool
    {
        return $actor->active && $actor->can('contratos_respaldo.crear')
            && $this->accesos->tieneAcceso($actor, $asignacion->unidadReceptora, now());
    }

    private function chiefAccess(User $actor): bool
    {
        return $actor->active && $actor->hasRole('Jefatura') && $actor->can('contratos_respaldo.incorporar');
    }

    public function destinationChief(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->chiefAccess($actor) && $actor->persona_id !== $contrato->candidato_persona_id
            && in_array($contrato->tramite->estadoTramite?->codigo, ['FORMALIZADA', 'INCORPORADA', 'NO_PRESENTACION'], true)
            && $contrato->unidadReceptora->activo
            && $this->responsabilidades->responsableVigente($contrato->unidadReceptora, now())?->persona?->user?->is($actor) === true;
    }

    public function incorporate(User $actor, ContratoRespaldo $contrato): bool
    {
        return $contrato->tramite->estadoTramite?->codigo === 'FORMALIZADA'
            && $this->destinationChief($actor, $contrato) && $contrato->formalizacion()->exists();
    }

    public function formalize(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->reviewAny($actor) && $actor->can('contratos_respaldo.formalizar')
            && $actor->can('contratos_respaldo.registrar_firma') && $actor->can('contratos_respaldo.documentar')
            && $contrato->tramite->estadoTramite?->codigo === 'APROBADA_PARA_DOCUMENTO';
    }

    public function view(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->reviewAny($actor) || $this->destinationChief($actor, $contrato) || ($actor->active && $actor->can('contratos_respaldo.ver')
            && $this->accesos->tieneAcceso($actor, $contrato->unidadReceptora, now()));
    }

    public function update(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->view($actor, $contrato) && $actor->can('contratos_respaldo.editar')
            && in_array($contrato->tramite->estadoTramite?->codigo, ['BORRADOR', 'DEVUELTA_PARA_CORRECCION'], true);
    }

    public function send(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->update($actor, $contrato) && $actor->can('contratos_respaldo.enviar');
    }

    public function decide(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->reviewAny($actor) && $actor->can('contratos_respaldo.decidir')
            && $contrato->tramite->estadoTramite?->codigo === 'ENVIADA_GP';
    }

    public function cancel(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->reviewAny($actor) && $actor->can('contratos_respaldo.cancelar')
            && $contrato->tramite->estadoTramite?->codigo !== 'CANCELADA' && ! $contrato->formalizacion()->exists()
            && ! $contrato->firmaRegistrada()->exists();
    }

    public function document(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->reviewAny($actor) && $actor->can('contratos_respaldo.documentar')
            && $contrato->tramite->estadoTramite?->codigo === 'APROBADA_PARA_DOCUMENTO'
            && ! $contrato->firmaRegistrada()->exists();
    }

    public function trackDocument(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->document($actor, $contrato) && $actor->can('contratos_respaldo.seguimiento_documental');
    }

    public function registerSignature(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->document($actor, $contrato) && $actor->can('contratos_respaldo.registrar_firma');
    }

    public function viewDocument(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->reviewAny($actor);
    }

    public function viewSharedDocuments(User $actor, ContratoRespaldo $contrato): bool
    {
        return $actor->active && $actor->hasRole('Solicitante')
            && $actor->can('contratos_respaldo.consultar_documentos')
            && $actor->can('contratos_respaldo.ver')
            && $this->accesos->tieneAcceso($actor, $contrato->unidadReceptora, now());
    }

    public function viewGeneratedDocument(User $actor, ContratoRespaldo $contrato, DocumentoGenerado $documento): bool
    {
        if ($documento->tramite_id !== $contrato->tramite_id
            || $documento->adjunto === null
            || $documento->adjunto->tramite_id !== $contrato->tramite_id
            || $documento->adjunto->mime_type !== 'application/pdf') {
            return false;
        }

        if ($this->viewDocument($actor, $contrato)) {
            return true;
        }

        return $this->viewSharedDocuments($actor, $contrato)
            && $documento->status === 'VIGENTE'
            && in_array($contrato->tramite->estadoTramite?->codigo, ['APROBADA_PARA_DOCUMENTO', 'FORMALIZADA', 'INCORPORADA', 'NO_PRESENTACION'], true)
            && $contrato->candidato !== null
            && ($documento->metadata['candidato']['rut'] ?? null) === $contrato->candidato->rut
            && $documento->adjunto->status === 'ACTIVO';
    }

    public function viewDocumentAttachment(User $actor, ContratoRespaldo $contrato, TramiteAdjunto $adjunto): bool
    {
        if ($adjunto->tramite_id !== $contrato->tramite_id || $adjunto->mime_type !== 'application/pdf') {
            return false;
        }

        if ($this->viewDocument($actor, $contrato)) {
            return true;
        }

        $firma = $contrato->firmaRegistrada;

        return $this->viewSharedDocuments($actor, $contrato)
            && $adjunto->status === 'ACTIVO'
            && $firma !== null && $firma->adjunto_id === $adjunto->id
            && $firma->documento !== null
            && $this->viewGeneratedDocument($actor, $contrato, $firma->documento);
    }
}
