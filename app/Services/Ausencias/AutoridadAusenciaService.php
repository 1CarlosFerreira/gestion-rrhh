<?php

namespace App\Services\Ausencias;

use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Models\UnidadResponsable;
use App\Services\EstructuraOrganizacionalService;
use App\Services\Responsabilidades\ResponsabilidadInstitucionalService;

class AutoridadAusenciaService
{
    public function __construct(
        private readonly ResponsabilidadInstitucionalService $responsabilidades,
        private readonly EstructuraOrganizacionalService $estructura,
    ) {}

    public function resolver(TramiteAusencia $ausencia): ?UnidadResponsable
    {
        $unidad = $ausencia->unidadDotacion;
        $funcionario = $ausencia->funcionario;
        if ($unidad === null || ! $unidad->activo || $funcionario === null) {
            return null;
        }

        if ($responsable = $this->habilitadoEn($unidad, $funcionario->id)) {
            return $responsable;
        }

        foreach ($this->estructura->ancestros($unidad)->reverse() as $ancestro) {
            $ancestro = $ancestro->fresh();
            if ($ancestro->activo && $ancestro->participa_en_aprobacion
                && ($responsable = $this->habilitadoEn($ancestro, $funcionario->id))) {
                return $responsable;
            }
        }

        return null;
    }

    private function habilitadoEn(UnidadOrganizacional $unidad, int $funcionarioId): ?UnidadResponsable
    {
        foreach ([$this->responsabilidades->subroganteVigente($unidad, now()), $this->responsabilidades->titularVigente($unidad, now())] as $responsable) {
            if ($responsable !== null && $responsable->persona_id !== $funcionarioId
                && $responsable->habilitadoParaActuar(now(), true)
                && $responsable->persona->user?->can('ausencias.autorizar_jefatura')) {
                return $responsable;
            }
        }

        return null;
    }
}
