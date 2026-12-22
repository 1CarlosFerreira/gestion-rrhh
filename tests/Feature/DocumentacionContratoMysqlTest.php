<?php

namespace Tests\Feature;

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarDocumentacionContrato;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Models\CalidadContractual;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DocumentacionContratoMysqlTest extends TestCase
{
    public function test_mysql_qa_documenta_sin_formalizar_ni_consumir(): void
    {
        $database = getenv('RRHH_MYSQL_F5_TEST_DATABASE');
        if (! is_string($database) || ! str_starts_with($database, 'gestion_rrhh_f5_test_')) {
            $this->markTestSkipped('Requiere esquema MySQL QA nuevo y vacío de Fase 5.');
        }
        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame($database, DB::connection()->getDatabaseName());
        $this->assertStringStartsWith('8.4.', DB::selectOne('select version() as v')->v);
        $this->assertSame(0, (int) DB::selectOne('select count(*) as n from information_schema.tables where table_schema = ?', [$database])->n);
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->seed();
        Storage::fake('private');

        $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->firstOrFail();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $solicitante = User::factory()->create(['active' => true]);
        $solicitante->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $solicitante->id, 'unidad_organizacional_id' => $unidad->id,
            'alcance' => 'SOLO_UNIDAD', 'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $gp->id]);
        $origen = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Origen QA', 'active' => true]);
        $candidato = Persona::query()->create(['rut' => '76000000-3', 'nombres' => 'Candidata QA', 'active' => true]);
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'DISPONIBLE')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F5-MYSQL',
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'created_by' => $gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $origen->id,
            'unidad_origen_id' => $unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);
        $asignacion = app(GestionarSolicitudesRespaldo::class)->asignar($gp, $respaldo->fresh(), null,
            $unidad->id, '2027-01-01', '2027-01-10', 'Asignación QA');
        $contratos = app(GestionarContratosRespaldo::class);
        $contrato = $contratos->crear($solicitante, $asignacion);
        $contratos->guardar($contrato, $solicitante, [
            'fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-08', 'cargo' => 'Cargo QA',
            'estamento_id' => Estamento::query()->where('activo', true)->value('id'),
            'calidad_contractual_id' => CalidadContractual::query()->where('activo', true)->value('id'),
            'jornada_horas' => 44, 'candidato_persona_id' => $candidato->id,
        ]);
        $contratos->transitar($contrato, $solicitante, 'ENVIAR');
        $contratos->transitar($contrato, $gp, 'APROBAR');

        $documentos = app(GestionarDocumentacionContrato::class);
        $primero = $documentos->generar($contrato, $gp, null);
        $segundo = $documentos->generar($contrato, $gp, 'Corrección QA');
        $this->assertSame('REEMPLAZADO', $primero->fresh()->status);
        $this->assertSame(2, $segundo->version);
        DB::beginTransaction();
        Persona::query()->whereKey($origen->id)->lockForUpdate()->firstOrFail();
        $procesos = [];
        try {
            foreach (['A', 'B'] as $etiqueta) {
                $proceso = proc_open(['php', base_path('tests/Support/documentacion_f5_mysql_worker.php'),
                    (string) $contrato->id, (string) $gp->id, $etiqueta, Storage::disk('private')->path('')],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                $this->assertIsResource($proceso);
                $procesos[] = [$proceso, $pipes];
            }
            usleep(500000);
        } finally {
            DB::commit();
        }
        foreach ($procesos as [$proceso, $pipes]) {
            $salida = stream_get_contents($pipes[1]);
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($proceso), $error);
            $this->assertNotFalse(json_decode($salida, true));
        }
        $this->assertEqualsCanonicalizing(
            DocumentoGenerado::query()->with('adjunto')->get()->map(fn ($documento) => $documento->adjunto->storage_path)->all(),
            Storage::disk('private')->allFiles(),
        );
        $segundo = DocumentoGenerado::query()->orderByDesc('version')->firstOrFail();
        $this->assertSame(4, $segundo->version);
        $pdf = Storage::disk('private')->get($segundo->adjunto->storage_path);
        $documentos->registrarEnvio($contrato, $gp, 'REF-QA-FICTICIA', UploadedFile::fake()->createWithContent('seguimiento.pdf', $pdf));
        $documentos->registrarFirma($contrato, $gp, 'Autoridad declarada QA', '2027-01-02',
            UploadedFile::fake()->createWithContent('firmado.pdf', $pdf));

        $this->assertDatabaseHas('contrato_firmas_registradas', ['contrato_id' => $contrato->id, 'documento_generado_id' => $segundo->id]);
        $this->assertSame('APROBADA_PARA_DOCUMENTO', $contrato->tramite->fresh()->estadoTramite->codigo);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $contrato->respaldo_id]);
        $this->assertDatabaseHas('reservas_contrato_persona_activas', ['contrato_id' => $contrato->id]);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
        $this->assertFalse(Schema::hasTable('respaldo_consumos'));
        $this->assertSame(0, DB::transactionLevel());
    }
}
