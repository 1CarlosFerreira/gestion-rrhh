<?php

namespace App\Services\Ausencias;

use App\Enums\TipoResponsabilidad;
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

    /** Contexto efímero para evaluar bandejas sin repetir la lectura de autoridades por trámite. */
    public function contextoBandeja(): array
    {
        $unidades = UnidadOrganizacional::query()->get()->keyBy('id')->all();
        $responsables = UnidadResponsable::query()->with('persona.user')
            ->vigentesEn(now())->orderBy('id')->get()
            ->groupBy(fn (UnidadResponsable $responsable) => $responsable->unidad_organizacional_id.':'.$responsable->tipo->value)
            ->map(fn ($grupo) => $grupo->first())->all();

        return ['unidades' => $unidades, 'responsables' => $responsables];
    }

    public function resolver(TramiteAusencia $ausencia, ?array $contexto = null): ?UnidadResponsable
    {
        $unidad = $ausencia->unidadDotacion;
        $funcionario = $ausencia->funcionario;
        if ($unidad === null || ! $unidad->activo || $funcionario === null) {
            return null;
        }

        if ($responsable = $this->habilitadoEn($unidad, $funcionario->id, $contexto)) {
            return $responsable;
        }

        $ancestros = $contexto === null ? $this->estructura->ancestros($unidad)->reverse() : $this->ancestrosEnContexto($unidad, $contexto);
        foreach ($ancestros as $ancestro) {
            if ($contexto === null) {
                $ancestro = $ancestro->fresh();
            }
            if ($ancestro->activo && $ancestro->participa_en_aprobacion
                && ($responsable = $this->habilitadoEn($ancestro, $funcionario->id, $contexto))) {
                return $responsable;
            }
        }

        return null;
    }

    private function habilitadoEn(UnidadOrganizacional $unidad, int $funcionarioId, ?array $contexto = null): ?UnidadResponsable
    {
        $candidatos = $contexto === null
            ? [$this->responsabilidades->subroganteVigente($unidad, now()), $this->responsabilidades->titularVigente($unidad, now())]
            : [$contexto['responsables'][$unidad->id.':'.TipoResponsabilidad::SUBROGANTE->value] ?? null,
                $contexto['responsables'][$unidad->id.':'.TipoResponsabilidad::TITULAR->value] ?? null];
        foreach ($candidatos as $responsable) {
            if ($responsable !== null && $responsable->persona_id !== $funcionarioId
                && $responsable->habilitadoParaActuar(now(), true)
                && $responsable->persona->user?->can('ausencias.autorizar_jefatura')) {
                return $responsable;
            }
        }

        return null;
    }

    private function ancestrosEnContexto(UnidadOrganizacional $unidad, array $contexto): array
    {
        $ancestros = [];
        $visitados = [$unidad->id => true];
        $parentId = $unidad->parent_id;
        while ($parentId !== null) {
            if (isset($visitados[$parentId])) {
                throw new \LogicException('Se detectó un ciclo en la estructura organizacional.');
            }
            $visitados[$parentId] = true;
            $actual = $contexto['unidades'][$parentId] ?? null;
            if ($actual === null) {
                break;
            }
            $ancestros[] = $actual;
            $parentId = $actual->parent_id;
        }

        return $ancestros;
    }
}
