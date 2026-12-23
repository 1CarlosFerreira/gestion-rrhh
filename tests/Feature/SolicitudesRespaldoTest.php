<?php

namespace Tests\Feature;

use App\Actions\Respaldos\AdministrarRespaldo;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Actions\Tramites\TransicionarTramite;
use App\Models\ContratoRespaldo;
use App\Models\EstadoTramite;
use App\Models\Persona;
use App\Models\RespaldoAdministrativo;
use App\Models\SolicitudRespaldo;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Models\UnidadResponsable;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SolicitudesRespaldoTest extends TestCase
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

    public function test_precarga_de_ausencia_respeta_alcance_y_no_crea_solicitud(): void
    {
        $tipo = TipoTramite::query()->where('codigo', 'AUSENCIA')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'APROBADA')->sole();
        $persona = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Origen ficticio', 'active' => true]);
        $otra = UnidadOrganizacional::query()->whereKeyNot($this->unidad->id)->where('activo', true)->firstOrFail();
        foreach ([$this->unidad, $otra] as $indice => $unidad) {
            $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-UX04-'.$indice,
                'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
                'unidad_organizacional_id' => $unidad->id, 'created_by' => $this->solicitante->id]);
            $ausencia = TramiteAusencia::query()->create(['tramite_id' => $tramite->id, 'unidad_dotacion_id' => $unidad->id,
                'funcionario_id' => $persona->id, 'fecha_desde' => '2027-02-15', 'fecha_hasta' => '2027-02-19', 'modalidad_entrada' => 'ORDINARIA']);
            $respuesta = $this->actingAs($this->solicitante)->get(route('solicitudes-respaldo.create', ['ausencia' => $ausencia->id]))->assertOk();
            if ($indice === 0) {
                $respuesta->assertViewHas('ausenciaInicial', fn ($item) => $item->is($ausencia))->assertSee('2027-02-15');
            } else {
                $respuesta->assertViewHas('ausenciaInicial', null)->assertDontSee('QA-UX04-1')->assertDontSee('2027-02-15');
            }
        }
        $this->assertDatabaseCount('solicitudes_respaldo', 0);
    }

    public function test_solicitud_envio_devolucion_correccion_y_rechazo_con_guard(): void
    {
        $accion = app(GestionarSolicitudesRespaldo::class);
        $solicitud = $accion->crear($this->solicitante, $this->datos());
        $this->assertSame('BORRADOR', $solicitud->tramite->estadoTramite->codigo);
        try {
            app(TransicionarTramite::class)->execute($solicitud->tramite, 'ENVIAR', $this->solicitante);
            $this->fail('La transición directa no fue bloqueada.');
        } catch (AuthorizationException) {
            $this->assertSame('BORRADOR', $solicitud->tramite->fresh()->estadoTramite->codigo);
        }
        $accion->transitar($solicitud, $this->solicitante, 'ENVIAR');
        $this->assertSame('ENVIADA_GESTION_PERSONAS', $solicitud->tramite->fresh()->estadoTramite->codigo);
        $this->actingAs($this->gp)->get(route('trabajo.tareas', ['proceso' => 'SOLICITUD_RESPALDO']))->assertOk()->assertSee($solicitud->tramite->codigo);
        $accion->transitar($solicitud, $this->gp, 'DEVOLVER', 'Aclarar necesidad ficticia');
        $this->assertSame('DEVUELTA_PARA_CORRECCION', $solicitud->tramite->fresh()->estadoTramite->codigo);
        $this->actingAs($this->solicitante)->get(route('trabajo.tareas', ['proceso' => 'SOLICITUD_RESPALDO']))->assertOk()->assertSee($solicitud->tramite->codigo)->assertSee(route('solicitudes-respaldo.edit', $solicitud));
        $accion->actualizar($solicitud, $this->solicitante, [...$this->datos(), 'justificacion' => 'Justificación corregida']);
        $accion->transitar($solicitud, $this->solicitante, 'REENVIAR');
        $accion->transitar($solicitud, $this->gp, 'RECHAZAR', 'Necesidad no acreditada');
        $this->assertSame('RECHAZADA', $solicitud->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame(4, $solicitud->tramite->historial()->count());
    }

    public function test_atencion_parcial_total_liberacion_y_asignacion_directa(): void
    {
        $accion = app(GestionarSolicitudesRespaldo::class);
        $solicitud = $accion->crear($this->solicitante, $this->datos());
        $accion->transitar($solicitud, $this->solicitante, 'ENVIAR');
        $primero = $this->respaldo(1);
        $segundo = $this->respaldo(2);
        $asignacion = $accion->asignar($this->gp, $primero, $solicitud, $this->unidad->id, '2027-01-01', '2027-01-10', 'Cobertura ficticia');
        $this->assertSame(1, $solicitud->saldoPendiente());
        $this->assertSame('ENVIADA_GESTION_PERSONAS', $solicitud->tramite->fresh()->estadoTramite->codigo);
        try {
            $accion->asignar($this->gp, $primero, null, $this->unidad->id, '2027-01-01', '2027-01-10', 'Duplicado ficticio');
            $this->fail('Se duplicó un respaldo activo.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('respaldo_asignaciones', 1);
        }
        $accion->asignar($this->gp, $segundo, $solicitud, $this->unidad->id, '2027-01-01', '2027-01-10', 'Completar cobertura');
        $this->assertSame(0, $solicitud->saldoPendiente());
        $this->assertSame('ATENDIDA', $solicitud->tramite->fresh()->estadoTramite->codigo);
        $accion->liberar($this->gp, $asignacion, 'Revisión de necesidad');
        $this->assertSame(1, $solicitud->saldoPendiente());
        $this->assertSame('ENVIADA_GESTION_PERSONAS', $solicitud->tramite->fresh()->estadoTramite->codigo);
        $this->assertDatabaseCount('respaldo_asignaciones', 2);
        $this->assertDatabaseCount('respaldo_asignaciones_activas', 1);
        $directa = $accion->asignar($this->gp, $primero, null, $this->unidad->id, '2027-01-01', '2027-01-10', 'Asignación directa');
        $this->assertDatabaseCount('respaldo_asignaciones', 3);
        $this->assertDatabaseCount('respaldo_asignaciones_activas', 2);
        $this->actingAs($this->gp)->get(route('solicitudes-respaldo.recibidas'))->assertOk()->assertSee($primero->tramite->codigo)->assertSee('Liberar');
        $this->actingAs($this->gp)->post(route('solicitudes-respaldo.release', $directa), ['motivo' => 'Fin de necesidad ficticia'])->assertRedirect();
        $this->assertDatabaseCount('respaldo_asignaciones_activas', 1);
    }

    public function test_respaldo_parcialmente_asignado_permite_continuar_contratacion_sin_duplicar(): void
    {
        $accion = app(GestionarSolicitudesRespaldo::class);
        $solicitud = $accion->crear($this->solicitante, $this->datos());
        $accion->transitar($solicitud, $this->solicitante, 'ENVIAR');
        $respaldo = $this->respaldo(1);
        $unidadOrigen = UnidadOrganizacional::query()->whereKeyNot($this->unidad->id)->where('activo', true)->firstOrFail();
        $respaldo->tramite->update(['unidad_organizacional_id' => $unidadOrigen->id]);
        $asignacion = $accion->asignar($this->gp, $respaldo, $solicitud, $this->unidad->id, '2027-01-01', '2027-01-10', 'Cobertura parcial ficticia');
        $codigo = $respaldo->tramite->codigo;
        $iniciar = route('contratos-respaldo.index', ['asignacion' => $asignacion->id]);
        $this->assertSame(1, $solicitud->saldoPendiente());
        $this->assertDatabaseCount('contratos_respaldo', 0);
        foreach ([route('solicitudes-respaldo.recibidas'), route('solicitudes-respaldo.show', $solicitud), route('trabajo.tareas', ['proceso' => 'CONTRATO_RESPALDO', 'unidad' => $this->unidad->id]), route('dashboard')] as $url) {
            $this->actingAs($this->solicitante)->get($url)->assertOk()->assertSee($codigo)->assertSee('Iniciar contratación')->assertSee($iniciar, false)->assertDontSee('Origen Secreto');
        }
        $this->actingAs($this->solicitante)->get($iniciar)->assertOk()->assertSee($codigo)->assertSee('Crear borrador');
        $this->actingAs($this->solicitante)->get(route('trabajo.tareas'))->assertOk()
            ->assertViewHas('unidades', fn ($unidades) => $unidades->pluck('id')->all() === [$this->unidad->id]);
        $this->actingAs($this->solicitante)->get(route('trabajo.tareas', ['unidad' => $unidadOrigen->id]))->assertOk()->assertDontSee($codigo);
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Solicitante');
        $this->actingAs($ajeno)->get(route('trabajo.tareas'))->assertOk()->assertDontSee($codigo);
        $this->actingAs($ajeno)->get($iniciar)->assertOk()->assertDontSee($codigo);
        $this->actingAs($ajeno)->post(route('contratos-respaldo.store'), ['asignacion_id' => $asignacion->id])->assertForbidden();
        $this->actingAs($this->solicitante)->post(route('contratos-respaldo.store'), ['asignacion_id' => $asignacion->id])->assertRedirect();
        $contrato = ContratoRespaldo::query()->where('asignacion_id', $asignacion->id)->sole();
        $this->actingAs($this->solicitante)->get(route('solicitudes-respaldo.recibidas'))->assertOk()->assertSee('Continuar contratación')->assertSee(route('contratos-respaldo.show', $contrato))->assertDontSee('Iniciar contratación');
        $this->actingAs($this->solicitante)->get(route('trabajo.tareas', ['proceso' => 'CONTRATO_RESPALDO']))->assertOk()->assertSee($contrato->tramite->codigo)->assertDontSee($codigo)->assertSee('Continuar contratación');
        $this->actingAs($this->solicitante)->get($iniciar)->assertOk()->assertSee($contrato->tramite->codigo)->assertDontSee('Crear borrador');
        $this->actingAs($this->solicitante)->post(route('contratos-respaldo.store'), ['asignacion_id' => $asignacion->id])->assertSessionHasErrors();
        $this->assertDatabaseCount('contratos_respaldo', 1);
        $this->assertDatabaseCount('reservas_contrato_respaldo_activas', 1);
        $this->assertDatabaseCount('respaldo_asignaciones_activas', 1);
        $this->assertSame(1, $solicitud->saldoPendiente());
    }

    public function test_periodo_insuficiente_no_cubre_una_unidad_de_cantidad(): void
    {
        $accion = app(GestionarSolicitudesRespaldo::class);
        $solicitud = $accion->crear($this->solicitante, $this->datos());
        $accion->transitar($solicitud, $this->solicitante, 'ENVIAR');
        $respaldo = $this->respaldo(1);
        $this->expectException(ValidationException::class);
        try {
            $accion->asignar($this->gp, $respaldo, $solicitud, $this->unidad->id, '2027-01-01', '2027-01-05', 'Cobertura corta');
        } finally {
            $this->assertSame(2, $solicitud->saldoPendiente());
            $this->assertDatabaseCount('respaldo_asignaciones', 0);
        }
    }

    public function test_privacidad_de_unidad_y_administrador_tecnico(): void
    {
        $accion = app(GestionarSolicitudesRespaldo::class);
        $solicitud = $accion->crear($this->solicitante, $this->datos());
        $accion->transitar($solicitud, $this->solicitante, 'ENVIAR');
        $asignacion = $accion->asignar($this->gp, $this->respaldo(1), $solicitud, $this->unidad->id, '2027-01-01', '2027-01-10', 'Cobertura');
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('solicitudes-respaldo.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('solicitudes-respaldo.show', $solicitud))->assertForbidden();
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Solicitante');
        $this->actingAs($ajeno)->get(route('solicitudes-respaldo.show', $solicitud))->assertForbidden();
        $this->actingAs($this->solicitante)->get(route('solicitudes-respaldo.recibidas'))
            ->assertOk()->assertSee($asignacion->respaldo->tramite->codigo)->assertDontSee('Origen Secreto');
        $this->actingAs($this->solicitante)->get(route('solicitudes-respaldo.index'))->assertOk()->assertSee($solicitud->tramite->codigo);
        $this->actingAs($this->solicitante)->get(route('solicitudes-respaldo.show', $solicitud))->assertOk()
            ->assertSee($asignacion->respaldo->tramite->codigo)->assertDontSee('Origen Secreto');
        $this->actingAs($this->gp)->get(route('solicitudes-respaldo.direct'))->assertOk();
    }

    public function test_solicitud_no_aparece_en_consultas_genericas_ni_se_abre_con_permisos_genericos(): void
    {
        $solicitud = app(GestionarSolicitudesRespaldo::class)->crear($this->solicitante, $this->datos());
        $codigo = $solicitud->tramite->codigo;
        $tipo = $solicitud->tramite->tipo_tramite_id;
        $estado = $solicitud->tramite->estado_tramite_id;
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');

        foreach ([$admin, $this->gp] as $usuario) {
            $this->actingAs($usuario)->get(route('admin.tramites.index'))->assertOk()->assertDontSee($codigo);
            $this->actingAs($usuario)->get(route('admin.tramites.index', ['buscar' => $codigo, 'tipo' => $tipo, 'estado' => $estado]))
                ->assertOk()->assertViewHas('tramites', fn ($tramites) => $tramites->total() === 0)
                ->assertDontSee('Solicitud de Respaldo');
            $dashboard = $this->actingAs($usuario)->get(route('dashboard'))->assertOk();
            $usuario->is($admin) ? $dashboard->assertDontSee($codigo) : $dashboard->assertSee($codigo);
            $this->assertFalse($usuario->can('view', $solicitud->tramite));
            $this->actingAs($usuario)->get(route('reemplazos.show', $solicitud->tramite))->assertNotFound();
        }

        $this->actingAs($this->solicitante)->get(route('dashboard'))->assertOk()->assertSee($codigo);
        $this->actingAs($this->solicitante)->get(route('solicitudes-respaldo.show', $solicitud))->assertOk()->assertSee($codigo);
        $this->actingAs($this->gp)->get(route('solicitudes-respaldo.show', $solicitud))->assertOk()->assertSee($codigo);
    }

    public function test_formulario_y_envio_http_rechazan_unidad_fuera_del_alcance(): void
    {
        $otra = UnidadOrganizacional::query()->where('id', '!=', $this->unidad->id)->where('activo', true)->firstOrFail();
        $this->actingAs($this->solicitante)->get(route('solicitudes-respaldo.create'))->assertOk();
        $this->actingAs($this->solicitante)->post(route('solicitudes-respaldo.store'), [
            ...$this->datos(), 'unidad_receptora_id' => $otra->id,
        ])->assertSessionHasErrors('unidad_receptora_id');
        $this->assertDatabaseCount('solicitudes_respaldo', 0);
        $this->actingAs($this->solicitante)->post(route('solicitudes-respaldo.store'), $this->datos())->assertRedirect();
        $solicitud = SolicitudRespaldo::query()->sole();
        $this->actingAs($this->solicitante)->post(route('solicitudes-respaldo.send', $solicitud))->assertRedirect();
        $this->assertSame('ENVIADA_GESTION_PERSONAS', $solicitud->tramite->fresh()->estadoTramite->codigo);
    }

    public function test_asignacion_activa_impide_aprobar_correccion_externa_sin_perder_propuesta(): void
    {
        Storage::fake('private');
        $accion = app(GestionarSolicitudesRespaldo::class);
        $respaldo = $this->respaldo(1);
        $versionOriginal = $respaldo->version_vigente_id;
        $accion->asignar($this->gp, $respaldo, null, $this->unidad->id, '2027-01-01', '2027-01-10', 'Cobertura ficticia');
        $version = $respaldo->vigente;
        app(AdministrarRespaldo::class)->proponerCorreccion($respaldo, $this->gp, [
            'funcionario_origen_id' => $version->funcionario_origen_id, 'unidad_origen_id' => $this->unidad->id,
            'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-09',
            'referencia_acto' => 'RECT-F3', 'emisor_acto' => 'Unidad ficticia', 'fecha_acto' => '2026-12-01',
            'fundamento' => 'Rectificación ficticia', 'motivo_correccion' => 'Ajuste ficticio',
        ], UploadedFile::fake()->create('rectificacion.pdf', 8, 'application/pdf'));
        $jefatura = User::factory()->create(['active' => true]);
        $persona = Persona::query()->create(['rut' => '72000000-3', 'nombres' => 'Jefatura ficticia', 'active' => true]);
        $jefatura->update(['persona_id' => $persona->id]);
        $jefatura->assignRole('Gestión de Personas', 'Jefatura GP');
        UnidadResponsable::query()->create(['unidad_organizacional_id' => $this->unidad->id,
            'persona_id' => $persona->id, 'tipo' => 'TITULAR', 'vigente_desde' => today()->subDay()->toDateString(),
            'puede_aprobar' => true, 'created_by' => $this->gp->id]);
        try {
            app(AdministrarRespaldo::class)->decidirCorreccion($respaldo->fresh(), $jefatura, true, null);
            $this->fail('Se aprobó una corrección con asignación activa.');
        } catch (ValidationException) {
            $this->assertSame($versionOriginal, $respaldo->fresh()->version_vigente_id);
            $this->assertNotNull($respaldo->fresh()->correccionPendiente);
            $this->assertSame(1, $respaldo->asignaciones()->whereNull('liberado_at')->count());
        }
    }

    private function datos(): array
    {
        return ['unidad_solicitante_id' => $this->unidad->id, 'unidad_receptora_id' => $this->unidad->id,
            'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10', 'cantidad' => 2,
            'justificacion' => 'Necesidad ficticia de dos respaldos'];
    }

    private function respaldo(int $numero): RespaldoAdministrativo
    {
        $persona = Persona::query()->create(['rut' => $numero === 1 ? '70000000-9' : '71000000-6',
            'nombres' => 'Origen Secreto', 'active' => true]);
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'DISPONIBLE')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F3-'.$numero,
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
            'created_by' => $this->gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $persona->id,
            'unidad_origen_id' => $this->unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $this->gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);

        return $respaldo->refresh();
    }
}
