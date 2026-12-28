<?php

namespace Tests\Concerns;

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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait PreparaContratoFormalizable
{
    protected DocumentoGenerado $documento;

    protected UnidadOrganizacional $unidad;

    protected User $gp;

    protected User $solicitante;

    protected ContratoRespaldo $contrato;

    protected function prepararContratoFormalizable(): void
    {

        Storage::fake('private');
        $this->seed();
        $this->unidad = $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->firstOrFail();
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
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F6-001',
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

        $this->contrato->refresh();
        $accionDocumental = app(GestionarDocumentacionContrato::class);
        $this->documento = $accionDocumental->generar($this->contrato, $this->gp, null);
        $accionDocumental->registrarEnvio($this->contrato, $this->gp, 'QA-F6-REF', $this->evidenciaFicticia());
    }

    protected function evidenciaFicticia(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('prueba-ficticia.pdf', Storage::disk('private')->get($this->documento->adjunto->storage_path));
    }

    protected function datosFormalizacion(): array
    {
        return [
            'documento_generado_id' => $this->documento->id, 'validar_evidencia' => '1',
            'referencia' => 'QA-F6-REF', 'autoridad_declarada' => 'Dirección ficticia QA',
            'fecha_firma_declarada' => today()->toDateString(), 'archivo' => $this->evidenciaFicticia(),
        ];
    }

    protected function formalizarContrato(): void
    {
        $this->actingAs($this->gp)
            ->post(route('contratos-respaldo.documentos.formalizar', $this->contrato), $this->datosFormalizacion())
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->contrato->refresh();
    }
}
