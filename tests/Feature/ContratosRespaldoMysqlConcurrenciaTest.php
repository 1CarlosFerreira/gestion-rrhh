<?php

namespace Tests\Feature;

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Models\CalidadContractual;
use App\Models\EstadoTramite;
use App\Models\Estamento;
use App\Models\Persona;
use App\Models\RespaldoAdministrativo;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContratosRespaldoMysqlConcurrenciaTest extends TestCase
{
    private array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('RRHH_MYSQL_F4_TEST_DATABASE');
        if (! is_string($database) || ! str_starts_with($database, 'gestion_rrhh_f4_test_')) {
            $this->markTestSkipped('Requiere esquema MySQL 8.4 QA exclusivo de Fase 4.');
        }
        $config = config('database.connections.mysql');
        $config['database'] = $database;
        config(['database.connections.mysql_f4' => $config, 'database.default' => 'mysql_f4']);
        DB::purge('mysql_f4');
        $this->assertSame($database, DB::connection()->getDatabaseName());
        $this->assertSame('testing', app()->environment());
        $this->assertStringStartsWith('8.4.', DB::selectOne('select version() as v')->v);
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('reservas_contrato_respaldo_activas'));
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

    public function test_crear_contrato_primero_bloquea_liberacion_concurrente(): void
    {
        [$gp, $solicitante, $unidad] = $this->actores();
        [$asignacion, $origen] = $this->asignacion($gp, $unidad);
        DB::beginTransaction();
        DB::table('personas')->where('id', $origen->id)->lockForUpdate()->first();
        $crear = $this->iniciar('create', $asignacion->id, $solicitante->id);
        $this->esperarBloqueo($this->workers[$crear]['conn'], 'personas');
        $liberar = $this->iniciar('release', $asignacion->id, $gp->id);
        $this->esperarBloqueo($this->workers[$liberar]['conn'], 'personas');
        DB::commit();
        $this->assertSame('OK', $this->terminar($crear));
        $this->assertSame('CONFLICT', $this->terminar($liberar));
        $this->assertSame(1, DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $asignacion->respaldo_id)->count());
        $this->assertSame(1, DB::table('respaldo_asignaciones_activas')->where('asignacion_id', $asignacion->id)->count());
        $this->assertNull($asignacion->fresh()->liberado_at);
    }

    public function test_liberacion_confirmada_primero_impide_borrador_parcial(): void
    {
        [$gp, $solicitante, $unidad] = $this->actores();
        [$asignacion, $origen] = $this->asignacion($gp, $unidad);
        DB::beginTransaction();
        DB::table('personas')->where('id', $origen->id)->lockForUpdate()->first();
        $liberar = $this->iniciar('release', $asignacion->id, $gp->id);
        $this->esperarBloqueo($this->workers[$liberar]['conn'], 'personas');
        $crear = $this->iniciar('create', $asignacion->id, $solicitante->id);
        $this->esperarBloqueo($this->workers[$crear]['conn'], 'personas');
        DB::commit();
        $this->assertSame('OK', $this->terminar($liberar));
        $this->assertSame('CONFLICT', $this->terminar($crear));
        $this->assertSame(0, DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $asignacion->respaldo_id)->count());
        $this->assertSame(0, DB::table('contratos_respaldo')->where('asignacion_id', $asignacion->id)->count());
        $this->assertNotNull($asignacion->fresh()->liberado_at);
    }

    public function test_dos_contratos_compiten_por_misma_persona_y_periodo(): void
    {
        [$gp, $solicitante, $unidad] = $this->actores();
        [$primera] = $this->asignacion($gp, $unidad);
        [$segunda] = $this->asignacion($gp, $unidad);
        $accion = app(GestionarContratosRespaldo::class);
        $contrato1 = $accion->crear($solicitante, $primera);
        $contrato2 = $accion->crear($solicitante, $segunda);
        $candidato = Persona::query()->create(['rut' => (string) (78000000 + DB::table('personas')->count()).'-1',
            'nombres' => 'Candidato concurrente ficticio', 'active' => true]);
        DB::beginTransaction();
        DB::table('personas')->where('id', $candidato->id)->lockForUpdate()->first();
        $extra = [$candidato->id, Estamento::query()->where('activo', true)->value('id'), CalidadContractual::query()->where('activo', true)->value('id')];
        $a = $this->iniciar('candidate', $contrato1->id, $solicitante->id, $extra);
        $b = $this->iniciar('candidate', $contrato2->id, $solicitante->id, $extra);
        $this->esperarBloqueo($this->workers[$a]['conn'], 'personas');
        $this->esperarBloqueo($this->workers[$b]['conn'], 'personas');
        DB::commit();
        $resultados = [$this->terminar($a), $this->terminar($b)];
        sort($resultados);
        $this->assertSame(['CONFLICT', 'OK'], $resultados);
        $this->assertSame(1, DB::table('reservas_contrato_persona')->where('persona_id', $candidato->id)->whereNull('liberado_at')->count());
        $this->assertSame(1, DB::table('reservas_contrato_persona_activas')
            ->whereIn('contrato_id', [$contrato1->id, $contrato2->id])->count());
        $this->assertSame(2, DB::table('reservas_contrato_respaldo')->whereIn('contrato_id', [$contrato1->id, $contrato2->id])
            ->whereNull('liberado_at')->count());
    }

    public function test_cancelacion_gp_y_liberacion_ordinaria_no_dejan_reservas_parciales(): void
    {
        [$gp, $solicitante, $unidad] = $this->actores();
        [$asignacion, $origen] = $this->asignacion($gp, $unidad);
        $contrato = app(GestionarContratosRespaldo::class)->crear($solicitante, $asignacion);
        DB::beginTransaction();
        DB::table('personas')->where('id', $origen->id)->lockForUpdate()->first();
        $cancelar = $this->iniciar('cancel', $contrato->id, $gp->id);
        $this->esperarBloqueo($this->workers[$cancelar]['conn'], 'personas');
        $liberar = $this->iniciar('release', $asignacion->id, $gp->id);
        $this->esperarBloqueo($this->workers[$liberar]['conn'], 'personas');
        DB::commit();
        $this->assertSame('OK', $this->terminar($cancelar));
        $this->assertSame('CONFLICT', $this->terminar($liberar));
        $this->assertSame('CANCELADA', $contrato->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame(0, DB::table('reservas_contrato_respaldo_activas')->where('asignacion_id', $asignacion->id)->count());
        $this->assertSame(0, DB::table('respaldo_asignaciones_activas')->where('asignacion_id', $asignacion->id)->count());
        $this->assertNotNull($asignacion->fresh()->liberado_at);
        $this->assertSame(1, DB::table('reservas_contrato_respaldo')->where('contrato_id', $contrato->id)->whereNotNull('liberado_at')->count());
    }

    private function actores(): array
    {
        $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->sole();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $solicitante = User::factory()->create(['active' => true]);
        $solicitante->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $solicitante->id, 'unidad_organizacional_id' => $unidad->id,
            'alcance' => 'SOLO_UNIDAD', 'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $gp->id]);

        return [$gp, $solicitante, $unidad];
    }

    private function asignacion(User $gp, UnidadOrganizacional $unidad): array
    {
        $origen = Persona::query()->create(['rut' => (string) (79000000 + DB::table('personas')->count()).'-2',
            'nombres' => 'Origen concurrente ficticio', 'active' => true]);
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'DISPONIBLE')->sole();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'F4-'.Str::random(12),
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'created_by' => $gp->id]);
        $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
        $version = $respaldo->versiones()->create(['numero' => 1, 'funcionario_origen_id' => $origen->id,
            'unidad_origen_id' => $unidad->id, 'fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-01-10',
            'registrado_por' => $gp->id]);
        $respaldo->update(['version_vigente_id' => $version->id]);
        $asignacion = app(GestionarSolicitudesRespaldo::class)->asignar($gp, $respaldo->fresh(), null, $unidad->id,
            '2027-01-01', '2027-01-10', 'Asignación de concurrencia ficticia');

        return [$asignacion, $origen];
    }

    private function iniciar(string $operacion, int $id, int $actorId, array $extra = []): int
    {
        $proceso = proc_open(['php', base_path('tests/Support/contrato_f4_mysql_worker.php'), getenv('RRHH_MYSQL_F4_TEST_DATABASE'),
            $operacion, $id, $actorId, ...$extra], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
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
