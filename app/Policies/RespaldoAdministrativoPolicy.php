<?php

namespace App\Policies;

use App\Models\RespaldoAdministrativo;
use App\Models\User;
use App\Services\Respaldos\AutoridadRespaldoService;

class RespaldoAdministrativoPolicy
{
    public function __construct(private readonly AutoridadRespaldoService $autoridad) {}

    public function viewAny(User $user): bool
    {
        return $user->active && $user->can('respaldos.ver');
    }

    public function view(User $user, RespaldoAdministrativo $respaldo): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->active && $user->can('respaldos.registrar');
    }

    public function correct(User $user, RespaldoAdministrativo $respaldo): bool
    {
        return $this->view($user, $respaldo) && $user->can('respaldos.corregir')
            && $respaldo->tramite->estadoTramite?->codigo === 'DISPONIBLE';
    }

    public function decide(User $user, RespaldoAdministrativo $respaldo): bool
    {
        $autoridad = $this->autoridad->resolver();

        return $this->view($user, $respaldo)
            && $user->can('respaldos.autorizar_externo')
            && $autoridad?->persona?->user?->id === $user->id;
    }

    public function history(User $user, RespaldoAdministrativo $respaldo): bool
    {
        return $this->view($user, $respaldo) && $user->can('respaldos.ver_historial');
    }

    public function documents(User $user, RespaldoAdministrativo $respaldo): bool
    {
        return $this->view($user, $respaldo) && $user->can('respaldos.ver_adjuntos');
    }
}
