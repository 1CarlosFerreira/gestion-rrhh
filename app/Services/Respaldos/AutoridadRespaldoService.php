<?php

namespace App\Services\Respaldos;

use App\Models\UnidadOrganizacional;
use App\Models\UnidadResponsable;
use App\Services\Responsabilidades\ResponsabilidadInstitucionalService;

class AutoridadRespaldoService
{
    public function __construct(private readonly ResponsabilidadInstitucionalService $responsabilidades) {}

    public function resolver(): ?UnidadResponsable
    {
        $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->where('activo', true)->first();
        if ($unidad === null) {
            return null;
        }

        foreach ([$this->responsabilidades->subroganteVigente($unidad, now()), $this->responsabilidades->titularVigente($unidad, now())] as $responsable) {
            if ($responsable?->habilitadoParaActuar(now(), true)
                && $responsable->persona->user?->can('respaldos.autorizar_externo')) {
                return $responsable;
            }
        }

        return null;
    }
}
