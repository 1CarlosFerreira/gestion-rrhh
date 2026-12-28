<?php

namespace Tests\Feature;

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Models\ContratoRespaldo;
use App\Models\EstadoTramite;
use App\Models\Persona;
use App\Models\RespaldoAdministrativo;
use App\Models\Tramite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\PreparaIncorporacionContrato;
use Tests\TestCase;

class IncorporacionContratoMysqlTest extends TestCase
{
    use PreparaIncorporacionContrato;

    public function test_dos_confirmaciones_y_otra_reserva_con_extremo_inclusivo_no_duplican_cobertura(): void
    {
        $database = getenv('RRHH_MYSQL_F6_TEST_DATABASE');
        if (! is_string($database) || ! str_starts_with($database, 'gestion_rrhh_f6_test_')) {
            $this->markTestSkipped('Requiere MySQL QA F6 con esquema recién migrado y sin datos.');
        }
        $this->assertSame('testing', app()->environment());
        $this->assertSame('mysql', DB::getDriverName());
        $this->assertSame($database, DB::selectOne('SELECT DATABASE() AS nombre')->nombre);
        $this->assertStringStartsWith('8.4.', DB::selectOne('SELECT VERSION() AS v')->v);
        $this->assertDatabaseCount('contratos_respaldo', 0);
        $this->prepararIncorporacion();
        $otro = $this->otroContrato();
        $procesos = [];
        try {
            DB::beginTransaction();
            Persona::query()->whereKey($this->contrato->candidato_persona_id)->lockForUpdate()->firstOrFail();
            foreach (['confirmar', 'confirmar', 'reservar'] as $operacion) {
                $actor = $operacion === 'confirmar' ? $this->jefatura : $this->solicitante;
                $proceso = proc_open(['php', base_path('tests/Support/incorporacion_f6_mysql_worker.php'),
                    $operacion, $this->contrato->id, $actor->id, $otro->id],
                    [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
                $this->assertIsResource($proceso);
                $procesos[] = [$proceso, $pipes];
                stream_set_timeout($pipes[1], 15);
                $conexion = (int) fgets($pipes[1]);
                $this->assertGreaterThan(0, $conexion);
                $this->esperarPersona($conexion);
            }
            DB::commit();

            $resultados = [];
            foreach ($procesos as [$proceso, $pipes]) {
                $resultados[] = trim(stream_get_contents($pipes[1]));
                $error = stream_get_contents($pipes[2]);
                $this->assertSame(0, proc_close($proceso), $error);
            }
            $this->assertEqualsCanonicalizing(['OK', 'CONFLICTO'], array_slice($resultados, 0, 2));
            $this->assertSame('CONFLICTO', $resultados[2]);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($procesos as [$proceso, $pipes]) {
                if (is_resource($proceso)) {
                    proc_terminate($proceso);
                    proc_close($proceso);
                }
            }
        }

        $this->assertDatabaseCount('persona_unidad_vinculos', 1);
        $this->assertDatabaseCount('contrato_incorporaciones', 1);
        $this->assertDatabaseCount('contrato_formalizaciones', 1);
        $this->assertDatabaseCount('reservas_contrato_persona_activas', 0);
        $this->assertDatabaseCount('reservas_contrato_persona', 1);
        $this->assertDatabaseHas('reservas_contrato_respaldo_activas', ['respaldo_id' => $otro->respaldo_id, 'asignacion_id' => $otro->asignacion_id]);
        $this->assertNull($otro->fresh()->candidato_persona_id);
        $this->assertSame('INCORPORADA', $this->contrato->fresh()->tramite->estadoTramite->codigo);
        $this->assertSame(1, $this->contrato->tramite->historial()->where('action_code', 'CONFIRMAR_INCORPORACION')->count());
    }

    private function esperarPersona(int $conexion): void
    {
        $limite = microtime(true) + 12;
        do {
            $espera = DB::selectOne('SELECT req.OBJECT_NAME AS tabla FROM performance_schema.data_lock_waits w '
                .'JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID '
                .'JOIN performance_schema.data_locks req ON req.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID '
                .'WHERE t.PROCESSLIST_ID = ? AND req.OBJECT_SCHEMA = ? AND req.OBJECT_NAME = ? LIMIT 1',
                [$conexion, DB::connection()->getDatabaseName(), 'personas']);
            if ($espera !== null) {
                $this->assertSame('personas', $espera->tabla);

                return;
            }
            usleep(20000);
        } while (microtime(true) < $limite);
        $this->fail('No se observó contención sobre la persona candidata.');
    }

    private function otroContrato(): ContratoRespaldo
    {
        $origen = Persona::query()->create(['rut' => '79000000-0', 'nombres' => 'Origen alterno ficticio', 'active' => true]);
        $base = $this->contrato->respaldo->tramite;
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-F6-COMPETIDOR',
            'tipo_tramite_id' => $base->tipo_tramite_id, 'estado_tramite_id' => EstadoTramite::query()
                ->where('tipo_tramite_id', $base->tipo_tramite_id)->where('codigo', 'DISPONIBLE')->sole()->id,
            'created_by' => $this->gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $origen->id,
            'unidad_origen_id' => $this->unidad->id, 'fecha_desde' => '2027-01-08', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $this->gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);
        $asignacion = app(GestionarSolicitudesRespaldo::class)->asignar($this->gp, $respaldo->fresh(), null,
            $this->unidad->id, '2027-01-08', '2027-01-10', 'Prueba concurrente de períodos');

        return app(GestionarContratosRespaldo::class)->crear($this->solicitante, $asignacion);
    }
}
