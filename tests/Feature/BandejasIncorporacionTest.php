<?php

namespace Tests\Feature;

use App\Enums\TipoResponsabilidad;
use App\Models\Persona;
use App\Models\UnidadResponsable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PreparaIncorporacionContrato;
use Tests\TestCase;

class BandejasIncorporacionTest extends TestCase
{
    use PreparaIncorporacionContrato;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararIncorporacion();
    }

    public function test_tarea_sigue_a_jefatura_vigente_y_la_no_presentacion_pasa_a_gp_sin_liberacion(): void
    {
        $codigo = $this->contrato->tramite->codigo;
        $url = route('trabajo.tareas', ['proceso' => 'CONTRATO_RESPALDO']);
        $this->actingAs($this->jefatura)->get($url)->assertOk()->assertSee($codigo)->assertSee('Pendiente de incorporación')->assertDontSee('QA-F6-REF');
        $this->get(route('dashboard'))->assertOk()->assertSee($codigo);
        $this->get(route('contratos-respaldo.index'))->assertOk()->assertSee($codigo);
        $this->actingAs($this->gp)->get($url)->assertOk()->assertDontSee($codigo);
        $this->get(route('respaldos.index', ['estado' => 'CONSUMIDO']))->assertOk()->assertSee('Respaldo consumido');
        $this->get(route('respaldos.index', ['estado' => 'DISPONIBLE']))->assertOk()->assertDontSee('QA-F6-001');
        $this->get(route('respaldos.show', $this->contrato->respaldo->tramite))->assertOk()->assertSee('Respaldo consumido')->assertDontSee('Reserva contractual activa');

        $subrogante = User::factory()->create(['active' => true]);
        $subrogante->assignRole('Jefatura');
        $persona = Persona::query()->create(['rut' => '95000000-0', 'nombres' => 'Subrogancia ficticia', 'active' => true]);
        $subrogante->update(['persona_id' => $persona->id]);
        UnidadResponsable::query()->create([
            'unidad_organizacional_id' => $this->unidad->id, 'persona_id' => $persona->id,
            'tipo' => TipoResponsabilidad::SUBROGANTE, 'puede_aprobar' => true,
            'vigente_desde' => today()->subDay(), 'created_by' => $this->gp->id,
        ]);
        $this->actingAs($this->jefatura)->get($url)->assertOk()->assertDontSee($codigo);
        $this->get(route('contratos-respaldo.index'))->assertOk()->assertDontSee($codigo);
        $this->actingAs($subrogante)->get($url)->assertOk()->assertSee($codigo);
        $this->post(route('contratos-respaldo.incorporacion.no-presentacion', $this->contrato), [
            'motivo' => 'Ficticio', 'fecha_no_presentacion' => '2027-01-03',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get($url)->assertOk()->assertDontSee($codigo);
        $this->get(route('trabajo.seguimiento'))->assertOk()->assertSee($codigo)->assertSee('No presentación informada');
        $this->actingAs($this->gp)->get($url)->assertOk()->assertSee($codigo)->assertSee('Revisar no presentación');
    }

    public function test_confirmacion_cierra_tarea_y_actualiza_trayectoria_dotacion_y_expediente(): void
    {
        $codigo = $this->contrato->tramite->codigo;
        $this->actingAs($this->jefatura)->post(route('contratos-respaldo.incorporacion.confirmar', $this->contrato), [
            'fecha_efectiva' => '2027-01-03',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('trabajo.tareas'))->assertOk()->assertDontSee($codigo);
        $this->get(route('trabajo.seguimiento'))->assertOk()->assertSee($codigo)->assertSee('Incorporación confirmada');
        $this->gp->givePermissionTo(['personas.ver', 'dotacion.ver', 'dotacion.ver_todas']);
        $this->actingAs($this->gp)->get(route('admin.personas.trayectoria', $this->contrato->candidato))
            ->assertOk()->assertSee('Inicio efectivo 03/01/2027')->assertSee('Contratación formalizada')
            ->assertDontSee('Formalización definitiva pendiente')->assertDontSee('No constituye dotación');
        $this->get(route('admin.dotacion.index'))->assertOk()->assertSee(route('contratos-respaldo.show', $this->contrato), false);
    }
}
