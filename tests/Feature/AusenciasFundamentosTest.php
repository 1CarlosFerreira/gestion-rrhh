<?php

namespace Tests\Feature;

use App\Actions\Ausencias\ActualizarBorradorAusencia;
use App\Actions\Ausencias\CrearBorradorAusencia;
use App\Actions\Tramites\ConsultarTramites;
use App\Enums\AlcanceAccesoOperativo;
use App\Models\CalidadContractual;
use App\Models\Estamento;
use App\Models\MotivoAusencia;
use App\Models\Persona;
use App\Models\PersonaUnidadVinculo;
use App\Models\TipoDocumento;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAdjunto;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use App\Services\Ausencias\ContextoAusenciaService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AusenciasFundamentosTest extends TestCase
{
    use RefreshDatabase;

    private User $solicitante;

    private UnidadOrganizacional $informatica;

    private UnidadOrganizacional $subdireccion;

    private UnidadOrganizacional $externa;

    private Persona $funcionario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->informatica = UnidadOrganizacional::query()->where('codigo', 'SDGADM-INF')->firstOrFail();
        $this->subdireccion = $this->informatica->parent;
        $this->externa = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->firstOrFail();
        $this->solicitante = User::factory()->create(['active' => true]);
        $this->solicitante->assignRole('Solicitante');
        $this->acceso($this->solicitante, $this->informatica, AlcanceAccesoOperativo::SOLO_UNIDAD);
        $this->funcionario = $this->persona('70000000-9', 'Funcionario Ficticio');
        $this->dotacion($this->funcionario, $this->informatica);
    }

    public function test_crea_tramite_y_detalle_atomicos_sin_motivos_inventados(): void
    {
        $this->assertSame(0, MotivoAusencia::query()->count());
        $tramite = app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);

        $this->assertSame('AUSENCIA', $tramite->tipoTramite->codigo);
        $this->assertSame('BORRADOR', $tramite->estadoTramite->codigo);
        $this->assertSame($this->informatica->id, $tramite->unidad_organizacional_id);
        $this->assertSame($this->informatica->id, $tramite->ausencia->unidad_dotacion_id);
        $this->assertSame($this->funcionario->id, $tramite->ausencia->funcionario_id);
        $this->assertNotEmpty($tramite->public_id);
        $this->assertSame(1, $tramite->historial()->where('action_code', 'TRAMITE_CREADO')->count());
        $this->assertDatabaseCount('tramite_ausencias', 1);
        $this->assertDatabaseCount('respaldo_afectaciones', 0);
    }

    public function test_fallo_del_detalle_revierte_tramite_secuencia_e_historial(): void
    {
        $antes = Tramite::query()->count();
        TramiteAusencia::creating(fn () => throw new \RuntimeException('Fallo ficticio del detalle.'));
        $this->expectException(\RuntimeException::class);
        try {
            app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
        } finally {
            $this->assertSame($antes, Tramite::query()->count());
        }
    }

    public function test_contexto_unico_es_automatico_y_multiples_exigen_eleccion(): void
    {
        $servicio = app(ContextoAusenciaService::class);
        $this->assertSame([$this->informatica->id], $servicio->contextosSolicitantes($this->solicitante)->pluck('id')->all());
        $tramite = app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
        $this->assertSame($this->informatica->id, $tramite->unidad_organizacional_id);

        $this->acceso($this->solicitante, $this->externa, AlcanceAccesoOperativo::SOLO_UNIDAD);
        try {
            app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
            $this->fail('Debe exigir contexto explícito.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('unidad_solicitante_id', $exception->errors());
        }
        $this->expectException(AuthorizationException::class);
        app(CrearBorradorAusencia::class)->execute([...$this->datos(), 'unidad_solicitante_id' => 999999], $this->solicitante);
    }

    public function test_solo_unidad_y_descendientes_restringen_funcionario_y_contexto(): void
    {
        $ajeno = $this->persona('71000000-6', 'Funcionario Externo');
        $this->dotacion($ajeno, $this->externa);
        $this->expectException(AuthorizationException::class);
        app(CrearBorradorAusencia::class)->execute([...$this->datos(), 'unidad_dotacion_id' => $this->externa->id, 'funcionario_id' => $ajeno->id], $this->solicitante);
    }

    public function test_subdireccion_con_descendientes_conserva_un_solo_contexto(): void
    {
        $this->solicitante->accesosOperativos()->delete();
        $this->acceso($this->solicitante, $this->subdireccion, AlcanceAccesoOperativo::UNIDAD_Y_DESCENDIENTES);
        $this->assertSame([$this->subdireccion->id], app(ContextoAusenciaService::class)->contextosSolicitantes($this->solicitante)->pluck('id')->all());
        $tramite = app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
        $this->assertSame($this->subdireccion->id, $tramite->unidad_organizacional_id);
        $this->assertSame($this->informatica->id, $tramite->ausencia->unidad_dotacion_id);
    }

    public function test_dotacion_vencida_y_unidad_inactiva_se_rechazan(): void
    {
        PersonaUnidadVinculo::query()->where('persona_id', $this->funcionario->id)->update(['vigente_hasta' => today()->subDay()]);
        try {
            app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
            $this->fail('Debe rechazar dotación vencida.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('funcionario_id', $exception->errors());
        }
        $this->informatica->update(['activo' => false]);
        $this->expectException(AuthorizationException::class);
        app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
    }

    public function test_candidato_nuevo_se_normaliza_sin_crear_persona_y_edicion_audita_sin_datos_personales(): void
    {
        $antes = Persona::query()->count();
        $tramite = app(CrearBorradorAusencia::class)->execute([...$this->datos(), 'candidato_nuevo_rut' => '12.345.678-5', 'candidato_nuevo_nombre' => 'Candidato Ficticio'], $this->solicitante);
        $this->assertSame('12345678-5', $tramite->ausencia->candidato_nuevo_rut);
        $this->assertSame($antes, Persona::query()->count());
        $this->assertDatabaseCount('solicitudes_contrato', 0);
        $this->assertDatabaseCount('respaldos_transitorios', 0);
        $this->assertDatabaseCount('reserva_persona_periodos', 0);

        $actualizado = app(ActualizarBorradorAusencia::class)->execute($tramite, [...$this->datos(), 'candidato_nuevo_rut' => null, 'candidato_nuevo_nombre' => null, 'justificacion' => 'Dato ficticio corregido'], $this->solicitante);
        $this->assertNull($actualizado->ausencia->candidato_nuevo_rut);
        $evento = $tramite->historial()->where('action_code', 'BORRADOR_AUSENCIA_ACTUALIZADO')->sole();
        $this->assertSame($this->solicitante->id, $evento->user_id);
        $this->assertNull($evento->metadata);
        $this->assertDatabaseCount('persona_unidad_vinculos', 1);
    }

    public function test_candidato_registrado_es_opcional_y_modalidades_mutuamente_excluyentes(): void
    {
        $candidato = $this->persona('12345678-5', 'Persona Candidata Ficticia');
        $tramite = app(CrearBorradorAusencia::class)->execute([...$this->datos(), 'candidato_persona_id' => $candidato->id], $this->solicitante);
        $this->assertSame($candidato->id, $tramite->ausencia->candidato_persona_id);
        $this->assertNull($tramite->ausencia->candidato_nuevo_rut);

        try {
            app(ActualizarBorradorAusencia::class)->execute($tramite, [...$this->datos(), 'candidato_persona_id' => $candidato->id, 'candidato_nuevo_rut' => '12.345.678-5', 'candidato_nuevo_nombre' => 'Duplicado'], $this->solicitante);
            $this->fail('Debe rechazar propuestas simultáneas.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('candidato_persona_id', $exception->errors());
        }
        $this->assertSame($candidato->id, $tramite->fresh()->ausencia->candidato_persona_id);
        $this->assertSame(1, $tramite->historial()->count());
    }

    public function test_permiso_general_o_ausencia_sin_rol_y_alcance_no_crea_borrador(): void
    {
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->givePermissionTo(['tramites.crear', 'ausencias.crear', 'ausencias.editar', 'ausencias.ver']);
        $this->assertFalse(Gate::forUser($ajeno)->allows('crear-ausencia'));
        $this->expectException(AuthorizationException::class);
        app(CrearBorradorAusencia::class)->execute($this->datos(), $ajeno);
    }

    public function test_permiso_de_lectura_no_sustituye_alcance_organizacional(): void
    {
        $tramite = app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Solicitante');
        $this->acceso($ajeno, $this->externa, AlcanceAccesoOperativo::SOLO_UNIDAD);
        $this->assertFalse(Gate::forUser($ajeno)->allows('view', $tramite));
        $this->assertFalse(Gate::forUser($ajeno)->allows('editar-ausencia', $tramite));
    }

    public function test_descarga_y_carga_transversal_respetan_permiso_funcional_de_ausencia(): void
    {
        Storage::fake('private');
        $tramite = app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->post(route('reemplazos.adjuntos.store', $tramite), [
            'archivo' => UploadedFile::fake()->create('antecedente.pdf', 12, 'application/pdf'),
        ])->assertForbidden();
        $this->assertDatabaseCount('tramite_adjuntos', 0);
    }

    public function test_dashboard_solicitante_integra_ausencia_sin_exponerla_al_administrador_global(): void
    {
        $tramite = app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
        $administrador = User::factory()->create(['active' => true]);
        $administrador->assignRole('Administrador');
        $administrador->givePermissionTo(['tramites.ver_todos', 'tramites.ver_unidades']);
        $this->assertFalse(Gate::forUser($administrador)->allows('view', $tramite));
        $this->assertFalse(Gate::forUser($administrador)->allows('ver-ausencia', $tramite));
        $this->assertFalse(Gate::forUser($administrador)->allows('ver-resumen-ausencia', $tramite));
        $this->actingAs($administrador)->get(route('dashboard'))->assertOk()->assertDontSee($tramite->codigo);
        $this->actingAs($administrador)->get(route('ausencias.index'))->assertForbidden();
        $this->actingAs($administrador)->get(route('ausencias.resumen', $tramite))->assertForbidden();
        $this->actingAs($administrador)->get(route('dashboard'))->assertViewHas('resumenMisTramites', fn ($resumen) => $resumen['abiertos'] === 0 && $resumen['requieren_atencion'] === 0);
        $this->actingAs($administrador)->get(route('admin.tramites.index'))->assertOk()->assertDontSee($tramite->codigo)
            ->assertViewHas('tramites', fn ($tramites) => $tramites->total() === 0);
        $this->actingAs($administrador)->get(route('reemplazos.show', $tramite))->assertNotFound();
        $this->actingAs($this->solicitante)->get(route('dashboard'))->assertOk()->assertSee('Ausencias · trabajo diario')
            ->assertSee('No tienes tareas pendientes de Ausencias.')->assertDontSee($tramite->codigo)
            ->assertViewHas('resumenMisTramites', fn ($resumen) => $resumen['abiertos'] === 0 && $resumen['requieren_atencion'] === 0);
        $this->assertTrue(Gate::forUser($this->solicitante)->allows('view', $tramite));
    }

    public function test_adjunto_privado_y_antecedentes_de_ausencia_no_se_exponen_por_identificadores_conocidos(): void
    {
        Storage::fake('private');
        $ausencia = app(CrearBorradorAusencia::class)->execute([...$this->datos(), 'candidato_nuevo_rut' => '12.345.678-5', 'candidato_nuevo_nombre' => 'Persona Ficticia'], $this->solicitante);
        $adjunto = $this->adjuntoFicticio($ausencia);
        $administrador = User::factory()->create(['active' => true]);
        $administrador->assignRole('Administrador');
        $this->assertTrue($administrador->can('tramites.ver_todos'));
        $this->assertFalse($administrador->can('ausencias.ver'));

        $this->actingAs($administrador)->get(route('reemplazos.adjuntos.download', [$ausencia, $adjunto]))->assertForbidden();
        $this->actingAs($administrador)->get(route('reemplazos.adjuntos.view', [$ausencia, $adjunto]))->assertForbidden();
        $this->actingAs($administrador)->get(route('reemplazos.show', $ausencia))->assertNotFound();
        $this->actingAs($administrador)->get(route('admin.tramites.index', ['buscar' => $ausencia->codigo]))
            ->assertOk()->assertDontSee('Persona Ficticia')
            ->assertViewHas('tramites', fn ($tramites) => $tramites->total() === 0);
        $this->assertFalse(app(ConsultarTramites::class)->execute(['buscar' => $ausencia->codigo])->exists());

        $fueraDeAlcance = User::factory()->create(['active' => true]);
        $fueraDeAlcance->assignRole('Solicitante');
        $this->acceso($fueraDeAlcance, $this->externa, AlcanceAccesoOperativo::SOLO_UNIDAD);
        $this->assertTrue($fueraDeAlcance->can('ausencias.ver'));
        $this->actingAs($fueraDeAlcance)->get(route('reemplazos.adjuntos.download', [$ausencia, $adjunto]))->assertForbidden();
        $this->actingAs($fueraDeAlcance)->get(route('reemplazos.show', $ausencia))->assertNotFound();
        $this->actingAs($fueraDeAlcance)->get(route('dashboard'))->assertOk()->assertDontSee($ausencia->codigo)
            ->assertViewHas('resumenMisTramites', fn ($resumen) => $resumen['abiertos'] === 0);
    }

    public function test_exclusion_de_ausencia_conserva_descarga_y_consulta_de_tramite_historico(): void
    {
        Storage::fake('private');
        $ausencia = app(CrearBorradorAusencia::class)->execute($this->datos(), $this->solicitante);
        $tipo = TipoTramite::query()->where('codigo', 'REEMPLAZO')->sole();
        $estado = $tipo->estados()->where('codigo', 'BORRADOR')->sole();
        $historico = Tramite::query()->create([
            'public_id' => (string) Str::ulid(),
            'codigo' => 'HISTORICO-FICTICIO',
            'tipo_tramite_id' => $tipo->id,
            'estado_tramite_id' => $estado->id,
            'unidad_organizacional_id' => $this->informatica->id,
            'created_by' => $this->solicitante->id,
        ]);
        $adjunto = $this->adjuntoFicticio($historico);
        $administrador = User::factory()->create(['active' => true]);
        $administrador->assignRole('Administrador');

        $this->actingAs($administrador)->get(route('reemplazos.adjuntos.download', [$historico, $adjunto]))->assertOk();
        $this->actingAs($administrador)->get(route('admin.tramites.index'))
            ->assertOk()->assertSee($historico->codigo)->assertDontSee($ausencia->codigo)
            ->assertViewHas('tramites', fn ($tramites) => $tramites->total() === 1);
        $this->assertTrue(app(ConsultarTramites::class)->execute(['buscar' => $historico->codigo])->exists());
    }

    private function adjuntoFicticio(Tramite $tramite): TramiteAdjunto
    {
        $contenido = '%PDF-1.4 expediente ficticio';
        $ruta = 'tramites/ficticios/'.Str::ulid().'.pdf';
        Storage::disk('private')->put($ruta, $contenido);

        return $tramite->adjuntos()->create([
            'tipo_documento_id' => TipoDocumento::query()->firstOrFail()->id,
            'uploaded_by' => $this->solicitante->id,
            'original_name' => 'antecedente-ficticio.pdf',
            'stored_name' => basename($ruta),
            'storage_path' => $ruta,
            'mime_type' => 'application/pdf',
            'size_bytes' => strlen($contenido),
            'sha256' => hash('sha256', $contenido),
            'version' => 1,
            'status' => 'ACTIVO',
        ]);
    }

    private function datos(): array
    {
        return [
            'unidad_dotacion_id' => $this->informatica->id,
            'funcionario_id' => $this->funcionario->id,
            'fecha_desde' => today()->toDateString(),
            'fecha_hasta' => today()->addDays(3)->toDateString(),
            'modalidad_entrada' => 'SOLICITUD_AUTORIZACION',
        ];
    }

    private function persona(string $rut, string $nombre): Persona
    {
        return Persona::query()->create(['rut' => $rut, 'nombres' => $nombre, 'active' => true]);
    }

    private function acceso(User $actor, UnidadOrganizacional $unidad, AlcanceAccesoOperativo $alcance): void
    {
        UserUnidadAcceso::query()->create([
            'user_id' => $actor->id,
            'unidad_organizacional_id' => $unidad->id,
            'alcance' => $alcance,
            'vigente_desde' => today(),
            'created_by' => $actor->id,
        ]);
    }

    private function dotacion(Persona $persona, UnidadOrganizacional $unidad): void
    {
        PersonaUnidadVinculo::query()->create([
            'persona_id' => $persona->id,
            'unidad_organizacional_id' => $unidad->id,
            'estamento_id' => Estamento::query()->firstOrFail()->id,
            'calidad_contractual_id' => CalidadContractual::query()->firstOrFail()->id,
            'cargo_funcion' => 'Cargo ficticio',
            'cargo_funcion_normalizado' => 'cargo ficticio',
            'vigente_desde' => today()->subYear(),
            'origen' => 'MANUAL',
            'created_by' => $this->solicitante->id,
        ]);
    }
}
