<?php

namespace Tests\Feature;

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarDocumentacionContrato;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Models\CalidadContractual;
use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\EstadoTramite;
use App\Models\Estamento;
use App\Models\Persona;
use App\Models\RespaldoAdministrativo;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DocumentacionContratoTest extends TestCase
{
    use RefreshDatabase;

    private User $gp;

    private User $solicitante;

    private ContratoRespaldo $contrato;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        $this->seed();
        $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->firstOrFail();
        $this->gp = User::factory()->create(['active' => true]);
        $this->gp->assignRole('Gestión de Personas');
        $this->solicitante = User::factory()->create(['active' => true]);
        $this->solicitante->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $this->solicitante->id,
            'unidad_organizacional_id' => $unidad->id, 'alcance' => 'SOLO_UNIDAD',
            'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $this->gp->id]);
        $origen = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Origen', 'active' => true]);
        $candidato = Persona::query()->create(['rut' => '76000000-3', 'nombres' => 'Candidata', 'apellido_paterno' => 'Ficticia', 'active' => true]);
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'DISPONIBLE')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F5-001',
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'created_by' => $this->gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $origen->id,
            'unidad_origen_id' => $unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $this->gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);
        $asignacion = app(GestionarSolicitudesRespaldo::class)->asignar($this->gp, $respaldo->fresh(), null,
            $unidad->id, '2027-01-01', '2027-01-10', 'Asignación ficticia');
        $accion = app(GestionarContratosRespaldo::class);
        $this->contrato = $accion->crear($this->solicitante, $asignacion);
        $accion->guardar($this->contrato, $this->solicitante, [
            'fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-08', 'cargo' => 'Cargo ficticio',
            'estamento_id' => Estamento::query()->where('activo', true)->value('id'),
            'calidad_contractual_id' => CalidadContractual::query()->where('activo', true)->value('id'),
            'jornada_horas' => 44, 'candidato_persona_id' => $candidato->id,
        ]);
        $accion->transitar($this->contrato, $this->solicitante, 'ENVIAR');
        $accion->transitar($this->contrato, $this->gp, 'APROBAR', null, 12);
    }

    public function test_previsualizacion_y_documentos_son_privados_y_no_escriben_consumo(): void
    {
        $route = route('contratos-respaldo.documentos.preview', $this->contrato);
        $this->actingAs($this->gp)->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertSee('Pendiente de generación')->assertSee('Generar documento')->assertDontSee('Motivo de nueva versión');
        $this->actingAs($this->gp)->get($route)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseCount('documentos_generados', 0);
        $this->actingAs($this->solicitante)->get($route)->assertForbidden();
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get($route)->assertForbidden();
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))->assertRedirect();
        $documento = DocumentoGenerado::query()->sole();
        $this->assertSame('CONTRATO_MEMORANDUM_NO_OFICIAL', $documento->plantilla->codigo);
        $this->assertSame(4, $documento->plantilla->version);
        $this->assertDatabaseHas('documento_plantillas', ['codigo' => 'CONTRATO_MEMORANDUM_NO_OFICIAL', 'version' => 3]);
        $this->assertDatabaseHas('documento_plantillas', ['codigo' => 'CONTRATO_MEMORANDUM_NO_OFICIAL', 'version' => 2]);
        $pagina = $this->actingAs($this->gp)->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertSee('Memorándum vigente')->assertSee('Generar nueva versión')->assertDontSee('Pendiente de generación');
        $dom = new \DOMDocument;
        @$dom->loadHTML($pagina->getContent());
        $detalles = (new \DOMXPath($dom))->query('//details[summary[contains(., "Generar nueva versión")]]');
        $this->assertSame(1, $detalles->length);
        $this->assertFalse($detalles->item(0)->hasAttribute('open'));

        $this->assertSame('Respaldo externo autorizado', $documento->metadata['respaldo']['origen']);
        $this->assertDatabaseHas('documento_plantillas', ['codigo' => 'CONTRATO_MEMORANDUM_NO_OFICIAL', 'version' => 1]);
        $this->assertSame(1, $documento->version);
        $this->assertSame(hash('sha256', Storage::disk('private')->get($documento->adjunto->storage_path)), $documento->adjunto->sha256);
        $this->actingAs($this->gp)->get(route('contratos-respaldo.documentos.view', [$this->contrato, $documento]))->assertOk();
        $this->actingAs($admin)->get(route('contratos-respaldo.documentos.view', [$this->contrato, $documento]))->assertForbidden();
        $this->assertDatabaseCount('contrato_firmas_registradas', 0);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $this->contrato->respaldo_id]);
        $this->assertSame('APROBADA_PARA_DOCUMENTO', $this->contrato->tramite->fresh()->estadoTramite->codigo);
    }

    public function test_trayectoria_muestra_documento_vigente_autorizado_sin_crear_dotacion(): void
    {
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))->assertRedirect();
        $persona = $this->contrato->fresh()->candidato;
        $url = route('admin.personas.trayectoria', $persona);
        $this->actingAs($this->solicitante)->get($url)->assertOk()
            ->assertSee($this->contrato->tramite->codigo)->assertSee('No constituye dotación')
            ->assertSee('Memorándum vigente')->assertSee(route('contratos-respaldo.documentos.view', [$this->contrato, DocumentoGenerado::query()->sole()]));
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get($url)->assertOk()->assertDontSee($this->contrato->tramite->codigo);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
    }

    public function test_versiones_seguimiento_firma_declarada_y_devolucion_preservan_reservas(): void
    {
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))->assertRedirect();
        $primero = DocumentoGenerado::query()->sole();
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.track', $this->contrato),
            ['referencia' => 'REF-HISTORICA', 'archivo' => $this->pdfSubido($primero)])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))
            ->assertSessionHasErrors('observacion');
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato),
            ['observacion' => 'Corrección ficticia'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('REEMPLAZADO', $primero->fresh()->status);
        $segundo = DocumentoGenerado::query()->where('version', 2)->sole();
        $this->actingAs($this->gp)->get(route('contratos-respaldo.documentos.view', [$this->contrato, $primero]))->assertOk();
        $archivo = $this->pdfSubido($segundo);
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.track', $this->contrato),
            ['referencia' => 'REF-FICTICIA-01', 'archivo' => $archivo])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.signed', $this->contrato),
            ['autoridad_declarada' => 'Autoridad ficticia', 'fecha_firma_declarada' => '2027-01-02',
                'archivo' => $this->pdfSubido($segundo)])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('contrato_firmas_registradas', 1);
        $url = route('admin.personas.trayectoria', $this->contrato->fresh()->candidato);
        $this->actingAs($this->gp)->get($url)->assertOk()
            ->assertSee('Expediente documental')->assertSee('Memorándum generado')
            ->assertSee('REEMPLAZADO')->assertSee('Versión 2')
            ->assertSee('Evidencia de seguimiento DocDigital')
            ->assertSee('PDF con firma declarada (sin verificación)')
            ->assertSee(route('contratos-respaldo.documentos.view', [$this->contrato, $primero]))
            ->assertSeeInOrder(['Evidencia de firma declarada registrada', 'Corresponde al memorándum · Versión 2 (VIGENTE)', 'Última versión generada para esta persona', 'Versión 2', 'VIGENTE', 'Versiones anteriores', 'Versión 1', 'REEMPLAZADO', 'Evidencia de seguimiento DocDigital', 'Formalización definitiva pendiente', 'Revisar y validar expresamente la evidencia previa.'])
            ->assertDontSee('Sin memorándum vigente asociado a esta persona.');
        $firma = $this->contrato->fresh()->firmaRegistrada;
        $urlFirma = route('contratos-respaldo.documentos.attachment', [$this->contrato, $firma->adjunto_id]);
        $urlVigente = route('contratos-respaldo.documentos.view', [$this->contrato, $segundo]);
        $this->actingAs($this->gp)->get($urlFirma)->assertOk();
        $this->actingAs($this->solicitante)->get($urlFirma)->assertOk();
        $this->actingAs($this->solicitante)->get($urlFirma.'?visualizar=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($this->solicitante)->get($urlVigente)->assertOk();
        $this->actingAs($this->solicitante)->get($urlVigente.'?descargar=1')->assertDownload();
        $this->actingAs($this->solicitante)->get(route('contratos-respaldo.documentos.view', [$this->contrato, $primero]))->assertForbidden();
        foreach ($this->contrato->tramite->historial()->where('action_code', 'REGISTRAR_ENVIO_DOCDIGITAL')->get() as $evento) {
            $this->actingAs($this->solicitante)->get(route('contratos-respaldo.documentos.attachment', [$this->contrato, $evento->metadata['adjunto_id']]))->assertForbidden();
        }
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get($urlFirma)->assertForbidden();
        $this->actingAs($admin)->get($urlFirma.'?visualizar=1')->assertForbidden();

        $this->actingAs($admin)->get($urlVigente)->assertForbidden();
        $this->actingAs($this->solicitante)->get($url)->assertOk()
            ->assertSee('Memorándum generado')->assertSee($urlFirma)->assertSee($urlVigente)->assertDontSee('Evidencia de seguimiento DocDigital')
            ->assertDontSee(route('contratos-respaldo.documentos.view', [$this->contrato, $primero]));

        $this->actingAs($this->gp)->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertSee('REF-FICTICIA-01')->assertSee('Autoridad ficticia')
            ->assertSee('Formalización definitiva pendiente')->assertSee('Regularizar firma declarada')
            ->assertSee(route('contratos-respaldo.documentos.formalizar', $this->contrato))
            ->assertSeeInOrder(['Evidencia de firma declarada registrada', 'Corresponde al memorándum · Versión 2 (VIGENTE)', 'Última versión generada', 'Versión 2', 'VIGENTE', 'Versiones anteriores', 'Versión 1', 'REEMPLAZADO', 'Evidencia de seguimiento DocDigital'])
            ->assertSee('REF-HISTORICA');
        $this->actingAs($this->solicitante)->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertSee($urlFirma)->assertSee($urlVigente)->assertDontSee('Regularizar firma declarada')
            ->assertDontSee(route('contratos-respaldo.documentos.formalizar', $this->contrato))->assertDontSee('REF-FICTICIA-01')->assertDontSee('Autoridad ficticia')->assertDontSee('Versiones anteriores')->assertDontSee('Generar versión PDF');
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.signed', $this->contrato),
            ['autoridad_declarada' => 'Otra', 'fecha_firma_declarada' => '2027-01-03',
                'archivo' => $this->pdfSubido($segundo)])->assertForbidden();
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.return', $this->contrato),
            ['motivo' => 'No corresponde'])->assertForbidden();
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $this->contrato->id]);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $this->contrato->respaldo_id]);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $this->assertSame('APROBADA_PARA_DOCUMENTO', $this->contrato->tramite->fresh()->estadoTramite->codigo);
    }

    public function test_consulta_documental_exige_permiso_unidad_y_firma_de_version_vigente(): void
    {
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))->assertRedirect();
        $documento = DocumentoGenerado::query()->sole();
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.track', $this->contrato),
            ['referencia' => 'REF-FICTICIA', 'archivo' => $this->pdfSubido($documento)])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.signed', $this->contrato),
            ['autoridad_declarada' => 'Ficticia', 'fecha_firma_declarada' => '2027-01-02', 'archivo' => $this->pdfSubido($documento)])->assertRedirect()->assertSessionHasNoErrors();
        $firma = $this->contrato->fresh()->firmaRegistrada;
        $url = route('contratos-respaldo.documentos.view', [$this->contrato, $documento]);
        $urlFirma = route('contratos-respaldo.documentos.attachment', [$this->contrato, $firma->adjunto_id]);
        $ficha = route('admin.personas.trayectoria', $this->contrato->fresh()->candidato);
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Solicitante');
        foreach ([$url, $urlFirma, $ficha, route('contratos-respaldo.show', $this->contrato)] as $ruta) {
            $this->actingAs($ajeno)->get($ruta)->assertForbidden();
        }
        $this->solicitante->update(['active' => false]);
        $this->actingAs($this->solicitante->fresh())->get($url)->assertForbidden();
        $this->actingAs($this->solicitante->fresh())->get($urlFirma)->assertForbidden();
        $this->solicitante->update(['active' => true]);
        $rol = Role::findByName('Solicitante');
        $rol->revokePermissionTo('contratos_respaldo.consultar_documentos');
        $this->actingAs($this->solicitante->fresh())->get($url)->assertForbidden();
        $this->actingAs($this->solicitante->fresh())->get($urlFirma)->assertForbidden();
        $this->actingAs($this->solicitante->fresh())->get($ficha)->assertOk()->assertDontSee($url);
        $rol->givePermissionTo('contratos_respaldo.consultar_documentos');

        $ajenoAdjunto = $documento->adjunto->replicate();
        $ajenoAdjunto->fill(['tramite_id' => $this->contrato->respaldo->tramite_id, 'storage_path' => 'qa-ajeno.pdf']);
        $ajenoAdjunto->save();
        $ajenoDocumento = $documento->replicate();
        $ajenoDocumento->fill(['tramite_id' => $this->contrato->respaldo->tramite_id, 'adjunto_id' => $ajenoAdjunto->id]);
        $ajenoDocumento->save();
        $this->actingAs($this->solicitante->fresh())->get(route('contratos-respaldo.documentos.view', [$this->contrato, $ajenoDocumento]))->assertForbidden();
        $this->actingAs($this->solicitante->fresh())->get(route('contratos-respaldo.documentos.attachment', [$this->contrato, $ajenoAdjunto]))->assertForbidden();

        // Estado histórico sintético: una firma vinculada a una versión reemplazada.
        $documento->update(['status' => 'REEMPLAZADO']);
        $this->actingAs($this->solicitante->fresh())->get($url)->assertForbidden();
        $this->actingAs($this->solicitante->fresh())->get($urlFirma)->assertForbidden();
        $this->actingAs($this->solicitante->fresh())->get($ficha)->assertOk()->assertDontSee($urlFirma);
        $this->actingAs($this->gp)->get($urlFirma)->assertOk();
        $this->actingAs($this->gp)->get($ficha)->assertOk()->assertSee('Histórica')->assertSee($urlFirma);
        $nuevoAdjunto = $documento->adjunto->replicate();
        $nuevoAdjunto->fill(['version' => 2, 'storage_path' => 'qa-version-2.pdf']);
        Storage::disk('private')->put($nuevoAdjunto->storage_path, Storage::disk('private')->get($documento->adjunto->storage_path));
        $nuevoAdjunto->save();
        $nuevoDocumento = $documento->replicate();
        $nuevoDocumento->fill(['version' => 2, 'status' => 'VIGENTE', 'adjunto_id' => $nuevoAdjunto->id]);
        $nuevoDocumento->save();
        $urlNuevo = route('contratos-respaldo.documentos.view', [$this->contrato, $nuevoDocumento]);
        $this->actingAs($this->solicitante->fresh())->get($urlNuevo)->assertOk();
        $this->actingAs($this->solicitante->fresh())->get($ficha)->assertOk()->assertSee($urlNuevo)->assertDontSee($urlFirma);
        $this->actingAs($this->solicitante->fresh())->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertSee($urlNuevo)->assertDontSee($urlFirma)->assertDontSee('Evidencia de firma declarada registrada');
        $this->actingAs($this->gp)->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertSee('Histórica')->assertSee($urlFirma)->assertSee($urlNuevo);

        // Un PDF cuyo snapshot identifica a otra persona no puede compartirse.
        $metadata = $nuevoDocumento->metadata;
        $metadata['candidato']['rut'] = '70000000-9';
        $nuevoDocumento->update(['metadata' => $metadata]);
        $this->actingAs($this->solicitante->fresh())->get($urlNuevo)->assertForbidden();
        $this->actingAs($this->solicitante->fresh())->get($ficha)->assertOk()->assertDontSee($urlNuevo);
        $this->actingAs($this->solicitante->fresh())->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertDontSee($urlNuevo);

        $this->assertDatabaseCount('contrato_firmas_registradas', 1);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $this->contrato->respaldo_id]);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
    }

    public function test_devolucion_exige_revision_nueva_y_no_pierde_version_previa(): void
    {
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))->assertRedirect();
        $anterior = DocumentoGenerado::query()->sole();
        $contenidoAnterior = Storage::disk('private')->get($anterior->adjunto->storage_path);
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.return', $this->contrato),
            ['motivo' => 'Corregir datos ficticios'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('DEVUELTA_PARA_CORRECCION', $this->contrato->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame('REEMPLAZADO', $anterior->fresh()->status);
        $this->actingAs($this->gp)->get(route('admin.personas.trayectoria', $this->contrato->fresh()->candidato))
            ->assertOk()->assertSee('Sin memorándum vigente asociado a esta persona.')
            ->assertSee('REEMPLAZADO')->assertDontSee('Evidencia de firma declarada registrada');
        $this->actingAs($this->gp)->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertSee('Sin memorándum vigente.');

        $this->assertSame($contenidoAnterior, Storage::disk('private')->get($anterior->adjunto->storage_path));
        $this->assertDatabaseHas('tramite_historial', ['tramite_id' => $this->contrato->tramite_id,
            'action_code' => 'DEVOLVER_DOCUMENTO', 'observation' => 'Corregir datos ficticios']);
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))
            ->assertForbidden();
        $this->actingAs($this->gp)->get(route('contratos-respaldo.documentos.view', [$this->contrato, $anterior]))->assertOk();
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $this->contrato->respaldo_id]);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $this->contrato->id]);
        $this->assertSame(0, DB::table('contrato_firmas_registradas')->count());
        $this->actingAs($this->solicitante)->get(route('contratos-respaldo.show', $this->contrato))
            ->assertOk()->assertSee('Guardar condiciones y candidato')->assertSee('Enviar a Gestión de Personas');
        $this->contrato->refresh();
        $this->actingAs($this->solicitante)->put(route('contratos-respaldo.update', $this->contrato), [
            'fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-08', 'cargo' => 'Cargo ficticio corregido',
            'estamento_id' => $this->contrato->estamento_id,
            'calidad_contractual_id' => $this->contrato->calidad_contractual_id,
            'jornada_horas' => 44, 'candidato_persona_id' => $this->contrato->candidato_persona_id,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Cargo ficticio corregido', $this->contrato->fresh()->cargo);
        $this->actingAs($this->solicitante)->post(route('contratos-respaldo.send', $this->contrato))->assertRedirect();
        $this->assertSame('ENVIADA_GP', $this->contrato->tramite->fresh()->estadoTramite->codigo);
        $this->actingAs($this->gp)->post(route('contratos-respaldo.decide', $this->contrato),
            ['decision' => 'APROBAR'])->assertRedirect();
        $this->assertSame('APROBADA_PARA_DOCUMENTO', $this->contrato->tramite->fresh()->estadoTramite->codigo);
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato),
            ['observacion' => 'Nueva aprobación GP'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('documentos_generados', ['tramite_id' => $this->contrato->tramite_id, 'version' => 2, 'status' => 'VIGENTE']);
        $this->assertSame($contenidoAnterior, Storage::disk('private')->get($anterior->adjunto->storage_path));
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $this->contrato->respaldo_id]);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $this->contrato->id]);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
    }

    public function test_firma_exige_seguimiento_e_integridad_del_documento_vigente(): void
    {
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))->assertRedirect();
        $documento = DocumentoGenerado::query()->sole();
        $evidencia = $this->pdfSubido($documento);
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.signed', $this->contrato), [
            'autoridad_declarada' => 'Autoridad ficticia', 'fecha_firma_declarada' => '2027-01-02',
            'archivo' => $this->pdfSubido($documento),
        ])->assertSessionHasErrors('firma');
        $this->assertDatabaseCount('contrato_firmas_registradas', 0);
        Storage::disk('private')->put($documento->adjunto->storage_path, 'contenido alterado');
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.track', $this->contrato), [
            'referencia' => 'REF-FICTICIA-02', 'archivo' => $evidencia,
        ])->assertSessionHasErrors('archivo');
        $this->assertSame(1, $this->contrato->tramite->adjuntos()->count());
        $this->assertSame(0, $this->contrato->tramite->historial()->where('action_code', 'REGISTRAR_ENVIO_DOCDIGITAL')->count());
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $this->contrato->respaldo_id]);
    }

    public function test_plantilla_ficticia_exige_habilitacion_explicita_en_local_y_nunca_opera_en_produccion(): void
    {
        $url = route('contratos-respaldo.documentos.preview', $this->contrato);
        try {
            app()->detectEnvironment(fn (): string => 'local');
            config(['rrhh.documentos_ficticios' => false]);
            $this->actingAs($this->gp)->get($url)->assertSessionHasErrors('plantilla');
            config(['rrhh.documentos_ficticios' => true]);
            $this->actingAs($this->gp)->get($url)->assertOk();
            app()->detectEnvironment(fn (): string => 'production');
            $this->actingAs($this->gp)->get($url)->assertSessionHasErrors('plantilla');
        } finally {
            app()->detectEnvironment(fn (): string => 'testing');
            config(['rrhh.documentos_ficticios' => false]);
        }
    }

    public function test_cancelacion_autorizada_anula_memorandum_y_conserva_su_archivo_historico(): void
    {
        $this->actingAs($this->gp)->post(route('contratos-respaldo.documentos.generate', $this->contrato))->assertRedirect();
        $documento = DocumentoGenerado::query()->sole();
        $this->actingAs($this->gp)->post(route('contratos-respaldo.cancel', $this->contrato), [
            'motivo' => 'Cancelación ficticia', 'liberar_asignacion' => '0',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ANULADO', $documento->fresh()->status);
        $this->actingAs($this->gp)->get(route('contratos-respaldo.documentos.view', [$this->contrato, $documento]))->assertOk();
        $this->assertSame('CANCELADA', $this->contrato->tramite->fresh()->estadoTramite->codigo);
        $this->assertNull($this->contrato->asignacion->fresh()->liberado_at);
        $this->assertDatabaseCount('contrato_firmas_registradas', 0);
    }

    public function test_reintento_tras_rollback_elimina_solo_el_pdf_del_intento_fallido(): void
    {
        $anterior = app(GestionarDocumentacionContrato::class)
            ->generar($this->contrato, $this->gp, null);
        $rutaAnterior = $anterior->adjunto->storage_path;
        $this->simularReintentos(1);

        $nuevo = app(GestionarDocumentacionContrato::class)
            ->generar($this->contrato, $this->gp, 'Corrección ficticia');

        $this->assertSame(2, $nuevo->version);
        $this->assertSame('REEMPLAZADO', $anterior->fresh()->status);
        $this->assertEqualsCanonicalizing([$rutaAnterior, $nuevo->adjunto->storage_path], Storage::disk('private')->allFiles());
        foreach ([$anterior->fresh(), $nuevo] as $documento) {
            $this->assertSame($documento->adjunto->sha256,
                hash('sha256', Storage::disk('private')->get($documento->adjunto->storage_path)));
        }
        $this->assertDatabaseCount('documentos_generados', 2);
        $this->assertDatabaseCount('tramite_adjuntos', 2);
    }

    public function test_agotar_reintentos_no_deja_archivos_huerfanos_ni_altera_version_anterior(): void
    {
        $anterior = app(GestionarDocumentacionContrato::class)
            ->generar($this->contrato, $this->gp, null);
        $this->simularReintentos(3);

        try {
            app(GestionarDocumentacionContrato::class)
                ->generar($this->contrato, $this->gp, 'Corrección ficticia');
            $this->fail('Se esperaba el agotamiento de los reintentos.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fallo transitorio simulado', $exception->getMessage());
        }

        $this->assertSame([$anterior->adjunto->storage_path], Storage::disk('private')->allFiles());
        $this->assertSame('VIGENTE', $anterior->fresh()->status);
        $this->assertDatabaseCount('documentos_generados', 1);
        $this->assertDatabaseCount('tramite_adjuntos', 1);
    }

    private function simularReintentos(int $fallos): void
    {
        app()->instance(TransaccionPeriodosTransitorios::class, new class($fallos) extends TransaccionPeriodosTransitorios
        {
            public function __construct(private int $fallos) {}

            public function ejecutar(array $personaIds, \Closure $operacion): mixed
            {
                for ($intento = 0; $intento < 3; $intento++) {
                    try {
                        return DB::transaction(function () use ($operacion) {
                            $resultado = $operacion();
                            if ($this->fallos-- > 0) {
                                throw new \RuntimeException('Fallo transitorio simulado');
                            }

                            return $resultado;
                        });
                    } catch (\RuntimeException $exception) {
                        if ($intento === 2) {
                            throw $exception;
                        }
                    }
                }

                throw new \LogicException('Número de intentos inesperado.');
            }
        });
    }

    private function pdfSubido(DocumentoGenerado $documento): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('evidencia.pdf', Storage::disk('private')->get($documento->adjunto->storage_path));
    }
}
