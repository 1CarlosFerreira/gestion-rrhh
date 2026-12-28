<?php

namespace Tests\Feature;

use App\Actions\Tramites\TransicionarTramite;
use App\Models\PersonaUnidadVinculo;
use App\Models\TransicionEstado;
use App\Models\User;
use App\Services\Dotacion\DotacionService;
use App\Services\Respaldos\ConflictosPeriodosTransitorios;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PreparaIncorporacionContrato;
use Tests\TestCase;

class IncorporacionContratoTest extends TestCase
{
    use PreparaIncorporacionContrato;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararIncorporacion();
    }

    private function ruta(string $accion): string
    {
        return route('contratos-respaldo.incorporacion.'.$accion, $this->contrato);
    }

    public function test_retraso_mantiene_reservas_y_confirma_tardiamente_sin_extender_fecha_final(): void
    {
        $datos = ['motivo' => 'Retraso ficticio', 'fecha_estimada' => '2027-01-04'];
        $detalle = route('contratos-respaldo.show', $this->contrato);
        $this->actingAs($this->jefatura)->get($detalle)->assertOk()->assertSee('Confirmar incorporación')
            ->assertDontSee('QA-F6-REF')->assertDontSee('Descargar PDF');
        $this->actingAs($this->jefatura)->post($this->ruta('retrasar'), $datos)->assertSessionHasNoErrors()->assertRedirect();
        $this->get($detalle)->assertOk()->assertSee('Retraso informado')->assertSee('04/01/2027')->assertSee($datos['motivo']);
        $this->post($this->ruta('retrasar'), $datos)->assertSessionHasErrors('motivo');
        $this->assertSame('FORMALIZADA', $this->contrato->tramite->fresh()->estadoTramite->codigo);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $this->contrato->id]);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $retraso = $this->contrato->tramite->historial()->where('action_code', 'INFORMAR_RETRASO')->sole();
        $this->assertSame('2027-01-04', $retraso->metadata['fecha_estimada']);
        $this->assertSame($datos['motivo'], $retraso->observation);

        $this->travelTo(now()->setDate(2027, 1, 12));
        $this->post($this->ruta('confirmar'), ['fecha_efectiva' => '2027-01-04', 'jornada_horas' => 1, 'persona_id' => $this->gp->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $contrato = $this->contrato->fresh();
        $this->assertSame('INCORPORADA', $contrato->tramite->estadoTramite->codigo);
        $this->get($detalle)->assertOk()->assertSee('Ingreso efectivo el 04/01/2027')->assertDontSee('Confirmar incorporación');
        $this->assertSame('2027-01-02', $contrato->fecha_desde->toDateString());
        $registro = $contrato->formalizacion->incorporacion;
        $this->assertSame('2027-01-04', $registro->fecha_efectiva->toDateString());
        $this->assertSame('2027-01-12', $registro->registrado_at->toDateString());
        $this->assertSame($this->jefatura->id, $registro->registrado_por);
        $vinculo = PersonaUnidadVinculo::query()->sole();
        $this->assertSame($vinculo->id, $registro->vinculo_id);
        $this->assertSame('2027-01-04', $vinculo->vigente_desde->toDateString());
        $this->assertSame('2027-01-08', $vinculo->vigente_hasta->toDateString());
        $this->assertSame($contrato->tramite_id, $vinculo->origen_tramite_id);
        $this->assertSame($contrato->candidato_persona_id, $vinculo->persona_id);
        $this->assertSame($contrato->unidad_receptora_id, $vinculo->unidad_organizacional_id);
        $this->assertSame($contrato->cargo, $vinculo->cargo_funcion);
        foreach (['estamento_id', 'profesion_id', 'calidad_contractual_id', 'jornada_horas', 'grado_eus'] as $campo) {
            $this->assertSame($contrato->$campo, $vinculo->$campo);
        }
        $this->assertDatabaseMissing('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
        $this->assertDatabaseHas('reservas_contrato_persona', ['contrato_id' => $contrato->id, 'liberado_por' => $this->jefatura->id]);
        $this->assertDatabaseCount('contrato_formalizaciones', 1);
        $this->post($this->ruta('confirmar'), ['fecha_efectiva' => '2027-01-04'])->assertForbidden();
        $this->post($this->ruta('no-presentacion'), ['motivo' => 'Duplicado', 'fecha_no_presentacion' => '2027-01-04'])->assertForbidden();
        $this->assertDatabaseCount('persona_unidad_vinculos', 1);
        $conflictos = app(ConflictosPeriodosTransitorios::class);
        $this->assertTrue($conflictos->reserva($vinculo->persona_id, '2027-01-08', '2027-01-09'));
        $this->assertFalse($conflictos->reserva($vinculo->persona_id, '2027-01-09', '2027-01-10'));
    }

    public function test_trayectoria_conserva_avisos_tras_confirmar_y_respeta_la_policy(): void
    {
        $this->actingAs($this->jefatura);
        foreach (['Primer aviso ficticio', 'Segundo aviso ficticio'] as $motivo) {
            $this->post($this->ruta('retrasar'), ['motivo' => $motivo, 'fecha_estimada' => '2027-01-05'])->assertSessionHasNoErrors();
            $this->travel(1)->seconds();
        }
        $this->travelTo(now()->setDate(2027, 1, 12));
        $this->post($this->ruta('confirmar'), ['fecha_efectiva' => '2027-01-04'])->assertSessionHasNoErrors();
        $url = route('admin.personas.trayectoria', $this->contrato->candidato_persona_id);
        $this->gp->givePermissionTo(['personas.ver', 'dotacion.ver', 'dotacion.ver_todas']);
        $this->actingAs($this->gp)->get($url)->assertOk()
            ->assertSeeInOrder(['Inicio contractual 02/01/2027', 'Fecha efectiva de incorporación 04/01/2027', 'Fecha y hora de confirmación',
                $this->jefatura->name, 'Vínculo en Dotación #', 'Fecha del aviso de retraso', 'Fecha estimada de incorporación 05/01/2027', 'Motivo del retraso Primer aviso ficticio', 'Segundo aviso ficticio',
                'Línea temporal de registros visibles', 'Incorporación confirmada', 'Incorporación efectiva', 'Retraso informado', 'Segundo aviso ficticio', 'Fecha estimada de incorporación 05/01/2027', 'Retraso informado', 'Contratación formalizada']);
        $lector = User::factory()->create(['active' => true]);
        $lector->givePermissionTo(['personas.ver', 'dotacion.ver', 'dotacion.ver_todas']);
        $this->actingAs($lector)->get($url)->assertOk()->assertDontSee('Primer aviso ficticio')
            ->assertDontSee('Retraso informado')->assertDontSee($this->contrato->tramite->codigo);
    }

    public function test_no_presentacion_preserva_consumo_y_reserva_de_persona(): void
    {
        $datos = ['motivo' => 'Sin ingreso efectivo', 'fecha_no_presentacion' => '2027-01-03'];
        $this->actingAs($this->jefatura)->post($this->ruta('no-presentacion'), $datos)->assertSessionHasNoErrors()->assertRedirect();
        $contrato = $this->contrato->fresh();
        $this->assertSame('NO_PRESENTACION', $contrato->tramite->estadoTramite->codigo);
        $this->get(route('contratos-respaldo.show', $contrato))->assertOk()
            ->assertSee('No presentación el 03/01/2027')->assertSee($datos['motivo'])->assertDontSee('Confirmar incorporación');
        $this->assertDatabaseHas('contrato_incorporaciones', [
            'formalizacion_id' => $contrato->formalizacion->id, 'registrado_por' => $this->jefatura->id,
            'motivo' => $datos['motivo'], 'vinculo_id' => null,
        ]);
        $this->assertSame($datos['fecha_no_presentacion'], $contrato->formalizacion->incorporacion->fecha_no_presentacion->toDateString());
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
        $this->assertDatabaseHas('reservas_contrato_persona', ['contrato_id' => $contrato->id, 'liberado_at' => null]);
        $this->assertDatabaseHas('contrato_formalizaciones', ['respaldo_id' => $contrato->respaldo_id]);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $this->post($this->ruta('confirmar'), ['fecha_efectiva' => '2027-01-02'])->assertForbidden();
        $this->post($this->ruta('retrasar'), ['motivo' => 'Otro'])->assertForbidden();
    }

    public function test_rechaza_actor_incompetente_fechas_invalidas_y_salto_de_guard(): void
    {
        $this->solicitante->assignRole('Jefatura');
        foreach ([$this->gp, $this->solicitante] as $actor) {
            foreach (['confirmar', 'retrasar', 'no-presentacion'] as $accion) {
                $this->actingAs($actor)->post($this->ruta($accion))->assertForbidden();
            }
        }
        $this->actingAs($this->jefatura);
        foreach (['2027-01-01', '2027-01-04', '2027-01-09', '2027-02-31'] as $fecha) {
            $this->post($this->ruta('confirmar'), ['fecha_efectiva' => $fecha])->assertSessionHasErrors('fecha_efectiva');
        }
        $this->post($this->ruta('retrasar'), ['motivo' => 'Demora', 'fecha_estimada' => '2027-01-09'])->assertSessionHasErrors('fecha_estimada');
        $this->post($this->ruta('no-presentacion'), ['fecha_no_presentacion' => '2027-01-04'])->assertSessionHasErrors(['motivo', 'fecha_no_presentacion']);
        $this->assertDatabaseCount('contrato_incorporaciones', 0);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $this->expectException(AuthorizationException::class);
        app(TransicionarTramite::class)->execute($this->contrato->tramite, 'CONFIRMAR_INCORPORACION', $this->jefatura);
    }

    public function test_solapamiento_y_fallo_de_transicion_preservan_reserva_y_no_generan_alta_parcial(): void
    {
        $contrato = $this->contrato;
        $this->actingAs($this->jefatura);
        TransicionEstado::query()->where('tipo_tramite_id', $contrato->tramite->tipo_tramite_id)
            ->where('codigo_accion', 'CONFIRMAR_INCORPORACION')->update(['activo' => false]);
        $this->post($this->ruta('confirmar'), ['fecha_efectiva' => '2027-01-02'])->assertSessionHasErrors('action_code');
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $this->assertDatabaseCount('contrato_incorporaciones', 0);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);

        TransicionEstado::query()->where('tipo_tramite_id', $contrato->tramite->tipo_tramite_id)
            ->where('codigo_accion', 'CONFIRMAR_INCORPORACION')->update(['activo' => true]);
        app(DotacionService::class)->crear([
            'persona_id' => $contrato->candidato_persona_id, 'unidad_organizacional_id' => $contrato->unidad_receptora_id,
            'vigente_desde' => '2027-01-08', 'cargo_funcion' => mb_strtoupper($contrato->cargo),
            'estamento_id' => $contrato->estamento_id, 'calidad_contractual_id' => $contrato->calidad_contractual_id, 'origen' => 'MANUAL',
        ], $this->gp);
        $this->post($this->ruta('confirmar'), ['fecha_efectiva' => '2027-01-02'])->assertSessionHasErrors('vigente_desde');
        $this->assertDatabaseCount('persona_unidad_vinculos', 1);
        $this->assertDatabaseCount('contrato_incorporaciones', 0);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
    }
}
