<?php

namespace Tests\Feature;

use App\Actions\Respaldos\AdministrarRespaldo;
use App\Enums\ContextoAutoridadInstitucional;
use App\Enums\ModalidadSolicitudContrato;
use App\Models\EstadoTramite;
use App\Models\Persona;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAdministrativoVersion;
use App\Models\SolicitudContrato;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Models\UnidadResponsable;
use App\Models\User;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class BancoRespaldosMysqlConcurrenciaTest extends TestCase
{
    private User $gp;

    private UnidadOrganizacional $unidad;

    /** @var array<int, array{process: resource, pipes: array, stdout: string, stderr: string, connection: int}> */
    private array $workers = [];

    protected function tearDown(): void
    {
        $this->limpiarWorkers();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('RRHH_MYSQL_TEST_DATABASE');
        if (! is_string($database) || ! str_starts_with($database, 'gestion_rrhh_f2_test_')) {
            $this->markTestSkipped('Requiere base MySQL 8.4 aislada y vacía autorizada para Fase 2.');
        }
        $config = config('database.connections.mysql');
        $config['database'] = $database;
        config(['database.connections.mysql_f2' => $config, 'database.default' => 'mysql_f2']);
        config(['filesystems.disks.private.root' => storage_path('framework/testing/disks/'.$database)]);
        DB::purge('mysql_f2');
        $this->assertSame($database, DB::connection()->getDatabaseName());
        $this->assertSame('testing', app()->environment());
        $this->assertSame('8.4', substr(DB::connection()->selectOne('select version() as version')->version, 0, 3));
        $this->assertSame([], DB::select('show tables'), 'La base QA debe comenzar vacía.');
        $this->assertSame([], Storage::disk('private')->allFiles(), 'El storage QA aislado debe comenzar vacío.');
        Artisan::call('migrate', ['--database' => 'mysql_f2', '--force' => true]);
        $this->seed();
        $this->gp = User::factory()->create(['active' => true]);
        $this->gp->assignRole('Gestión de Personas');
        $this->unidad = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->sole();
    }

    private function comprobarAmbosOrdenesDeAdquisicion(): void
    {
        $personaBanco = $this->persona('81000006-6');
        $ausencia = $this->ausencia($personaBanco, '2027-05-01', '2027-05-10');
        $solicitudBanco = $this->solicitud($personaBanco);
        $this->assertSame(['OK', 'CONFLICT'], $this->carreraOrdenada($personaBanco->id,
            ['interno', $ausencia->id, $this->gp->id],
            ['v3', $solicitudBanco->id, $this->gp->id, $personaBanco->id, $this->unidad->id, '2027-05-10', '2027-05-15']));
        $this->assertSame(1, RespaldoAdministrativo::query()->where('tramite_ausencia_id', $ausencia->id)->count());
        $this->assertSame(0, DB::table('respaldo_transitorio_versiones')->where('funcionario_origen_id', $personaBanco->id)->count());
        $respaldoBanco = RespaldoAdministrativo::query()->where('tramite_ausencia_id', $ausencia->id)->sole();
        $this->assertSame('DISPONIBLE', $respaldoBanco->tramite->estadoTramite->codigo);
        $this->assertSame(1, $respaldoBanco->versiones()->count());
        $this->assertSame(1, $respaldoBanco->tramite->historial()->where('action_code', 'REGISTRAR_INTERNO')->count());
        $this->assertSame(0, DB::table('tramite_historial')->where('tramite_id', $solicitudBanco->tramite_id)->count());
        $this->assertSame(0, $respaldoBanco->tramite->adjuntos()->count(), 'Alta interna sin documentos.');
        $this->comprobarIntegridadPosterior();

        $personaV3 = $this->persona('81000007-7');
        $solicitudV3 = $this->solicitud($personaV3);
        $ausenciaV3 = $this->ausencia($personaV3, '2027-06-10', '2027-06-20');
        $this->assertSame(['OK', 'CONFLICT'], $this->carreraOrdenada($personaV3->id,
            ['v3', $solicitudV3->id, $this->gp->id, $personaV3->id, $this->unidad->id, '2027-06-01', '2027-06-10'],
            ['interno', $ausenciaV3->id, $this->gp->id]));
        $this->assertSame(0, RespaldoAdministrativo::query()->where('tramite_ausencia_id', $ausenciaV3->id)->count());
        $this->assertSame(1, DB::table('respaldo_transitorio_versiones')->where('funcionario_origen_id', $personaV3->id)->count());
        $this->assertSame(0, DB::table('tramite_historial')->where('tramite_id', $ausenciaV3->tramite_id)->count());
        $this->assertSame(0, DB::table('tramite_adjuntos')->where('tramite_id', $solicitudV3->tramite_id)->count(), 'Alta V3 sin documentos.');
        $this->comprobarIntegridadPosterior();
    }

    private function carreraOrdenada(int $personaId, array $primera, array $segunda): array
    {
        $primero = $this->iniciarWorker([...$primera, '--hold-lock']);
        try {
            $this->assertSame('LOCKED', $this->leerLinea($primero));
            $segundo = $this->iniciarWorker($segunda);
            $this->esperarBloqueo($this->workers[$segundo]['connection'], $this->workers[$primero]['connection'], $personaId);
            fwrite($this->workers[$primero]['pipes'][0], "RELEASE\n");
            fflush($this->workers[$primero]['pipes'][0]);

            return [$this->terminarWorker($primero), $this->terminarWorker($segundo)];
        } finally {
            $this->limpiarWorkers();
        }
    }

    private function esperarBloqueo(int $bloqueada, int $bloqueante, int $personaId): void
    {
        $limite = microtime(true) + 10;
        do {
            $bloqueo = DB::selectOne('SELECT req.OBJECT_SCHEMA AS esquema, req.OBJECT_NAME AS tabla, '
                .'req.INDEX_NAME AS indice, req.LOCK_TYPE AS tipo, req.LOCK_DATA AS registro, '
                .'blk.LOCK_DATA AS registro_bloqueante FROM performance_schema.data_lock_waits w '
                .'JOIN performance_schema.threads r ON r.THREAD_ID = w.REQUESTING_THREAD_ID '
                .'JOIN performance_schema.threads b ON b.THREAD_ID = w.BLOCKING_THREAD_ID '
                .'JOIN performance_schema.data_locks req ON req.ENGINE_LOCK_ID = w.REQUESTING_ENGINE_LOCK_ID '
                .'JOIN performance_schema.data_locks blk ON blk.ENGINE_LOCK_ID = w.BLOCKING_ENGINE_LOCK_ID '
                .'WHERE r.PROCESSLIST_ID = ? AND b.PROCESSLIST_ID = ? AND req.OBJECT_NAME = ? '
                .'AND req.INDEX_NAME = ? AND req.LOCK_TYPE = ? LIMIT 1',
                [$bloqueada, $bloqueante, 'personas', 'PRIMARY', 'RECORD']);
            if ($bloqueo !== null) {
                $this->assertSame((string) $personaId, (string) $bloqueo->registro);
                $this->assertSame((string) $personaId, (string) $bloqueo->registro_bloqueante);
                $this->assertSame(DB::connection()->getDatabaseName(), $bloqueo->esquema);
                fwrite(STDERR, "MYSQL-QA bloqueo: bloqueante={$bloqueante} bloqueada={$bloqueada} tabla={$bloqueo->tabla} indice={$bloqueo->indice} funcionario={$personaId}\n");

                return;
            }
            usleep(20000);
        } while (microtime(true) < $limite);
        $this->fail("Sin espera MySQL para funcionario {$personaId}: conexión {$bloqueada} tras {$bloqueante}.");
    }

    private function iniciarWorker(array $accion): int
    {
        $proceso = proc_open(['php', base_path('tests/Support/banco_respaldos_mysql_worker.php'), getenv('RRHH_MYSQL_TEST_DATABASE'), ...$accion],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path());
        $this->assertIsResource($proceso);
        foreach ($pipes as $pipe) {
            stream_set_blocking($pipe, false);
        }
        $indice = count($this->workers);
        $this->workers[$indice] = ['process' => $proceso, 'pipes' => $pipes, 'stdout' => '', 'stderr' => '', 'connection' => 0];
        $linea = $this->leerLinea($indice);
        $this->assertStringStartsWith('CONN:', $linea);
        $id = (int) substr($linea, 5);
        $this->assertGreaterThan(0, $id);
        $this->workers[$indice]['connection'] = $id;
        $this->assertSame('START', $this->leerLinea($indice));

        return $indice;
    }

    private function leerLinea(int $indice): string
    {
        $limite = microtime(true) + 10;
        do {
            $this->drenarWorker($indice);
            $posicion = strpos($this->workers[$indice]['stdout'], "\n");
            if ($posicion !== false) {
                $linea = substr($this->workers[$indice]['stdout'], 0, $posicion);
                $this->workers[$indice]['stdout'] = substr($this->workers[$indice]['stdout'], $posicion + 1);

                return trim($linea);
            }
            usleep(10000);
        } while (microtime(true) < $limite);
        $this->fail('Timeout de worker '.$indice.': '.$this->workers[$indice]['stderr']);
    }

    private function drenarWorker(int $indice): void
    {
        foreach ([1 => 'stdout', 2 => 'stderr'] as $descriptor => $campo) {
            $this->workers[$indice][$campo] .= (string) stream_get_contents($this->workers[$indice]['pipes'][$descriptor]);
        }
    }

    private function terminarWorker(int $indice): string
    {
        $salida = $this->leerLinea($indice);
        $limite = microtime(true) + 10;
        do {
            $this->drenarWorker($indice);
            $estado = proc_get_status($this->workers[$indice]['process']);
            if (! $estado['running']) {
                $codigo = $estado['exitcode'];
                $error = trim($this->workers[$indice]['stderr']);
                $this->limpiarWorker($indice);
                $this->assertSame(0, $codigo, $error);

                return str_starts_with($salida, 'OK:') ? 'OK' : $salida;
            }
            usleep(10000);
        } while (microtime(true) < $limite);
        $this->fail('Worker no finalizó: '.$indice.' '.$this->workers[$indice]['stderr']);
    }

    private function limpiarWorker(int $indice): void
    {
        if (! isset($this->workers[$indice])) {
            return;
        }
        $worker = $this->workers[$indice];
        unset($this->workers[$indice]);
        if (is_resource($worker['process'])) {
            if (proc_get_status($worker['process'])['running']) {
                proc_terminate($worker['process']);
                $limite = microtime(true) + 1;
                while (proc_get_status($worker['process'])['running'] && microtime(true) < $limite) {
                    usleep(10000);
                }
                if (proc_get_status($worker['process'])['running']) {
                    proc_terminate($worker['process'], 9);
                }
            }
            foreach ($worker['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_close($worker['process']);
        }
    }

    private function limpiarWorkers(): void
    {
        foreach (array_keys($this->workers) as $indice) {
            $this->limpiarWorker($indice);
        }
    }

    private function comprobarReintentoTrasDeadlockSimulado(): void
    {
        $persona = $this->persona('81000008-8');
        $intentos = 0;
        app(TransaccionPeriodosTransitorios::class)->ejecutar([$persona->id], function () use (&$intentos, $persona): void {
            $intentos++;
            DB::table('personas')->where('id', $persona->id)->update(['nombres' => 'Intento '.$intentos]);
            if ($intentos === 1) {
                DB::statement("SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = 'Deadlock QA simulado'");
            }
        });
        $this->assertSame(2, $intentos);
        $this->assertSame('Intento 2', $persona->fresh()->nombres);
    }

    public function test_altas_bidireccionales_y_correcciones_serializan_sin_escrituras_parciales(): void
    {
        $this->comprobarAmbosOrdenesDeAdquisicion();
        $this->comprobarReintentoTrasDeadlockSimulado();
        $personaA = $this->persona('81000001-1');
        $ausenciaA = $this->ausencia($personaA, '2027-01-01', '2027-01-10');
        $this->assertSame(['CONFLICT', 'OK'], $this->competir($personaA->id, [
            ['interno', $ausenciaA->id, $this->gp->id], ['interno', $ausenciaA->id, $this->gp->id],
        ]));
        $this->assertSame(1, RespaldoAdministrativo::query()->where('tramite_ausencia_id', $ausenciaA->id)->count());
        $respaldoA = RespaldoAdministrativo::query()->where('tramite_ausencia_id', $ausenciaA->id)->sole();
        $this->assertSame(1, $respaldoA->versiones()->count());
        $this->assertSame(1, $respaldoA->tramite->historial()->where('action_code', 'REGISTRAR_INTERNO')->count());
        $this->assertSame(0, $respaldoA->tramite->adjuntos()->count(), 'Alta interna sin documentos.');
        $this->comprobarIntegridadPosterior();

        $personaB = $this->persona('81000002-2');
        $this->assertSame(['CONFLICT', 'OK'], $this->competir($personaB->id, [
            ['externo', $personaB->id, $this->unidad->id, '2027-02-01', '2027-02-10', $this->gp->id],
            ['externo', $personaB->id, $this->unidad->id, '2027-02-10', '2027-02-20', $this->gp->id],
        ]));
        $this->assertSame(1, RespaldoAdministrativo::query()->whereHas('vigente', fn ($q) => $q->where('funcionario_origen_id', $personaB->id))->count());
        $respaldoB = RespaldoAdministrativo::query()->whereHas('vigente', fn ($q) => $q->where('funcionario_origen_id', $personaB->id))->sole();
        $this->assertSame('PENDIENTE_AUTORIZACION', $respaldoB->tramite->estadoTramite->codigo);
        $this->assertSame(1, $respaldoB->versiones()->count());
        $this->assertSame(1, $respaldoB->tramite->historial()->where('action_code', 'PROPONER_EXTERNO')->count());
        $this->assertSame(1, $respaldoB->tramite->adjuntos()->count());
        $this->comprobarIntegridadPosterior();

        $personaC = $this->persona('81000003-3');
        $ausenciaC = $this->ausencia($personaC, '2027-03-01', '2027-03-10');
        $solicitud = $this->solicitud($personaC);
        $this->assertSame(['CONFLICT', 'OK'], $this->competir($personaC->id, [
            ['interno', $ausenciaC->id, $this->gp->id],
            ['v3', $solicitud->id, $this->gp->id, $personaC->id, $this->unidad->id, '2027-03-05', '2027-03-15'],
        ]));
        $this->assertSame(1, RespaldoAdministrativo::query()->where('tramite_ausencia_id', $ausenciaC->id)->count()
            + DB::table('respaldo_transitorio_versiones')->where('funcionario_origen_id', $personaC->id)->count());
        $this->comprobarIntegridadPosterior();

        $personaD = $this->persona('81000004-4');
        $respaldo = app(AdministrarRespaldo::class)->proponerExterno($this->datos($personaD, '2027-04-01', '2027-04-20'),
            UploadedFile::fake()->create('acto.pdf', 8, 'application/pdf'), $this->gp);
        $jefe = $this->jefatura();
        $original = $respaldo->vigente->evidencia;
        $hashOriginal = $original->sha256;
        $this->assertSame(['CONFLICT', 'OK'], $this->competir($personaD->id, [
            ['autorizar', $respaldo->id, $jefe->id], ['autorizar', $respaldo->id, $jefe->id],
        ]));
        $this->assertSame('DISPONIBLE', $respaldo->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame(1, $respaldo->tramite->historial()->where('action_code', 'AUTORIZAR_EXTERNO')->count());
        $this->assertSame(1, $respaldo->versiones()->count());
        $this->assertSame(1, $respaldo->tramite->adjuntos()->count());
        $this->assertSame($hashOriginal, $original->fresh()->sha256);
        Storage::disk('private')->assertExists($original->storage_path);
        $this->comprobarIntegridadPosterior();
        $versionInicial = $respaldo->fresh()->version_vigente_id;
        $this->assertSame(['CONFLICT', 'OK'], $this->competir($personaD->id, [
            ['correccion', $respaldo->id, $this->gp->id, $personaD->id, $this->unidad->id, '2027-04-01', '2027-04-19'],
            ['correccion', $respaldo->id, $this->gp->id, $personaD->id, $this->unidad->id, '2027-04-01', '2027-04-18'],
        ]));
        $this->assertSame($versionInicial, $respaldo->fresh()->version_vigente_id);
        $this->assertSame(1, $respaldo->correccionPendiente()->count());
        $this->assertSame(2, $respaldo->versiones()->count());
        $this->assertSame('DISPONIBLE', $respaldo->tramite->fresh()->estadoTramite->codigo);
        $this->assertSame(1, $respaldo->tramite->historial()->where('action_code', 'PROPONER_CORRECCION_EXTERNA')->count());
        $this->assertSame(2, $respaldo->tramite->adjuntos()->count());
        $this->assertSame($hashOriginal, $original->fresh()->sha256);
        Storage::disk('private')->assertExists($original->storage_path);
        $this->comprobarIntegridadPosterior();
        $this->comprobarCompensacionTrasFallo($personaD);
    }

    private function comprobarCompensacionTrasFallo(Persona $persona): void
    {
        $tramites = DB::table('tramites')->count();
        $respaldos = DB::table('respaldos_administrativos')->count();
        $versiones = DB::table('respaldo_administrativo_versiones')->count();
        $adjuntos = DB::table('tramite_adjuntos')->count();
        $historial = DB::table('tramite_historial')->count();
        $archivos = Storage::disk('private')->allFiles('respaldos/evidencias');
        sort($archivos);
        RespaldoAdministrativoVersion::creating(fn () => throw new \RuntimeException('Fallo QA posterior a evidencia.'));
        try {
            app(AdministrarRespaldo::class)->proponerExterno($this->datos($persona, '2027-08-01', '2027-08-10'),
                UploadedFile::fake()->create('fallo.pdf', 8, 'application/pdf'), $this->gp);
            $this->fail('La escritura de versión debía fallar después del archivo y adjunto.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Fallo QA posterior a evidencia.', $exception->getMessage());
        }
        $this->assertSame($tramites, DB::table('tramites')->count());
        $this->assertSame($respaldos, DB::table('respaldos_administrativos')->count());
        $this->assertSame($versiones, DB::table('respaldo_administrativo_versiones')->count());
        $this->assertSame($adjuntos, DB::table('tramite_adjuntos')->count());
        $this->assertSame($historial, DB::table('tramite_historial')->count());
        $despues = Storage::disk('private')->allFiles('respaldos/evidencias');
        sort($despues);
        $this->assertSame($archivos, $despues, 'Se conservan los archivos legítimos y se compensa el archivo fallido.');
        $this->comprobarIntegridadPosterior();
    }

    private function comprobarIntegridadPosterior(): void
    {
        $this->assertSame(0, DB::table('tramites as t')->join('tipos_tramite as tipo', 'tipo.id', '=', 't.tipo_tramite_id')
            ->leftJoin('respaldos_administrativos as r', 'r.tramite_id', '=', 't.id')
            ->where('tipo.codigo', 'RESPALDO_ADMINISTRATIVO')->whereNull('r.id')->count());
        $this->assertSame(0, DB::table('respaldos_administrativos as r')
            ->leftJoin('tramites as t', 't.id', '=', 'r.tramite_id')->whereNull('t.id')->count());
        $this->assertSame(0, DB::table('respaldo_administrativo_versiones as v')
            ->leftJoin('respaldos_administrativos as r', 'r.id', '=', 'v.respaldo_id')->whereNull('r.id')->count());
        $this->assertSame(0, DB::table('respaldo_correcciones_pendientes as p')
            ->leftJoin('respaldos_administrativos as r', 'r.id', '=', 'p.respaldo_id')->whereNull('r.id')->count());
        $this->assertSame(0, DB::table('respaldo_correcciones_pendientes as p')
            ->join('respaldo_administrativo_versiones as propuesta', 'propuesta.id', '=', 'p.version_propuesta_id')
            ->join('respaldo_administrativo_versiones as base', 'base.id', '=', 'p.version_base_id')
            ->where(fn ($q) => $q->whereColumn('propuesta.respaldo_id', '!=', 'p.respaldo_id')
                ->orWhereColumn('base.respaldo_id', '!=', 'p.respaldo_id'))->count());
        $this->assertSame(0, DB::table('respaldos_administrativos as r')
            ->leftJoin('respaldo_administrativo_versiones as v', 'v.id', '=', 'r.version_vigente_id')
            ->where(fn ($q) => $q->whereNull('v.id')->orWhereColumn('v.respaldo_id', '!=', 'r.id'))->count());
        $this->assertSame(0, DB::table('tramite_adjuntos as a')
            ->leftJoin('tramites as t', 't.id', '=', 'a.tramite_id')->whereNull('t.id')->count());
        $this->assertSame(0, DB::table('respaldo_administrativo_versiones as v')
            ->join('respaldos_administrativos as r', 'r.id', '=', 'v.respaldo_id')
            ->join('tramite_adjuntos as a', 'a.id', '=', 'v.evidencia_adjunto_id')
            ->whereColumn('a.tramite_id', '!=', 'r.tramite_id')->count());
        foreach (DB::table('tramite_adjuntos')->pluck('storage_path') as $path) {
            Storage::disk('private')->assertExists($path);
        }
        $registrados = DB::table('tramite_adjuntos')->pluck('storage_path')->all();
        foreach (Storage::disk('private')->allFiles('respaldos/evidencias') as $path) {
            $this->assertContains($path, $registrados, 'Archivo físico sin adjunto registrado.');
        }
    }

    private function competir(int $personaId, array $acciones): array
    {
        DB::connection()->beginTransaction();
        $participantes = [];
        try {
            Persona::query()->lockForUpdate()->findOrFail($personaId);
            $bloqueante = (int) DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
            foreach ($acciones as $accion) {
                $participantes[] = $this->iniciarWorker($accion);
            }
            foreach ($participantes as $indice) {
                $this->esperarBloqueo($this->workers[$indice]['connection'], $bloqueante, $personaId);
            }
            DB::connection()->commit();
            $resultados = [];
            foreach ($participantes as $indice) {
                $resultados[] = $this->terminarWorker($indice);
            }
            sort($resultados);

            return $resultados;
        } finally {
            if (DB::connection()->transactionLevel() > 0) {
                DB::connection()->rollBack();
            }
            $this->limpiarWorkers();
        }
    }

    private function persona(string $rut): Persona
    {
        return Persona::query()->create(['rut' => $rut, 'nombres' => 'Persona ficticia', 'active' => true]);
    }

    private function ausencia(Persona $persona, string $desde, string $hasta): TramiteAusencia
    {
        $tipo = TipoTramite::query()->where('codigo', 'AUSENCIA')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'APROBADA')->sole();
        $tramite = $this->tramite($tipo, $estado);

        return TramiteAusencia::query()->create(['tramite_id' => $tramite->id, 'funcionario_id' => $persona->id,
            'unidad_dotacion_id' => $this->unidad->id, 'fecha_desde' => $desde, 'fecha_hasta' => $hasta,
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'justificacion' => 'QA ficticia']);
    }

    private function solicitud(Persona $persona): SolicitudContrato
    {
        $tipo = TipoTramite::query()->where('codigo', 'REEMPLAZO')->sole();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'BORRADOR')->sole();
        $tramite = $this->tramite($tipo, $estado);

        return SolicitudContrato::query()->forceCreate(['tramite_id' => $tramite->id, 'modalidad' => ModalidadSolicitudContrato::TRANSITORIA,
            'unidad_solicitante_id' => $this->unidad->id, 'autoridad_persona_id' => $persona->id,
            'autoridad_contexto' => ContextoAutoridadInstitucional::REGISTRO_SOLICITUD_CONTRATO,
            'autoridad_resuelta_at' => now(), 'unidad_origen_id' => $this->unidad->id, 'unidad_destino_id' => $this->unidad->id]);
    }

    private function tramite(TipoTramite $tipo, EstadoTramite $estado): Tramite
    {
        return Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'F2-'.Str::upper(Str::random(12)),
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
            'unidad_organizacional_id' => $this->unidad->id, 'created_by' => $this->gp->id]);
    }

    private function datos(Persona $persona, string $desde, string $hasta): array
    {
        return ['funcionario_origen_id' => $persona->id, 'unidad_origen_id' => $this->unidad->id,
            'fecha_desde' => $desde, 'fecha_hasta' => $hasta, 'referencia_acto' => 'QA-F2',
            'emisor_acto' => 'QA ficticia', 'fecha_acto' => '2026-12-01', 'fundamento' => 'QA ficticia'];
    }

    private function jefatura(): User
    {
        $persona = $this->persona('81000005-5');
        $user = User::factory()->create(['persona_id' => $persona->id, 'active' => true]);
        $user->assignRole('Gestión de Personas', 'Jefatura GP');
        UnidadResponsable::query()->create(['unidad_organizacional_id' => $this->unidad->id, 'persona_id' => $persona->id,
            'tipo' => 'TITULAR', 'vigente_desde' => today()->subDay()->toDateString(), 'puede_aprobar' => true, 'created_by' => $this->gp->id]);

        return $user;
    }
}
