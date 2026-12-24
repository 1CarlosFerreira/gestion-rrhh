<?php

namespace Tests\Feature;

use App\Actions\Respaldos\AdministrarRespaldo;
use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Models\CalidadContractual;
use App\Models\DocumentoGenerado;
use App\Models\EstadoTramite;
use App\Models\Estamento;
use App\Models\MotivoAusencia;
use App\Models\Persona;
use App\Models\PersonaUnidadVinculo;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentacionAusenciaTest extends TestCase
{
    use RefreshDatabase;

    private User $gp;

    private User $solicitante;

    private Tramite $tramite;

    private Persona $persona;

    private UnidadOrganizacional $unidad;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->seed();
        $this->unidad = UnidadOrganizacional::where('activo', true)->firstOrFail();
        $this->gp = User::factory()->create(['active' => true]);
        $this->gp->assignRole('Gestión de Personas');
        $this->solicitante = $this->solicitanteEn($this->unidad);
        $this->persona = Persona::create(['rut' => '70000000-9', 'nombres' => 'Origen reservado ficticio', 'active' => true]);
        PersonaUnidadVinculo::create([
            'persona_id' => $this->persona->id, 'unidad_organizacional_id' => $this->unidad->id,
            'estamento_id' => Estamento::query()->value('id'), 'calidad_contractual_id' => CalidadContractual::query()->value('id'),
            'cargo_funcion' => 'Cargo histórico ficticio', 'cargo_funcion_normalizado' => 'cargo histórico ficticio',
            'vigente_desde' => '2026-01-01', 'origen' => 'MANUAL', 'created_by' => $this->gp->id,
        ]);
        $motivo = MotivoAusencia::create(['codigo' => 'QA-DOCUMENTAL', 'nombre' => 'Motivo reservado ficticio', 'activo' => true, 'orden' => 1]);
        $tipo = TipoTramite::where('codigo', 'AUSENCIA')->sole();
        $estado = EstadoTramite::where('tipo_tramite_id', $tipo->id)->where('codigo', 'APROBADA')->sole();
        $this->tramite = Tramite::create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-AUSDOC-001',
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'unidad_organizacional_id' => $this->unidad->id,
            'created_by' => $this->solicitante->id]);
        $this->tramite->ausencia()->create(['unidad_dotacion_id' => $this->unidad->id, 'funcionario_id' => $this->persona->id,
            'motivo_ausencia_id' => $motivo->id, 'fecha_desde' => '2027-02-15', 'fecha_hasta' => '2027-02-19',
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'referencia_autorizacion_previa' => 'QA-PREVIA',
            'justificacion' => 'Justificación privada ficticia']);
        $this->tramite->historial()->create(['user_id' => $this->gp->id, 'action_code' => 'VALIDAR_GP', 'to_estado_id' => $estado->id,
            'metadata' => ['antecedente_validado' => true], 'occurred_at' => now()]);
    }

    public function test_ausencia_sin_candidato_emite_versiones_y_resguarda_evidencia(): void
    {
        $preview = route('ausencias.documentos.preview', $this->tramite);
        $generar = route('ausencias.documentos.generate', $this->tramite);
        $this->actingAs($this->solicitante)->get($preview)->assertForbidden();
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get($preview)->assertForbidden();
        $otra = UnidadOrganizacional::where('activo', true)->whereKeyNot($this->unidad->id)->firstOrFail();
        $ajeno = $this->solicitanteEn($otra);
        $this->actingAs($ajeno)->get($preview)->assertForbidden();

        $this->actingAs($this->solicitante)->post($generar)->assertForbidden();
        $this->actingAs($this->gp)->get(route('ausencias.historial', $this->tramite))
            ->assertOk()->assertSee('Pendiente de generación')->assertSee('Generar documento de ausencia')->assertDontSee('Motivo de nueva versión');
        $this->actingAs($this->gp)->get($preview)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseCount('documentos_generados', 0);
        $this->actingAs($this->gp)->post($generar)->assertRedirect()->assertSessionHasNoErrors();
        $primero = DocumentoGenerado::sole();
        $this->assertSame('AUSENCIA_DOCUMENTO_NO_OFICIAL', $primero->plantilla->codigo);
        $this->assertSame(3, $primero->plantilla->version);
        $this->assertDatabaseHas('documento_plantillas', ['codigo' => 'AUSENCIA_DOCUMENTO_NO_OFICIAL', 'version' => 2]);
        $this->assertDatabaseHas('documento_plantillas', ['codigo' => 'AUSENCIA_DOCUMENTO_NO_OFICIAL', 'version' => 1]);
        $pagina = $this->actingAs($this->gp)->get(route('ausencias.historial', $this->tramite))->assertOk()
            ->assertSee('Documento de ausencia de personal')->assertSee('Generar nueva versión')->assertDontSee('Pendiente de generación');
        $dom = new \DOMDocument;
        @$dom->loadHTML($pagina->getContent());
        $detalles = (new \DOMXPath($dom))->query('//details[summary[contains(., "Generar nueva versión")]]');
        $this->assertSame(1, $detalles->length);
        $this->assertFalse($detalles->item(0)->hasAttribute('open'));

        $this->assertSame($this->persona->id, $primero->metadata['funcionario']['id']);
        $this->assertSame('Cargo histórico ficticio', $primero->metadata['funcionario']['cargo']);
        $this->assertNull($primero->metadata['jefatura']);
        $this->assertSame('QA-PREVIA', $primero->metadata['ausencia']['referencia_previa']);
        $bytes = Storage::disk('private')->get($primero->adjunto->storage_path);
        $url = route('ausencias.documentos.view', [$this->tramite, $primero]);
        $this->actingAs($this->solicitante)->get($url)->assertOk();
        $this->actingAs($ajeno)->get($url)->assertForbidden();
        $this->actingAs($admin)->get($url)->assertForbidden();
        $this->actingAs($this->solicitante)->get($url.'?descargar=1')->assertDownload();
        $this->actingAs($this->gp)->get(route('admin.personas.trayectoria', $this->persona))->assertOk()->assertSee($url);
        $evidencia = UploadedFile::fake()->createWithContent('seguimiento.pdf', $bytes);
        $this->actingAs($this->gp)->post(route('ausencias.documentos.track', $this->tramite), ['referencia' => 'QA-SEG', 'archivo' => $evidencia])->assertRedirect()->assertSessionHasNoErrors();
        $evento = $this->tramite->historial()->where('action_code', 'REGISTRAR_ENVIO_DOCDIGITAL')->sole();
        $this->assertEquals($primero->id, $evento->metadata['documento_generado_id']);
        $descarga = route('ausencias.documentos.attachment', [$this->tramite, $evento->metadata['adjunto_id']]);
        $this->actingAs($this->gp)->get($descarga)->assertOk();
        $this->actingAs($this->solicitante)->get($descarga)->assertForbidden();
        $this->actingAs($this->solicitante)->get(route('reemplazos.adjuntos.download', [$this->tramite, $evento->metadata['adjunto_id']]))->assertForbidden();
        $this->actingAs($this->gp)->post($generar)->assertSessionHasErrors('observacion');
        $this->actingAs($this->gp)->post($generar, ['observacion' => 'Nueva presentación ficticia'])->assertRedirect()->assertSessionHasNoErrors();
        $segundo = DocumentoGenerado::where('version', 2)->sole();
        $this->assertSame('REEMPLAZADO', $primero->fresh()->status);
        $this->assertSame($bytes, Storage::disk('private')->get($primero->adjunto->storage_path));
        $this->actingAs($this->gp)->get($url)->assertOk();
        $this->actingAs($this->solicitante)->get($url)->assertForbidden();
        $this->actingAs($this->solicitante)->get(route('reemplazos.adjuntos.download', [$this->tramite, $primero->adjunto]))->assertForbidden();
        $this->actingAs($this->solicitante)->get(route('ausencias.documentos.view', [$this->tramite, $segundo]))->assertOk();
        $this->assertSame('APROBADA', $this->tramite->fresh()->estadoTramite->codigo);
        $this->assertNull($this->tramite->ausencia->candidato_persona_id);
        $this->assertDatabaseCount('contratos_respaldo', 0);
        $this->assertDatabaseCount('respaldos_administrativos', 0);
    }

    public function test_gp_con_rol_solicitante_no_emite_documento_de_ausencia_propia(): void
    {
        $this->solicitante->assignRole('Gestión de Personas');
        $this->solicitante->update(['persona_id' => $this->persona->id]);
        $url = route('ausencias.documentos.preview', $this->tramite);
        $this->actingAs($this->solicitante->fresh())->get($url)->assertForbidden();
        $this->actingAs($this->solicitante->fresh())->post(route('ausencias.documentos.generate', $this->tramite))->assertForbidden();
        $this->assertDatabaseCount('documentos_generados', 0);
    }

    #[DataProvider('unidadesDeContratacion')]
    public function test_memorandum_de_origen_interno_preserva_privacidad(bool $mismaUnidad): void
    {
        $otra = $mismaUnidad ? $this->unidad : UnidadOrganizacional::where('activo', true)->whereKeyNot($this->unidad->id)->firstOrFail();
        $receptor = $this->solicitanteEn($otra);
        $respaldo = app(AdministrarRespaldo::class)->registrarInterno($this->tramite->ausencia, $this->gp);
        $asignacion = app(GestionarSolicitudesRespaldo::class)->asignar($this->gp, $respaldo, null, $otra->id, '2027-02-15', '2027-02-19', 'Fundamento reservado');
        $contratos = app(GestionarContratosRespaldo::class);
        $contrato = $contratos->crear($receptor, $asignacion);
        $candidato = Persona::create(['rut' => '76000000-3', 'nombres' => 'Candidato ficticio', 'active' => true]);
        $contratos->guardar($contrato, $receptor, [
            'fecha_desde' => '2027-02-16', 'fecha_hasta' => '2027-02-19', 'cargo' => 'Cargo ficticio',
            'estamento_id' => Estamento::query()->value('id'), 'calidad_contractual_id' => CalidadContractual::query()->value('id'),
            'jornada_horas' => 44, 'candidato_persona_id' => $candidato->id,
        ]);
        $contratos->transitar($contrato, $receptor, 'ENVIAR');
        $contratos->transitar($contrato, $this->gp, 'APROBAR', null, 15);
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $contrato))->assertRedirect()->assertSessionHasNoErrors();
        $doc = DocumentoGenerado::sole();
        $this->assertEquals(4, $doc->plantilla->version);
        $this->assertSame('Ausencia de origen', $doc->metadata['respaldo']['origen']);
        $this->assertSame($mismaUnidad, $doc->metadata['respaldo']['misma_unidad']);
        $this->assertSame('2027-02-16', $doc->metadata['contrato']['desde']);
        $snapshot = json_encode($doc->metadata);
        foreach (['Origen reservado ficticio', 'QA-AUSDOC-001', 'Motivo reservado ficticio', 'Justificación privada ficticia', 'Fundamento reservado'] as $privado) {
            $this->assertStringNotContainsString($privado, $snapshot);
        }
        $this->actingAs($receptor)->get(route('contratos-respaldo.documentos.view', [$contrato, $doc]))->assertOk();
        if (! $mismaUnidad) {
            $this->actingAs($this->solicitante)->get(route('contratos-respaldo.documentos.view', [$contrato, $doc]))->assertForbidden();
        }
        $this->assertDatabaseCount('persona_unidad_vinculos', 1);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $respaldo->id]);
    }

    public static function unidadesDeContratacion(): array
    {
        return ['misma unidad' => [true], 'otra unidad' => [false]];
    }

    private function solicitanteEn(UnidadOrganizacional $unidad): User
    {
        $actor = User::factory()->create(['active' => true]);
        $actor->assignRole('Solicitante');
        UserUnidadAcceso::create(['user_id' => $actor->id, 'unidad_organizacional_id' => $unidad->id, 'alcance' => 'SOLO_UNIDAD',
            'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $this->gp->id]);

        return $actor;
    }
}
