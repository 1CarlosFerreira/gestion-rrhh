<?php

namespace Tests\Feature;

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarDocumentacionContrato;
use App\Actions\Tramites\TransicionarTramite;
use App\Models\ContratoFormalizacion;
use App\Models\RespaldoAsignacion;
use App\Models\TransicionEstado;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\PreparaContratoFormalizable;
use Tests\TestCase;

class FormalizacionContratoTest extends TestCase
{
    use PreparaContratoFormalizable, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararContratoFormalizable();
    }

    private function urlFormalizar(): string
    {
        return route('contratos-respaldo.documentos.formalizar', $this->contrato);
    }

    public function test_registrar_y_validar_consume_solo_respaldo_completo_sin_crear_dotacion(): void
    {
        $this->formalizarContrato();
        $hecho = ContratoFormalizacion::query()->sole();
        $this->actingAs($this->solicitante)->get(route('contratos-respaldo.documentos.view', [$this->contrato, $this->documento]))->assertOk();
        $this->get(route('contratos-respaldo.documentos.attachment', [$this->contrato, $hecho->firma->adjunto]))->assertOk();
        $this->get(route('contratos-respaldo.show', $this->contrato))->assertOk()->assertDontSee('QA-F6-REF')->assertDontSee('Validar memorándum firmado y formalizar');
        $this->assertSame('FORMALIZADA', $this->contrato->tramite->estadoTramite->codigo);
        $this->assertSame($this->contrato->respaldo_id, $hecho->respaldo_id);
        $this->assertSame($this->gp->id, $hecho->formalizado_por);
        $this->assertSame('QA-F6-REF', $hecho->referencia);
        $this->assertSame($this->documento->id, $hecho->firma->documento_generado_id);
        $this->assertSame($this->contrato->tramite_id, $hecho->firma->adjunto->tramite_id);
        $this->assertDatabaseHas('reservas_contrato_respaldo', ['id' => $hecho->reserva_respaldo_id, 'motivo_liberacion' => 'CONSUMIDA']);
        $this->assertDatabaseCount('reservas_contrato_respaldo_activas', 0);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $this->contrato->id]);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $this->assertDatabaseHas('tramite_historial', ['tramite_id' => $this->contrato->tramite_id, 'action_code' => 'FORMALIZAR']);
        $this->assertDatabaseHas('tramite_historial', ['tramite_id' => $this->contrato->respaldo->tramite_id, 'action_code' => 'CONSUMIR_RESPALDO']);
        $this->assertFalse(RespaldoAsignacion::query()->elegiblesParaContratacion()->whereKey($this->contrato->asignacion_id)->exists());
        $this->actingAs($this->gp)->post($this->urlFormalizar(), $this->datosFormalizacion())->assertForbidden();
        $this->assertDatabaseCount('contrato_formalizaciones', 1);
        $this->assertDatabaseCount('contrato_firmas_registradas', 1);
        $this->assertFalse($this->gp->can('cancel', $this->contrato));
        try {
            app(GestionarContratosRespaldo::class)->crear($this->solicitante, $this->contrato->asignacion);
            $this->fail('Se reutilizó un respaldo consumido.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('asignacion', $e->errors());
        }
    }

    public function test_regularizar_no_reemplaza_la_firma_historica_y_requiere_validacion_explicita(): void
    {
        app(GestionarDocumentacionContrato::class)->registrarFirma($this->contrato, $this->gp,
            'Dirección ficticia', today()->toDateString(), $this->evidenciaFicticia());
        $firma = $this->contrato->firmaRegistrada()->sole();
        $anterior = $firma->getAttributes();
        $this->assertDatabaseCount('contrato_formalizaciones', 0);
        $datos = ['documento_generado_id' => $this->documento->id, 'referencia' => 'QA-F6-REF', 'firma_id' => $firma->id];
        $this->actingAs($this->gp)->post($this->urlFormalizar(), $datos)->assertSessionHasErrors('validar_evidencia');
        $datos['validar_evidencia'] = '1';
        $this->post($this->urlFormalizar(), $datos + ['archivo' => $this->evidenciaFicticia()])->assertSessionHasErrors('archivo');
        $this->post($this->urlFormalizar(), ['firma_id' => $firma->id + 1] + $datos)->assertSessionHasErrors('firma');
        $this->assertDatabaseCount('contrato_formalizaciones', 0);
        $this->post($this->urlFormalizar(), $datos)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($anterior, $firma->fresh()->getAttributes());
        $this->assertDatabaseCount('contrato_firmas_registradas', 1);
        $this->assertDatabaseHas('contrato_formalizaciones', ['firma_id' => $firma->id]);
    }

    public function test_bloquea_solicitante_transicion_directa_referencia_ajena_y_version_desactualizada(): void
    {
        $this->actingAs($this->solicitante)->post($this->urlFormalizar(), $this->datosFormalizacion())->assertForbidden();
        $this->actingAs($this->gp)->post($this->urlFormalizar(), ['referencia' => 'OTRA'] + $this->datosFormalizacion())->assertSessionHasErrors('referencia');
        $this->post($this->urlFormalizar(), ['documento_generado_id' => $this->documento->id + 1] + $this->datosFormalizacion())->assertSessionHasErrors('documento');
        try {
            app(TransicionarTramite::class)->execute($this->contrato->tramite, 'FORMALIZAR', $this->gp);
            $this->fail('La transición requiere la operación autorizada.');
        } catch (AuthorizationException) {
            $this->assertSame('APROBADA_PARA_DOCUMENTO', $this->contrato->tramite->fresh()->estadoTramite->codigo);
        }
        $this->assertDatabaseCount('contrato_firmas_registradas', 0);
        $this->assertDatabaseCount('contrato_formalizaciones', 0);
    }

    public function test_fallo_de_transicion_revierte_evidencia_historial_y_consumo(): void
    {
        $archivos = Storage::disk('private')->allFiles();
        TransicionEstado::query()->where('codigo_accion', 'FORMALIZAR')->where('tipo_tramite_id', $this->contrato->tramite->tipo_tramite_id)->update(['activo' => false]);
        $this->actingAs($this->gp)->post($this->urlFormalizar(), $this->datosFormalizacion())->assertSessionHasErrors();
        $this->assertEqualsCanonicalizing($archivos, Storage::disk('private')->allFiles());
        $this->assertDatabaseCount('contrato_firmas_registradas', 0);
        $this->assertDatabaseCount('contrato_formalizaciones', 0);
        $this->assertDatabaseMissing('tramite_historial', ['action_code' => 'REGISTRAR_FIRMA_DECLARADA']);
        $this->assertDatabaseCount('reservas_contrato_respaldo_activas', 1);
        $this->assertDatabaseCount('reservas_contrato_persona_activas', 1);
    }

    public function test_bloquea_reserva_ajena_y_pdf_vigente_alterado(): void
    {
        $datos = $this->datosFormalizacion();
        $reserva = DB::table('reservas_contrato_persona')->where('contrato_id', $this->contrato->id);
        $reserva->update(['fecha_hasta' => '2027-01-07']);
        $this->actingAs($this->gp)->post($this->urlFormalizar(), $datos)->assertSessionHasErrors('candidato');
        $reserva->update(['fecha_hasta' => $this->contrato->fecha_hasta]);
        Storage::disk('private')->put($this->documento->adjunto->storage_path, 'PDF alterado');
        $this->post($this->urlFormalizar(), $this->datosFormalizacion())->assertSessionHasErrors('archivo');
        $this->assertDatabaseCount('contrato_formalizaciones', 0);
        $this->assertDatabaseCount('reservas_contrato_respaldo_activas', 1);
        $this->assertDatabaseCount('reservas_contrato_persona_activas', 1);
    }
}
