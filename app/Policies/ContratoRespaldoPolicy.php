<?php

namespace App\Policies;

use App\Models\ContratoRespaldo;
use App\Models\RespaldoAsignacion;
use App\Models\User;
use App\Services\Accesos\AccesoOperativoService;

class ContratoRespaldoPolicy
{
    public function __construct(private readonly AccesoOperativoService $accesos) {}

    public function reviewAny(User $actor): bool
    {
        return $actor->active && $actor->hasRole('Gestión de Personas') && $actor->can('contratos_respaldo.revisar');
    }

    public function viewAny(User $actor): bool
    {
        return $this->reviewAny($actor) || ($actor->active && $actor->can('contratos_respaldo.ver'));
    }

    public function create(User $actor, RespaldoAsignacion $asignacion): bool
    {
        return $actor->active && $actor->can('contratos_respaldo.crear')
            && $this->accesos->tieneAcceso($actor, $asignacion->unidadReceptora, now());
    }

    public function view(User $actor, ContratoRespaldo $contrato): bool
    {
        return $this->reviewAny($actor) || ($actor->active && $actor->can('contratos_respaldo.ver')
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
            && $contrato->tramite->estadoTramite?->codigo !== 'CANCELADA'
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
}
