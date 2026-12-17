<?php

namespace App\Policies;

use App\Models\SolicitudRespaldo;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Services\Accesos\AccesoOperativoService;

class SolicitudRespaldoPolicy
{
    public function __construct(private readonly AccesoOperativoService $accesos) {}

    public function create(User $actor, UnidadOrganizacional $unidad): bool
    {
        return $this->accesos->tienePermisoYAcceso($actor, 'solicitudes_respaldo.crear', $unidad, now());
    }

    public function viewAny(User $actor): bool
    {
        return $actor->active && ($actor->can('solicitudes_respaldo.ver') || $this->reviewAny($actor));
    }

    public function view(User $actor, SolicitudRespaldo $solicitud): bool
    {
        return $this->reviewAny($actor) || ($actor->active && $actor->can('solicitudes_respaldo.ver')
            && $this->accesos->tieneAcceso($actor, $solicitud->unidadSolicitante, now()));
    }

    public function update(User $actor, SolicitudRespaldo $solicitud): bool
    {
        return $this->view($actor, $solicitud) && $actor->can('solicitudes_respaldo.editar')
            && $solicitud->tramite->created_by === $actor->id
            && in_array($solicitud->tramite->estadoTramite?->codigo, ['BORRADOR', 'DEVUELTA_PARA_CORRECCION'], true);
    }

    public function send(User $actor, SolicitudRespaldo $solicitud): bool
    {
        return $this->update($actor, $solicitud) && $actor->can('solicitudes_respaldo.enviar');
    }

    public function cancel(User $actor, SolicitudRespaldo $solicitud): bool
    {
        return $this->view($actor, $solicitud) && $actor->can('solicitudes_respaldo.cancelar')
            && $solicitud->tramite->created_by === $actor->id;
    }

    public function reviewAny(User $actor): bool
    {
        return $actor->active && $actor->hasRole('Gestión de Personas') && $actor->can('solicitudes_respaldo.revisar');
    }

    public function decide(User $actor, SolicitudRespaldo $solicitud): bool
    {
        return $this->reviewAny($actor) && $actor->can('solicitudes_respaldo.decidir');
    }

    public function assign(User $actor): bool
    {
        return $this->reviewAny($actor) && $actor->can('solicitudes_respaldo.asignar');
    }

    public function assignDirect(User $actor): bool
    {
        return $this->assign($actor) && $actor->can('solicitudes_respaldo.asignar_directo');
    }

    public function release(User $actor): bool
    {
        return $this->reviewAny($actor) && $actor->can('solicitudes_respaldo.liberar');
    }

    public function viewReceived(User $actor, UnidadOrganizacional $unidad): bool
    {
        return $this->accesos->tienePermisoYAcceso($actor, 'solicitudes_respaldo.ver_recibidas', $unidad, now());
    }
}
