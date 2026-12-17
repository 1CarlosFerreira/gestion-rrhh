<?php

namespace Tests\Feature;

use App\Actions\Respaldos\AdministrarRespaldo;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Models\EstadoTramite;
use App\Models\Persona;
use App\Models\RespaldoAdministrativo;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\UnidadOrganizacional;
use App\Models\UnidadResponsable;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use App\Services\Respaldos\AutoridadRespaldoService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SolicitudesRespaldoMysqlConcurrenciaTest extends TestCase
{
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $db = getenv('RRHH_MYSQL_F3_TEST_DATABASE');
        if (! is_string($db) || ! str_starts_with($db, 'gestion_rrhh_f3_test_')) {
            $this->markTestSkipped('Requiere esquema MySQL QA exclusivo de Fase 3.');
        }
        $config = config('database.connections.mysql');
        $config['database'] = $db;
        config(['database.connections.mysql_f3' => $config, 'database.default' => 'mysql_f3']);
        DB::purge('mysql_f3');
        $this->assertSame($db, DB::connection()->getDatabaseName());
        $this->assertSame('testing', app()->environment());
        $this->assertStringStartsWith('8.4.', DB::selectOne('select version() as v')->v);
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('respaldo_asignaciones_activas'));
    }

    protected function tearDown(): void
    {
        foreach ($this->workers as $worker) {
            if (is_resource($worker['process'])) {
                proc_terminate($worker['process']);
                foreach ($worker['pipes'] as $pipe) {
                    fclose($pipe);
                }
                proc_close($worker['process']);
            }
        }
        parent::tearDown();
    }

    public function test_exclusion_real_mismo_respaldo_y_saldo_solicitud(): void
    {
        $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->sole();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $solicitante = User::factory()->create(['active' => true]);
        $solicitante->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $solicitante->id, 'unidad_organizacional_id' => $unidad->id,
            'alcance' => 'SOLO_UNIDAD', 'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $gp->id]);
        $accion = app(GestionarSolicitudesRespaldo::class);
        $solicitud = $accion->crear($solicitante, ['unidad_solicitante_id' => $unidad->id,
            'unidad_receptora_id' => $unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'cantidad' => 1, 'justificacion' => 'QA concurrencia ficticia']);
        $accion->transitar($solicitud, $solicitante, 'ENVIAR');
        $secuencia = DB::table('personas')->count();
        [$primero, $persona1] = $this->respaldo($gp, $unidad, (string) (80000000 + $secuencia).'-5');
        [$segundo] = $this->respaldo($gp, $unidad, (string) (81000000 + $secuencia).'-2');

        // Dos workers esperan el mismo bloqueo de persona antes de competir por el respaldo.
        DB::beginTransaction();
        DB::table('personas')->where('id', $persona1->id)->lockForUpdate()->first();
        $a = $this->iniciar($primero->id, $solicitud->id, $gp->id, $unidad->id);
        $b = $this->iniciar($primero->id, $solicitud->id, $gp->id, $unidad->id);
        $this->esperarBloqueo($this->workers[$a]['conn'], 'personas');
        DB::commit();
        $resultados = [$this->terminar($a), $this->terminar($b)];
        sort($resultados);
        $this->assertSame(['CONFLICT', 'OK'], $resultados);
        $this->assertSame(1, DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $primero->id)->count());
        $this->assertSame(1, $solicitud->saldoPendiente() === 0 ? 1 : 0);
        $this->assertSame('ATENDIDA', $solicitud->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame(1, DB::table('respaldo_asignaciones')->where('respaldo_id', $primero->id)->count());

        // Liberar devuelve saldo. Los dos respaldos compiten por la última unidad.
        $asignacion = $primero->asignaciones()->sole();
        $accion->liberar($gp, $asignacion, 'Reasignación de prueba');
        $this->assertSame(1, $solicitud->saldoPendiente());
        DB::beginTransaction();
        DB::table('solicitudes_respaldo')->where('id', $solicitud->id)->lockForUpdate()->first();
        $c = $this->iniciar($primero->id, $solicitud->id, $gp->id, $unidad->id);
        $d = $this->iniciar($segundo->id, $solicitud->id, $gp->id, $unidad->id);
        $this->esperarBloqueo($this->workers[$c]['conn'], 'solicitudes_respaldo');
        DB::commit();
        $resultados = [$this->terminar($c), $this->terminar($d)];
        sort($resultados);
        $this->assertSame(['CONFLICT', 'OK'], $resultados);
        $this->assertSame(1, $solicitud->cantidadAsignada());
        $this->assertSame(0, $solicitud->saldoPendiente());
        $this->assertSame(1, DB::table('respaldo_asignaciones_activas')->whereIn('respaldo_id', [$primero->id, $segundo->id])->count());
    }

    public function test_asignacion_confirmada_primero_impide_promover_correccion_incompatible(): void
    {
        $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->sole();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        [$respaldo, $persona] = $this->respaldo($gp, $unidad, (string) (82000000 + DB::table('personas')->count()).'-K');
        $versionInicial = $respaldo->version_vigente_id;

        DB::beginTransaction();
        DB::table('personas')->where('id', $persona->id)->lockForUpdate()->first();
        $worker = $this->iniciar($respaldo->id, 0, $gp->id, $unidad->id);
        $this->esperarBloqueo($this->workers[$worker]['conn'], 'personas');
        DB::commit();
        $this->assertSame('OK', $this->terminar($worker));

        $jefatura = $this->proponerCorreccion($respaldo, $gp, $unidad, '2027-01-09');
        $historialAntes = $respaldo->tramite->historial()->count();
        $worker = $this->iniciar($respaldo->id, 0, $jefatura->id, $unidad->id, 'approve');
        $this->assertSame('CONFLICT', $this->terminar($worker));
        $this->assertSame($versionInicial, $respaldo->fresh()->version_vigente_id);
        $this->assertNotNull($respaldo->fresh()->correccionPendiente);
        $this->assertSame($historialAntes, $respaldo->tramite->historial()->count());
        $this->assertSame('DISPONIBLE', $respaldo->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame(1, $respaldo->asignaciones()->whereNull('liberado_at')->count());
        $this->assertSame(1, DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $respaldo->id)->count());
        $this->assertSame($versionInicial, $respaldo->asignaciones()->sole()->version_id);
    }

    public function test_correccion_confirmada_primero_obliga_revalidar_periodo_de_asignacion(): void
    {
        $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->sole();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        [$respaldo, $persona] = $this->respaldo($gp, $unidad, (string) (83000000 + DB::table('personas')->count()).'-7');
        $versionInicial = $respaldo->version_vigente_id;
        $jefatura = $this->proponerCorreccion($respaldo, $gp, $unidad, '2027-01-09');

        DB::beginTransaction();
        DB::table('personas')->where('id', $persona->id)->lockForUpdate()->first();
        $worker = $this->iniciar($respaldo->id, 0, $jefatura->id, $unidad->id, 'approve');
        $this->esperarBloqueo($this->workers[$worker]['conn'], 'personas');
        $asignacionWorker = $this->iniciar($respaldo->id, 0, $gp->id, $unidad->id);
        $this->esperarBloqueo($this->workers[$asignacionWorker]['conn'], 'personas');
        DB::commit();
        $this->assertSame('OK', $this->terminar($worker));
        $versionNueva = $respaldo->fresh()->version_vigente_id;
        $this->assertNotSame($versionInicial, $versionNueva);
        $this->assertNull($respaldo->fresh()->correccionPendiente);
        $historialAntes = $respaldo->tramite->historial()->count();
        $this->assertSame('CONFLICT', $this->terminar($asignacionWorker));
        $this->assertSame($versionNueva, $respaldo->fresh()->version_vigente_id);
        $this->assertSame($historialAntes, $respaldo->tramite->historial()->count());
        $this->assertSame('DISPONIBLE', $respaldo->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame(0, $respaldo->asignaciones()->count());
        $this->assertSame(0, DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $respaldo->id)->count());
    }

    private function proponerCorreccion(RespaldoAdministrativo $respaldo, User $gp, UnidadOrganizacional $unidad, string $hasta): User
    {
        $version = $respaldo->vigente()->sole();
        app(AdministrarRespaldo::class)->proponerCorreccion($respaldo, $gp, [
            'funcionario_origen_id' => $version->funcionario_origen_id,
            'unidad_origen_id' => $unidad->id,
            'fecha_desde' => '2027-01-01', 'fecha_hasta' => $hasta,
            'referencia_acto' => 'RECT-F3-QA', 'emisor_acto' => 'Unidad ficticia',
            'fecha_acto' => '2026-12-01', 'fundamento' => 'Rectificación ficticia',
            'motivo_correccion' => 'Ajuste ficticio',
        ], UploadedFile::fake()->create('rectificacion.pdf', 8, 'application/pdf'));
        $autoridadExistente = app(AutoridadRespaldoService::class)->resolver();
        if ($autoridadExistente !== null) {
            return $autoridadExistente->persona->user;
        }
        $jefatura = User::factory()->create(['active' => true]);
        $persona = Persona::query()->create(['rut' => (string) (84000000 + $respaldo->id).'-4', 'nombres' => 'Jefatura ficticia', 'active' => true]);
        $jefatura->update(['persona_id' => $persona->id]);
        $jefatura->assignRole('Gestión de Personas', 'Jefatura GP');
        UnidadResponsable::query()->create(['unidad_organizacional_id' => $unidad->id,
            'persona_id' => $persona->id, 'tipo' => 'TITULAR',
            'vigente_desde' => today()->subDay()->toDateString(),
            'puede_aprobar' => true, 'created_by' => $gp->id]);

        return $jefatura;
    }

    private function respaldo(User $gp, UnidadOrganizacional $unidad, string $rut): array
    {
        $persona = Persona::query()->create(['rut' => $rut, 'nombres' => 'Origen ficticio', 'active' => true]);
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'DISPONIBLE')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'F3-'.Str::random(12),
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'created_by' => $gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $persona->id,
            'unidad_origen_id' => $unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);

        return [$respaldo, $persona];
    }

    private function iniciar(int $respaldo, int $solicitud, int $gp, int $unidad, string $operacion = 'assign'): int
    {
        $proceso = proc_open(['php', base_path('tests/Support/asignacion_f3_mysql_worker.php'), getenv('RRHH_MYSQL_F3_TEST_DATABASE'),
            $respaldo, $solicitud, $gp, $unidad, $operacion], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
        $this->assertIsResource($proceso);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $i = count($this->workers);
        $this->workers[$i] = ['process' => $proceso, 'pipes' => $pipes, 'buffer' => '', 'error' => '', 'conn' => 0];
        $line = $this->linea($i);
        $this->assertStringStartsWith('CONN:', $line);
        $this->workers[$i]['conn'] = (int) substr($line, 5);

        return $i;
    }

    private function esperarBloqueo(int $conexion, string $tabla): void
    {
        $limite = microtime(true) + 12;
        do {
            $espera = DB::selectOne('SELECT req.OBJECT_NAME AS tabla FROM performance_schema.data_lock_waits w '
                .'JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID '
                .'JOIN performance_schema.data_locks req ON req.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID '
                .'WHERE t.PROCESSLIST_ID = ? AND req.OBJECT_SCHEMA = ? AND req.OBJECT_NAME = ? LIMIT 1',
                [$conexion, DB::connection()->getDatabaseName(), $tabla]);
            if ($espera !== null) {
                $this->assertSame($tabla, $espera->tabla);

                return;
            }
            usleep(20000);
        } while (microtime(true) < $limite);
        $this->fail('No se observó espera real en '.$tabla);
    }

    private function linea(int $i): string
    {
        $limite = microtime(true) + 15;
        do {
            $this->workers[$i]['buffer'] .= (string) stream_get_contents($this->workers[$i]['pipes'][1]);
            $this->workers[$i]['error'] .= (string) stream_get_contents($this->workers[$i]['pipes'][2]);
            if (($pos = strpos($this->workers[$i]['buffer'], "\n")) !== false) {
                $line = substr($this->workers[$i]['buffer'], 0, $pos);
                $this->workers[$i]['buffer'] = substr($this->workers[$i]['buffer'], $pos + 1);

                return trim($line);
            }
            usleep(10000);
        } while (microtime(true) < $limite);
        $this->fail('Worker sin respuesta: '.$this->workers[$i]['error']);
    }

    private function terminar(int $i): string
    {
        $line = $this->linea($i);
        $this->assertContains($line, ['OK', 'CONFLICT'], $this->workers[$i]['error']);
        $limite = microtime(true) + 10;
        do {
            $estado = proc_get_status($this->workers[$i]['process']);
            if (! $estado['running']) {
                $this->workers[$i]['error'] .= (string) stream_get_contents($this->workers[$i]['pipes'][2]);
                $this->assertSame(0, $estado['exitcode'], $this->workers[$i]['error']);
                foreach ($this->workers[$i]['pipes'] as $pipe) {
                    fclose($pipe);
                }
                proc_close($this->workers[$i]['process']);
                unset($this->workers[$i]);

                return $line;
            }
            usleep(10000);
        } while (microtime(true) < $limite);
        $this->fail('Worker no terminó: '.$this->workers[$i]['error']);
    }
}
