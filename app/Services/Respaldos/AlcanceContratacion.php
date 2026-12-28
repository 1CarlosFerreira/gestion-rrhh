<?php

namespace App\Services\Respaldos;

use App\Enums\TipoResponsabilidad;
use App\Models\UnidadResponsable;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AlcanceContratacion
{
    public function unidadesJefatura(User $actor): Collection
    {
        if (! $actor->active || ! $actor->persona_id || ! $actor->hasRole('Jefatura') || ! $actor->can('contratos_respaldo.incorporar')) {
            return collect();
        }

        // El titular solo actúa cuando no existe una subrogancia vigente.
        return UnidadResponsable::query()->vigentesEn(today())->where('persona_id', $actor->persona_id)
            ->whereHas('unidad', fn (Builder $u) => $u->where('activo', true))
            ->where(fn (Builder $r) => $r->where('tipo', TipoResponsabilidad::SUBROGANTE)
                ->orWhereDoesntHave('unidad.responsables', fn (Builder $otro) => $otro
                    ->vigentesEn(today())->where('tipo', TipoResponsabilidad::SUBROGANTE)))
            ->pluck('unidad_organizacional_id');
    }

    public function deJefatura(Builder $query, User $actor, Collection $unidades, bool $tareas): void
    {
        $query->whereIn('unidad_receptora_id', $unidades)
            ->where('candidato_persona_id', '!=', $actor->persona_id)
            ->whereHas('tramite.estadoTramite', fn (Builder $e) => $e
                ->whereIn('codigo', $tareas ? ['FORMALIZADA'] : ['FORMALIZADA', 'NO_PRESENTACION', 'INCORPORADA']));
    }
}
