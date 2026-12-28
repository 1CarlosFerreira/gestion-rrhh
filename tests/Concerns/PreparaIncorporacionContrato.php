<?php

namespace Tests\Concerns;

use App\Enums\TipoResponsabilidad;
use App\Models\Persona;
use App\Models\UnidadResponsable;
use App\Models\User;

trait PreparaIncorporacionContrato
{
    use PreparaContratoFormalizable;

    protected User $jefatura;

    protected function prepararIncorporacion(): void
    {
        $this->travelTo(now()->setDate(2027, 1, 3)->setTime(10, 0));
        $this->prepararContratoFormalizable();
        $this->formalizarContrato();
        $this->jefatura = User::factory()->create(['active' => true]);
        $this->jefatura->assignRole('Jefatura');
        $persona = Persona::query()->create(['rut' => '90000000-0', 'nombres' => 'Jefatura ficticia', 'active' => true]);
        $this->jefatura->update(['persona_id' => $persona->id]);
        UnidadResponsable::query()->create([
            'unidad_organizacional_id' => $this->unidad->id, 'persona_id' => $persona->id,
            'tipo' => TipoResponsabilidad::TITULAR, 'puede_aprobar' => true,
            'vigente_desde' => today()->subYear(), 'created_by' => $this->gp->id,
        ]);
    }
}
