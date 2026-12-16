<?php

namespace Tests\Feature;

use App\Actions\Respaldos\AdministrarRespaldo;
use App\Actions\Tramites\TransicionarTramite;
use App\Models\EstadoTramite;
use App\Models\Persona;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAdministrativoVersion;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Models\UnidadResponsable;
use App\Models\User;
use App\Services\Respaldos\AutoridadRespaldoService;
use App\Services\Respaldos\ConflictosPeriodosTransitorios;
use App\Services\Respaldos\OperacionTransicionRespaldo;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BancoRespaldosTest extends TestCase
{
    use RefreshDatabase;

    private User $gp;

    private Persona $funcionario;

    private UnidadOrganizacional $unidad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('private');
        $this->gp = User::factory()->create(['active' => true]);
        $this->gp->assignRole('Gestión de Personas');
        $this->funcionario = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Funcionario Ficticio', 'active' => true]);
        $this->unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->firstOrFail();
    }

    public function test_contexto_de_transicion_aisla_tramite_actor_accion_version_y_uso_posterior(): void
    {
        $contexto = app(OperacionTransicionRespaldo::class);
        $argumentos = [101, 'AUTORIZAR_EXTERNO', 202, 303, 404];
        $this->assertFalse($contexto->corresponde(...$argumentos));
        DB::transaction(function () use ($contexto, $argumentos): void {
            $contexto->ejecutar(...[...$argumentos, function () use ($contexto, $argumentos): void {
                $this->assertTrue($contexto->corresponde(...$argumentos));
                foreach ([0, 1, 2, 3, 4] as $indice) {
                    $otros = $argumentos;
                    $otros[$indice] = is_int($otros[$indice]) ? $otros[$indice] + 1 : 'RECHAZAR_EXTERNO';
                    $this->assertFalse($contexto->corresponde(...$otros));
                }
            }]);
            $this->assertFalse($contexto->corresponde(...$argumentos));
        });
        $this->assertFalse($contexto->corresponde(...$argumentos));
    }

    public function test_registro_interno_unico_manual_y_aislado_de_bandejas_genericas(): void
    {
        $ausencia = $this->ausencia();
        $this->actingAs($this->gp)->get(route('respaldos.create'))->assertOk()->assertSee($ausencia->tramite->codigo);
        $this->assertDatabaseCount('respaldos_administrativos', 0);
        $this->actingAs($this->gp)->post(route('respaldos.internal.store', $ausencia->tramite))->assertRedirect();
        $respaldo = RespaldoAdministrativo::query()->sole();
        $this->assertSame($ausencia->id, $respaldo->tramite_ausencia_id);
        $this->assertSame('DISPONIBLE', $respaldo->tramite->estadoTramite->codigo);
        $this->assertSame($this->funcionario->id, $respaldo->vigente->funcionario_origen_id);
        $this->assertSame(1, $respaldo->tramite->historial()->where('action_code', 'REGISTRAR_INTERNO')->count());
        $this->actingAs($this->gp)->post(route('respaldos.internal.store', $ausencia->tramite))->assertSessionHasErrors('ausencia');
        $this->assertDatabaseCount('respaldos_administrativos', 1);
    }

    public function test_externo_exige_evidencia_y_no_admite_lectura_tecnica(): void
    {
        $datos = ['funcionario_origen_id' => $this->funcionario->id, 'unidad_origen_id' => $this->unidad->id,
            'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10', 'referencia_acto' => 'ACTO-FICTICIO-1',
            'emisor_acto' => 'Unidad ficticia', 'fecha_acto' => '2026-12-01', 'fundamento' => 'Antecedente ficticio'];
        $this->actingAs($this->gp)->post(route('respaldos.external.store'), $datos)->assertSessionHasErrors('archivo');
        $this->actingAs($this->gp)->post(route('respaldos.external.store'), [...$datos, 'archivo' => UploadedFile::fake()->create('acto.pdf', 8, 'application/pdf')])->assertRedirect();
        $respaldo = RespaldoAdministrativo::query()->sole();
        $this->assertSame('PENDIENTE_AUTORIZACION', $respaldo->tramite->estadoTramite->codigo);
        $this->assertNotNull($respaldo->vigente->evidencia_adjunto_id);
        $this->actingAs($this->gp)->get(route('respaldos.show', $respaldo->tramite))->assertOk();
        $this->actingAs($this->gp)->get(route('respaldos.index', ['buscar' => 'ACTO-FICTICIO-1', 'origen' => 'EXTERNO', 'estado' => 'PENDIENTE_AUTORIZACION', 'unidad' => $this->unidad->id,
            'fecha_desde' => '2027-01-05', 'fecha_hasta' => '2027-01-06']))->assertOk()->assertSee($respaldo->tramite->codigo);
        $this->actingAs($this->gp)->get(route('respaldos.index', ['buscar' => $this->funcionario->nombres]))->assertOk()->assertSee($respaldo->tramite->codigo);
        $this->actingAs($this->gp)->get(route('respaldos.index', ['buscar' => 'sin-resultados']))->assertOk()->assertSee('No hay respaldos');
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('respaldos.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('respaldos.show', $respaldo->tramite))->assertForbidden();
        $this->actingAs($admin)->get(route('respaldos.evidence.download', [$respaldo->tramite, $respaldo->vigente->evidencia]))->assertForbidden();
        $this->actingAs($admin)->get(route('reemplazos.adjuntos.download', [$respaldo->tramite, $respaldo->vigente->evidencia]))->assertNotFound();
    }

    public function test_v3_posterior_no_puede_superponerse_con_banco(): void
    {
        $respaldo = app(AdministrarRespaldo::class)->registrarInterno($this->ausencia(), $this->gp);
        $this->assertNotNull($respaldo->version_vigente_id);
        $conflictos = app(ConflictosPeriodosTransitorios::class);
        $transaccion = app(TransaccionPeriodosTransitorios::class);
        $this->assertTrue($transaccion->ejecutar([$this->funcionario->id], fn () => $conflictos->respaldoBajoBloqueo($this->funcionario->id, '2027-01-10', '2027-01-15')));
    }

    public function test_titular_competente_autoriza_sin_autoautorizacion_y_conserva_version_pendiente(): void
    {
        $titular = $this->jefatura('TITULAR', '71000000-6');
        $respaldo = $this->externo('2027-03-01', '2027-03-10');
        $this->actingAs($this->gp)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();
        $this->actingAs($titular)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertRedirect();
        $this->assertSame('DISPONIBLE', $respaldo->tramite->fresh()->estadoTramite->codigo);
        $original = $respaldo->fresh()->version_vigente_id;
        $this->actingAs($this->gp)->post(route('respaldos.external.correct', $respaldo->tramite), [
            ...$this->datosExternos('2027-03-01', '2027-03-09'), 'motivo_correccion' => 'Rectificación ficticia',
            'archivo' => UploadedFile::fake()->create('rectificacion.pdf', 8, 'application/pdf'),
        ])->assertRedirect();
        $this->assertSame($original, $respaldo->fresh()->version_vigente_id);
        $this->assertNotNull($respaldo->fresh()->correccionPendiente);
        $this->actingAs($titular)->post(route('respaldos.correction.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertRedirect();
        $this->assertNotSame($original, $respaldo->fresh()->version_vigente_id);
        $this->assertNull($respaldo->fresh()->correccionPendiente);
        $this->assertSame(2, $respaldo->versiones()->count());
    }

    public function test_subrogante_habilitado_desplaza_titular_y_exige_permiso(): void
    {
        $titular = $this->jefatura('TITULAR', '72000000-3');
        $subrogante = $this->jefatura('SUBROGANTE', '73000000-0');
        $respaldo = $this->externo('2027-04-01', '2027-04-10');
        $this->actingAs($titular)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();
        $this->actingAs($subrogante)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertRedirect();
        $this->assertSame('DISPONIBLE', $respaldo->tramite->fresh()->estadoTramite->codigo);
    }

    public function test_fallo_de_version_revierte_tramite_y_compensa_archivo_privado(): void
    {
        RespaldoAdministrativoVersion::creating(fn () => throw new \RuntimeException('Fallo ficticio.'));
        $this->expectException(\RuntimeException::class);
        try {
            $this->externo('2027-05-01', '2027-05-10');
        } finally {
            $this->assertDatabaseCount('respaldos_administrativos', 0);
            $this->assertDatabaseCount('tramite_adjuntos', 0);
            $this->assertEmpty(Storage::disk('private')->allFiles('respaldos/evidencias'));
        }
    }

    public function test_version_vigente_no_puede_apuntar_a_otro_respaldo(): void
    {
        $primero = $this->externo('2027-06-01', '2027-06-10');
        $segundo = $this->externo('2027-07-01', '2027-07-10');
        $this->expectException(QueryException::class);
        DB::table('respaldos_administrativos')->where('id', $primero->id)->update(['version_vigente_id' => $segundo->version_vigente_id]);
    }

    public function test_rechazo_de_correccion_externa_exige_motivo_y_conserva_historia(): void
    {
        $titular = $this->jefatura('TITULAR', '74000000-7');
        $respaldo = $this->externo('2027-08-01', '2027-08-10');
        app(AdministrarRespaldo::class)->decidirExterno($respaldo, $titular, true, null);
        $vigente = $respaldo->fresh()->version_vigente_id;
        app(AdministrarRespaldo::class)->proponerCorreccion($respaldo, $this->gp,
            [...$this->datosExternos('2027-08-01', '2027-08-09'), 'motivo_correccion' => 'Corrección ficticia'],
            UploadedFile::fake()->create('correccion.pdf', 8, 'application/pdf'));
        $this->actingAs($this->gp)->post(route('respaldos.correction.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();
        $this->actingAs($titular)->post(route('respaldos.correction.decide', $respaldo->tramite), ['decision' => 'RECHAZAR'])->assertSessionHasErrors('motivo');
        $this->actingAs($titular)->post(route('respaldos.correction.decide', $respaldo->tramite), ['decision' => 'RECHAZAR', 'motivo' => 'No corresponde'])->assertRedirect();
        $this->assertSame($vigente, $respaldo->fresh()->version_vigente_id);
        $this->assertSame(2, $respaldo->versiones()->count());
        $this->assertNull($respaldo->fresh()->correccionPendiente);
        $this->assertSame(1, $respaldo->tramite->historial()->where('action_code', 'RECHAZAR_CORRECCION_EXTERNA')->count());
    }

    public function test_documento_alterado_bloquea_autorizacion_externa(): void
    {
        $titular = $this->jefatura('TITULAR', '75000000-4');
        $respaldo = $this->externo('2027-09-01', '2027-09-10');
        Storage::disk('private')->put($respaldo->vigente->evidencia->storage_path, 'Contenido alterado');
        $this->actingAs($titular)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertSessionHasErrors('evidencia');
        $this->assertSame('PENDIENTE_AUTORIZACION', $respaldo->tramite->fresh()->estadoTramite->codigo);
    }

    public function test_correccion_interna_toma_periodo_de_ausencia_y_conserva_version_anterior(): void
    {
        $ausencia = $this->ausencia();
        $respaldo = app(AdministrarRespaldo::class)->registrarInterno($ausencia, $this->gp);
        $primera = $respaldo->version_vigente_id;
        $ausencia->update(['fecha_hasta' => '2027-01-11']);
        $this->actingAs($this->gp)->post(route('respaldos.internal.correct', $respaldo->tramite), ['motivo' => 'Rectificación ficticia de fuente'])->assertRedirect();
        $this->assertNotSame($primera, $respaldo->fresh()->version_vigente_id);
        $this->assertSame('2027-01-10', $respaldo->versiones()->whereKey($primera)->firstOrFail()->fecha_hasta->toDateString());
        $this->assertSame('2027-01-11', $respaldo->fresh()->vigente->fecha_hasta->toDateString());
        $this->assertSame(1, $respaldo->tramite->historial()->where('action_code', 'CORREGIR_INTERNO')->count());
    }

    public function test_motor_directo_no_autoriza_aun_con_jefatura_y_metadata_validas(): void
    {
        $titular = $this->jefatura('TITULAR', '76000000-1');
        $respaldo = $this->externo('2027-10-01', '2027-10-10');
        $version = $respaldo->version_vigente_id;
        $historial = $respaldo->tramite->historial()->count();
        $archivo = $respaldo->vigente->evidencia;
        $hash = $archivo->sha256;

        try {
            app(TransicionarTramite::class)->execute($respaldo->tramite, 'AUTORIZAR_EXTERNO', $titular, metadata: [
                'responsabilidad_id' => app(AutoridadRespaldoService::class)->resolver()->id,
                'version_id' => $version,
            ]);
            $this->fail('La transición directa debe exigir la operación de dominio.');
        } catch (AuthorizationException) {
            $this->assertSame('PENDIENTE_AUTORIZACION', $respaldo->tramite->fresh()->estadoTramite->codigo);
            $this->assertSame($version, $respaldo->fresh()->version_vigente_id);
            $this->assertSame($historial, $respaldo->tramite->historial()->count());
            $this->assertSame($hash, $archivo->fresh()->sha256);
            Storage::disk('private')->assertExists($archivo->storage_path);
        }

        try {
            app(TransicionarTramite::class)->execute($respaldo->tramite->fresh(), 'RECHAZAR_EXTERNO', $titular,
                'Rechazo ficticio', ['responsabilidad_id' => app(AutoridadRespaldoService::class)->resolver()->id,
                    'version_id' => $version]);
            $this->fail('El rechazo directo también debe exigir la operación de dominio.');
        } catch (AuthorizationException) {
            $this->assertSame('PENDIENTE_AUTORIZACION', $respaldo->tramite->fresh()->estadoTramite->codigo);
            $this->assertSame($historial, $respaldo->tramite->historial()->count());
        }
    }

    public function test_autoridad_rechaza_cuenta_inactiva_permiso_revocado_y_responsabilidad_vencida(): void
    {
        $titular = $this->jefatura('TITULAR', '77000000-8');
        $respaldo = $this->externo('2027-11-01', '2027-11-10');

        $titular->update(['active' => false]);
        $this->actingAs($titular)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();
        $titular->update(['active' => true]);

        $rol = Role::findByName('Jefatura GP');
        $rol->revokePermissionTo('respaldos.autorizar_externo');
        $this->actingAs($titular)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();
        $rol->givePermissionTo('respaldos.autorizar_externo');

        UnidadResponsable::query()->where('persona_id', $titular->persona_id)->update(['vigente_hasta' => today()->subDay()->toDateString()]);
        $this->actingAs($titular)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();
        $this->assertSame('PENDIENTE_AUTORIZACION', $respaldo->tramite->fresh()->estadoTramite->codigo);
    }

    public function test_permiso_sin_responsabilidad_y_responsable_de_otra_unidad_no_deciden(): void
    {
        $respaldo = $this->externo('2027-12-01', '2027-12-10');
        $sinResponsabilidad = User::factory()->create(['active' => true]);
        $sinResponsabilidad->assignRole('Gestión de Personas', 'Jefatura GP');
        $this->actingAs($sinResponsabilidad)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();

        $persona = Persona::query()->create(['rut' => '78000000-5', 'nombres' => 'Responsable Ajeno', 'active' => true]);
        $ajeno = User::factory()->create(['persona_id' => $persona->id, 'active' => true]);
        $ajeno->assignRole('Gestión de Personas', 'Jefatura GP');
        $otraUnidad = UnidadOrganizacional::query()->where('codigo', 'SDGADM-INF')->sole();
        UnidadResponsable::query()->create(['unidad_organizacional_id' => $otraUnidad->id, 'persona_id' => $persona->id,
            'tipo' => 'TITULAR', 'vigente_desde' => today()->subDay()->toDateString(), 'puede_aprobar' => true, 'created_by' => $this->gp->id]);
        $this->actingAs($ajeno)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();
        $this->assertSame('PENDIENTE_AUTORIZACION', $respaldo->tramite->fresh()->estadoTramite->codigo);
    }

    public function test_jefatura_no_puede_autoautorizar_alta_ni_correccion_externas(): void
    {
        $titular = $this->jefatura('TITULAR', '79000000-2');
        $respaldo = app(AdministrarRespaldo::class)->proponerExterno($this->datosExternos('2028-01-01', '2028-01-10'),
            UploadedFile::fake()->create('acto.pdf', 8, 'application/pdf'), $titular);
        $this->actingAs($titular)->post(route('respaldos.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();

        $otro = Persona::query()->create(['rut' => '79000001-0', 'nombres' => 'Segundo Origen', 'active' => true]);
        $datos = [...$this->datosExternos('2028-02-01', '2028-02-10'), 'funcionario_origen_id' => $otro->id];
        $segundo = app(AdministrarRespaldo::class)->proponerExterno($datos, UploadedFile::fake()->create('segundo.pdf', 8, 'application/pdf'), $this->gp);
        app(AdministrarRespaldo::class)->decidirExterno($segundo, $titular, true, null);
        app(AdministrarRespaldo::class)->proponerCorreccion($segundo, $titular,
            [...$datos, 'fecha_hasta' => '2028-02-09', 'motivo_correccion' => 'Ajuste ficticio'],
            UploadedFile::fake()->create('ajuste.pdf', 8, 'application/pdf'));
        $this->actingAs($titular)->post(route('respaldos.correction.decide', $segundo->tramite), ['decision' => 'AUTORIZAR'])->assertForbidden();
        $this->assertSame(1, $segundo->correccionPendiente()->count());
    }

    public function test_periodo_vencido_no_cambia_disponibilidad_administrativa(): void
    {
        $titular = $this->jefatura('TITULAR', '80000000-9');
        $respaldo = $this->externo('2020-01-01', '2020-01-10');
        app(AdministrarRespaldo::class)->decidirExterno($respaldo, $titular, true, null);
        $this->assertSame('DISPONIBLE', $respaldo->tramite->fresh()->estadoTramite->codigo);
        $this->actingAs($this->gp)->get(route('respaldos.index', ['estado' => 'DISPONIBLE']))->assertOk()->assertSee($respaldo->tramite->codigo);
    }

    public function test_autorizacion_revalida_conflicto_aparecido_despues_de_la_propuesta(): void
    {
        $titular = $this->jefatura('TITULAR', '81000000-6');
        $propuesta = $this->externo('2028-03-01', '2028-03-10');
        $otra = $this->externo('2028-04-01', '2028-04-10');
        DB::table('respaldo_administrativo_versiones')->where('id', $otra->version_vigente_id)
            ->update(['fecha_desde' => '2028-03-10']);

        $this->actingAs($titular)->post(route('respaldos.decide', $propuesta->tramite), ['decision' => 'AUTORIZAR'])
            ->assertSessionHasErrors('fecha_desde');
        $this->assertSame('PENDIENTE_AUTORIZACION', $propuesta->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame($propuesta->version_vigente_id, $propuesta->fresh()->version_vigente_id);
        $this->assertSame(0, $propuesta->tramite->historial()->where('action_code', 'AUTORIZAR_EXTERNO')->count());
    }

    public function test_promocion_revalida_conflicto_aparecido_despues_de_la_correccion(): void
    {
        $titular = $this->jefatura('TITULAR', '82000000-3');
        $respaldo = $this->externo('2028-05-01', '2028-05-10');
        app(AdministrarRespaldo::class)->decidirExterno($respaldo, $titular, true, null);
        $vigente = $respaldo->fresh()->version_vigente_id;
        app(AdministrarRespaldo::class)->proponerCorreccion($respaldo, $this->gp,
            [...$this->datosExternos('2028-05-01', '2028-05-20'), 'motivo_correccion' => 'Ampliación ficticia'],
            UploadedFile::fake()->create('correccion.pdf', 8, 'application/pdf'));
        $propuesta = $respaldo->fresh()->correccionPendiente->version_propuesta_id;
        $otra = $this->externo('2028-06-01', '2028-06-10');
        DB::table('respaldo_administrativo_versiones')->where('id', $otra->version_vigente_id)
            ->update(['fecha_desde' => '2028-05-20']);

        $this->actingAs($titular)->post(route('respaldos.correction.decide', $respaldo->tramite), ['decision' => 'AUTORIZAR'])
            ->assertSessionHasErrors('fecha_desde');
        $this->assertSame($vigente, $respaldo->fresh()->version_vigente_id);
        $this->assertSame($propuesta, $respaldo->fresh()->correccionPendiente->version_propuesta_id);
        $this->assertSame(0, $respaldo->tramite->historial()->where('action_code', 'AUTORIZAR_CORRECCION_EXTERNA')->count());
    }

    private function externo(string $desde, string $hasta): RespaldoAdministrativo
    {
        return app(AdministrarRespaldo::class)->proponerExterno($this->datosExternos($desde, $hasta),
            UploadedFile::fake()->create('acto.pdf', 8, 'application/pdf'), $this->gp);
    }

    private function datosExternos(string $desde, string $hasta): array
    {
        return ['funcionario_origen_id' => $this->funcionario->id, 'unidad_origen_id' => $this->unidad->id,
            'fecha_desde' => $desde, 'fecha_hasta' => $hasta, 'referencia_acto' => 'ACTO-FICTICIO-1',
            'emisor_acto' => 'Unidad ficticia', 'fecha_acto' => '2026-12-01', 'fundamento' => 'Antecedente ficticio'];
    }

    private function jefatura(string $tipo, string $rut): User
    {
        $persona = Persona::query()->create(['rut' => $rut, 'nombres' => 'Jefatura Ficticia', 'active' => true]);
        $user = User::factory()->create(['persona_id' => $persona->id, 'active' => true]);
        $user->assignRole('Gestión de Personas', 'Jefatura GP');
        UnidadResponsable::query()->create(['unidad_organizacional_id' => $this->unidad->id, 'persona_id' => $persona->id,
            'tipo' => $tipo, 'vigente_desde' => today()->subDay()->toDateString(), 'puede_aprobar' => true, 'created_by' => $this->gp->id]);

        return $user;
    }

    private function ausencia(): TramiteAusencia
    {
        $tipo = TipoTramite::query()->where('codigo', 'AUSENCIA')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'APROBADA')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'TR-2027-000001',
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'created_by' => $this->gp->id]);

        return TramiteAusencia::query()->create(['tramite_id' => $tramite->id, 'funcionario_id' => $this->funcionario->id,
            'unidad_dotacion_id' => $this->unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'justificacion' => 'Ausencia ficticia']);
    }
}
