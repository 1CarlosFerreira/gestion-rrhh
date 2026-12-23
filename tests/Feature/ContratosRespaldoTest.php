<?php

namespace Tests\Feature;

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Actions\Tramites\TransicionarTramite;
use App\Models\CalidadContractual;
use App\Models\ContratoRespaldo;
use App\Models\EstadoTramite;
use App\Models\Estamento;
use App\Models\Persona;
use App\Models\Profesion;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAsignacion;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContratosRespaldoTest extends TestCase
{
    use RefreshDatabase;

    private User $solicitante;

    private User $gp;

    private UnidadOrganizacional $unidad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->firstOrFail();
        $this->solicitante = User::factory()->create(['active' => true]);
        $this->solicitante->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $this->solicitante->id,
            'unidad_organizacional_id' => $this->unidad->id, 'alcance' => 'SOLO_UNIDAD',
            'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $this->solicitante->id]);
        $this->gp = User::factory()->create(['active' => true]);
        $this->gp->assignRole('Gestión de Personas');
    }

    public function test_borrador_reserva_respaldo_y_bloquea_liberacion_ordinaria(): void
    {
        $asignacion = $this->asignacion();
        $accion = app(GestionarContratosRespaldo::class);
        $contrato = $accion->crear($this->solicitante, $asignacion);
        $this->assertSame('BORRADOR', $contrato->tramite->estadoTramite->codigo);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $asignacion->respaldo_id, 'asignacion_id' => $asignacion->id]);
        try {
            $accion->crear($this->solicitante, $asignacion);
            $this->fail('Se aceptó una segunda reserva.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('contratos_respaldo', 1);
        }
        try {
            app(GestionarSolicitudesRespaldo::class)->liberar($this->gp, $asignacion, 'Intento no autorizado');
            $this->fail('Se liberó la asignación reservada.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('respaldo_asignaciones_activas', ['asignacion_id' => $asignacion->id]);
        }
        $this->actingAs($this->solicitante)->get(route('contratos-respaldo.show', $contrato))->assertOk();
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('contratos-respaldo.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('contratos-respaldo.show', $contrato))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.tramites.index'))->assertDontSee($contrato->tramite->codigo);
        $this->actingAs($admin)->get(route('admin.tramites.index', ['buscar' => $contrato->tramite->codigo,
            'tipo' => $contrato->tramite->tipo_tramite_id]))
            ->assertViewHas('tramites', fn ($tramites) => $tramites->total() === 0);
        $this->actingAs($admin)->get(route('dashboard'))->assertDontSee($contrato->tramite->codigo);
        $this->actingAs($admin)->get(route('reemplazos.show', $contrato->tramite))->assertNotFound();
        $this->actingAs($admin)->get(route('reemplazos.adjuntos.download', [$contrato->tramite, 999]))->assertNotFound();
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Solicitante');
        $this->actingAs($ajeno)->get(route('contratos-respaldo.show', $contrato))->assertForbidden();
        $this->actingAs($this->gp)->get(route('contratos-respaldo.show', $contrato))->assertOk();
    }

    public function test_candidato_reservado_transiciones_correccion_y_cancelacion_controlada(): void
    {
        $asignacion = $this->asignacion();
        $accion = app(GestionarContratosRespaldo::class);
        $contrato = $accion->crear($this->solicitante, $asignacion);
        $candidato = Persona::query()->create(['rut' => '76000000-3', 'nombres' => 'Persona', 'apellido_paterno' => 'Ficticia', 'active' => true]);
        $datos = ['fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-08', 'cargo' => 'Profesional ficticio',
            'estamento_id' => Estamento::query()->where('activo', true)->value('id'),
            'calidad_contractual_id' => CalidadContractual::query()->where('activo', true)->value('id'),
            'jornada_horas' => 44, 'candidato_persona_id' => $candidato->id];
        $accion->guardar($contrato, $this->solicitante, $datos);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
        try {
            app(TransicionarTramite::class)->execute($contrato->tramite, 'ENVIAR', $this->solicitante);
            $this->fail('El motor aceptó transición directa.');
        } catch (AuthorizationException) {
            $this->assertSame('BORRADOR', $contrato->tramite->fresh()->estadoTramite->codigo);
        }
        $accion->transitar($contrato, $this->solicitante, 'ENVIAR');
        $this->actingAs($this->gp)->get(route('trabajo.tareas', ['proceso' => 'CONTRATO_RESPALDO']))->assertOk()->assertSee($contrato->tramite->codigo)->assertSee('Revisar contrato');
        $accion->transitar($contrato, $this->gp, 'DEVOLVER', 'Aclarar cargo');
        $this->actingAs($this->solicitante)->get(route('trabajo.tareas', ['proceso' => 'CONTRATO_RESPALDO']))->assertOk()->assertSee($contrato->tramite->codigo)->assertSee('Corregir contrato');
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
        $accion->guardar($contrato, $this->solicitante, [...$datos, 'cargo' => 'Cargo corregido']);
        $accion->transitar($contrato, $this->solicitante, 'REENVIAR');
        $accion->transitar($contrato, $this->gp, 'APROBAR', null, 12);
        $this->assertSame('APROBADA_PARA_DOCUMENTO', $contrato->tramite->fresh()->estadoTramite->codigo);
        $this->actingAs($this->gp)->get(route('trabajo.tareas', ['proceso' => 'CONTRATO_RESPALDO']))->assertOk()->assertSee($contrato->tramite->codigo)->assertSee('Gestionar documento');
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('trabajo.seguimiento', ['proceso' => 'CONTRATO_RESPALDO']))->assertOk()->assertDontSee($contrato->tramite->codigo);
        $this->assertSame(12, $contrato->fresh()->grado_eus);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $contrato->respaldo_id]);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
        $this->actingAs($this->gp)->get(route('contratos-respaldo.show', $contrato))
            ->assertOk()->assertSee('Período autorizado')->assertSee('Período contractual')
            ->assertSee('Aclarar cargo')->assertSee('CORREGIR_BORRADOR')
            ->assertSee('APROBAR')->assertSee('Cancelar contrato y conservar asignación')
            ->assertSee('Cancelar contrato y liberar también la asignación');
        $accion->cancelar($contrato, $this->gp, 'Necesidad terminada', true);
        $this->assertSame('CANCELADA', $contrato->tramite->fresh()->estadoTramite->codigo);
        $this->assertDatabaseCount('reservas_contrato_respaldo_activas', 0);
        $this->assertDatabaseCount('reservas_contrato_persona_activas', 0);
        $this->assertDatabaseCount('respaldo_asignaciones_activas', 0);
    }

    public function test_periodo_invalido_y_candidato_conflictivo_revierten_sin_escrituras_parciales(): void
    {
        $asignacion = $this->asignacion();
        $accion = app(GestionarContratosRespaldo::class);
        $contrato = $accion->crear($this->solicitante, $asignacion);
        $candidato = Persona::query()->create(['rut' => '76000000-3', 'nombres' => 'Persona', 'active' => true]);
        $datos = ['fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-08', 'cargo' => 'Cargo ficticio',
            'estamento_id' => Estamento::query()->where('activo', true)->value('id'),
            'calidad_contractual_id' => CalidadContractual::query()->where('activo', true)->value('id'),
            'jornada_horas' => 44, 'candidato_persona_id' => $candidato->id];
        try {
            $accion->guardar($contrato, $this->solicitante, [...$datos, 'fecha_hasta' => '2027-01-11']);
            $this->fail('Se aceptó un período fuera de cobertura.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('reservas_contrato_persona', 0);
            $this->assertNull($contrato->fresh()->fecha_desde);
        }
        $accion->guardar($contrato, $this->solicitante, $datos);
        $segunda = $accion->crear($this->solicitante, $this->otraAsignacion());
        try {
            $accion->guardar($segunda, $this->solicitante, $datos);
            $this->fail('Se aceptó una segunda reserva de candidato.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('reservas_contrato_persona_activas', 1);
            $this->assertNull($segunda->fresh()->candidato_persona_id);
            $this->assertSame('BORRADOR', $segunda->tramite->fresh()->estadoTramite->codigo);
        }
    }

    public function test_asignacion_a_unidad_de_origen_con_propuesta_crea_borrador_sin_reservar_candidato(): void
    {
        $origen = Persona::query()->create(['rut' => '72000000-3', 'nombres' => 'Origen ficticio', 'active' => true]);
        $candidato = Persona::query()->create(['rut' => '73000000-0', 'nombres' => 'Candidato ficticio', 'active' => true]);
        $tipoAusencia = TipoTramite::query()->where('codigo', 'AUSENCIA')->sole();
        $estadoAusencia = EstadoTramite::query()->where('tipo_tramite_id', $tipoAusencia->id)->where('codigo', 'APROBADA')->sole();
        $tramiteAusencia = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F4-AUS',
            'tipo_tramite_id' => $tipoAusencia->id, 'estado_tramite_id' => $estadoAusencia->id,
            'unidad_organizacional_id' => $this->unidad->id, 'created_by' => $this->solicitante->id]);
        $ausencia = TramiteAusencia::query()->create(['tramite_id' => $tramiteAusencia->id,
            'unidad_dotacion_id' => $this->unidad->id, 'funcionario_id' => $origen->id,
            'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10', 'modalidad_entrada' => 'ORDINARIA',
            'candidato_persona_id' => $candidato->id]);
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'DISPONIBLE')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F4-INT',
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'created_by' => $this->gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'INTERNO',
            'tramite_ausencia_id' => $ausencia->id]);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $origen->id,
            'unidad_origen_id' => $this->unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $this->gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);
        $asignacion = app(GestionarSolicitudesRespaldo::class)->asignar($this->gp, $respaldo->fresh(), null,
            $this->unidad->id, '2027-01-01', '2027-01-10', 'Asignación de origen');
        $contrato = ContratoRespaldo::query()->where('asignacion_id', $asignacion->id)->sole();
        $this->assertSame($candidato->rut, $contrato->candidato_propuesto_rut);
        $this->assertNull($contrato->candidato_persona_id);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['asignacion_id' => $asignacion->id]);
        $this->assertDatabaseCount('reservas_contrato_persona_activas', 0);
        $this->actingAs($this->solicitante)->get(route('solicitudes-respaldo.recibidas'))->assertOk()->assertSee('Continuar contratación')->assertSee(route('contratos-respaldo.show', $contrato))->assertDontSee('Iniciar contratación');
        $this->actingAs($this->solicitante)->get(route('trabajo.tareas', ['proceso' => 'CONTRATO_RESPALDO']))->assertOk()->assertSee($contrato->tramite->codigo)->assertDontSee($tramite->codigo);
    }

    public function test_persona_nueva_normaliza_rut_y_rechaza_duplicidad_sin_escrituras_parciales(): void
    {
        $asignacion = $this->asignacion();
        $accion = app(GestionarContratosRespaldo::class);
        $contrato = $accion->crear($this->solicitante, $asignacion);
        $datos = ['fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-08', 'cargo' => 'Cargo ficticio',
            'estamento_id' => Estamento::query()->where('activo', true)->value('id'),
            'calidad_contractual_id' => CalidadContractual::query()->where('activo', true)->value('id'),
            'jornada_horas' => 44, 'candidato_nuevo_rut' => '12.345.678-5',
            'candidato_nuevo_nombres' => 'Persona', 'candidato_nuevo_apellido_paterno' => 'Ficticia'];
        $accion->guardar($contrato, $this->solicitante, $datos);
        $this->assertSame('12345678-5', $contrato->fresh()->candidato->rut);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
        try {
            $accion->guardar($contrato, $this->solicitante, $datos);
            $this->fail('Se creó una segunda persona con el mismo RUT.');
        } catch (ValidationException) {
            $this->assertSame(1, Persona::query()->where('rut', '12345678-5')->count());
            $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
        }
    }

    public function test_http_guarda_candidato_nuevo_y_reserva(): void
    {
        $contrato = app(GestionarContratosRespaldo::class)->crear($this->solicitante, $this->asignacion());
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $contrato), $this->datosHttp([
            'candidato_nuevo_rut' => '12.345.678-5', 'candidato_nuevo_nombres' => 'Candidata',
            'candidato_nuevo_apellido_paterno' => 'Ficticia',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('12345678-5', $contrato->fresh()->candidato->rut);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
    }

    public function test_http_guarda_candidato_registrado_y_reserva(): void
    {
        $contrato = app(GestionarContratosRespaldo::class)->crear($this->solicitante, $this->asignacion());
        $persona = Persona::query()->create(['rut' => '6532697-3', 'nombres' => 'Candidata registrada', 'active' => true]);
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $contrato), $this->datosHttp([
            'candidato_persona_id' => $persona->id,
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($persona->id, $contrato->fresh()->candidato_persona_id);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
    }

    public function test_http_rechaza_dos_modalidades_y_preserva_reserva_vigente(): void
    {
        $contrato = app(GestionarContratosRespaldo::class)->crear($this->solicitante, $this->asignacion());
        $persona = Persona::query()->create(['rut' => '6532697-3', 'nombres' => 'Candidata registrada', 'active' => true]);
        $datos = $this->datosHttp(['candidato_persona_id' => $persona->id]);
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $contrato), $datos)->assertRedirect()->assertSessionHasNoErrors();
        $reservaActiva = DB::table('reservas_contrato_persona_activas')->where('contrato_id', $contrato->id)->value('reserva_id');
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $contrato), $this->datosHttp([
            'candidato_persona_id' => $persona->id, 'candidato_nuevo_rut' => '12.345.678-5',
            'candidato_nuevo_nombres' => 'Otra', 'candidato_nuevo_apellido_paterno' => 'Ficticia',
        ]))->assertSessionHasErrors(['candidato_persona_id', 'candidato_nuevo_rut']);
        $this->assertSame($persona->id, $contrato->fresh()->candidato_persona_id);
        $this->assertSame($reservaActiva, DB::table('reservas_contrato_persona_activas')->where('contrato_id', $contrato->id)->value('reserva_id'));
        $this->assertDatabaseCount('reservas_contrato_persona', 1);
    }

    public function test_http_guarda_borrador_sin_candidato_y_error_no_libera_reserva(): void
    {
        $contrato = app(GestionarContratosRespaldo::class)->crear($this->solicitante, $this->asignacion());
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $contrato), $this->datosHttp())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('reservas_contrato_persona_activas')->count());
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $contrato), $this->datosHttp([
            'fecha_hasta' => '2027-02-01',
        ]))->assertSessionHasErrors('fecha_desde');
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $contrato->respaldo_id]);
        $this->assertSame('2027-01-08', $contrato->fresh()->fecha_hasta->toDateString());
    }

    private function datosHttp(array $sobrescribir = []): array
    {
        return [...[
            'fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-08', 'cargo' => 'Cargo ficticio',
            'estamento_id' => Estamento::query()->where('activo', true)->value('id'),
            'calidad_contractual_id' => CalidadContractual::query()->where('activo', true)->value('id'),
            'jornada_horas' => 44,
        ], ...$sobrescribir];
    }

    public function test_http_acepta_profesion_general_del_catalogo_con_estamento_profesional(): void
    {
        $contrato = app(GestionarContratosRespaldo::class)->crear($this->solicitante, $this->asignacion());
        $profesional = Estamento::query()->where('nombre', 'Profesional')->firstOrFail();
        $ingeniero = Profesion::query()->where('codigo', 'INGENIERO_INFORMATICO')->firstOrFail();
        $this->assertNull($ingeniero->estamento_id);
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $contrato), $this->datosHttp([
            'estamento_id' => $profesional->id, 'profesion_id' => $ingeniero->id,
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($ingeniero->id, $contrato->fresh()->profesion_id);
    }

    public function test_http_rechaza_profesion_de_otro_estamento(): void
    {
        $contrato = app(GestionarContratosRespaldo::class)->crear($this->solicitante, $this->asignacion());
        $profesional = Estamento::query()->where('nombre', 'Profesional')->firstOrFail();
        $tecnico = Estamento::query()->where('nombre', 'Técnico')->firstOrFail();
        $incompatible = Profesion::query()->create(['estamento_id' => $tecnico->id, 'codigo' => 'QA_TECNICA',
            'nombre' => 'Profesión ficticia técnica', 'activo' => true]);
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $contrato), $this->datosHttp([
            'estamento_id' => $profesional->id, 'profesion_id' => $incompatible->id,
        ]))->assertSessionHasErrors('profesion_id');
        $this->assertNull($contrato->fresh()->profesion_id);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $contrato->respaldo_id]);
    }

    public function test_selector_dispone_de_profesiones_al_cambiar_estamento_y_el_servidor_valida_compatibilidad(): void
    {
        $contrato = app(GestionarContratosRespaldo::class)->crear($this->solicitante, $this->asignacion());
        $profesional = Estamento::query()->where('nombre', 'Profesional')->firstOrFail();
        $tecnico = Estamento::query()->where('nombre', 'Técnico')->firstOrFail();
        $contrato->update(['estamento_id' => $profesional->id]);
        $compatible = Profesion::query()->create(['estamento_id' => $profesional->id, 'codigo' => 'QA_PROFESIONAL',
            'nombre' => 'Profesión ficticia profesional', 'activo' => true]);
        $general = Profesion::query()->where('codigo', 'INGENIERO_INFORMATICO')->firstOrFail();
        $incompatible = Profesion::query()->create(['estamento_id' => $tecnico->id, 'codigo' => 'QA_TECNICA',
            'nombre' => 'Profesión ficticia técnica', 'activo' => true]);
        $response = $this->actingAs($this->solicitante)->get(route('contratos-respaldo.show', [
            'contrato' => $contrato, 'buscar_candidato' => '',
        ]));
        $response->assertOk()->assertSee('data-estamento="'.$profesional->id.'"', false)
            ->assertSee('data-estamento="'.$tecnico->id.'"', false)
            ->assertSee('value="'.$compatible->id.'"', false)
            ->assertSee('value="'.$general->id.'"', false)
            ->assertSee($general->nombre)
            ->assertSee($incompatible->nombre);
        $this->assertNull($general->estamento_id);
        $this->assertTrue(Profesion::query()->whereKey($general->id)->where(function ($query) use ($profesional): void {
            $query->whereNull('estamento_id')->orWhere('estamento_id', $profesional->id);
        })->exists());
        $this->assertDatabaseHas('profesiones', ['id' => $compatible->id]);
        $this->assertDatabaseHas('profesiones', ['id' => $incompatible->id]);
    }

    private function otraAsignacion(): RespaldoAsignacion
    {
        $origen = Persona::query()->create(['rut' => '71000000-6', 'nombres' => 'Otro origen secreto', 'active' => true]);
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'DISPONIBLE')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F4-002',
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'created_by' => $this->gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $origen->id,
            'unidad_origen_id' => $this->unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $this->gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);

        return app(GestionarSolicitudesRespaldo::class)->asignar($this->gp, $respaldo->fresh(), null, $this->unidad->id,
            '2027-01-01', '2027-01-10', 'Segunda asignación ficticia');
    }

    private function asignacion(): RespaldoAsignacion
    {
        $origen = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Origen secreto', 'active' => true]);
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'DISPONIBLE')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F4-001',
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'created_by' => $this->gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $origen->id,
            'unidad_origen_id' => $this->unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $this->gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);

        return app(GestionarSolicitudesRespaldo::class)->asignar($this->gp, $respaldo->fresh(), null, $this->unidad->id,
            '2027-01-01', '2027-01-10', 'Asignación ficticia');
    }
}
