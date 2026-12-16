<?php

use App\Actions\Respaldos\AdministrarRespaldo;
use App\Models\RespaldoAdministrativo;
use App\Models\SolicitudContrato;
use App\Models\TramiteAusencia;
use App\Models\User;
use App\Services\Respaldos\EscriturasPeriodosTransitorios;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $database, $accion] = $argv;
if (! str_starts_with($database, 'gestion_rrhh_f2_test_')) {
    fwrite(STDERR, "Solo se admiten bases aisladas Fase 2.\n");
    exit(2);
}

config(['database.connections.mysql.database' => $database, 'database.default' => 'mysql']);
config(['filesystems.disks.private.root' => storage_path('framework/testing/disks/'.$database)]);
DB::purge('mysql');
if (app()->environment() !== 'testing'
    || DB::connection()->getDatabaseName() !== $database
    || ! str_starts_with(DB::connection()->selectOne('select version() as version')->version, '8.4.')) {
    fwrite(STDERR, "Entorno MySQL QA no aislado o versión no admitida.\n");
    exit(2);
}
if (in_array('--hold-lock', $argv, true)) {
    DB::listen(function ($query): void {
        if (preg_match('/from [`"]?personas[`"]?.*for update/i', $query->sql)) {
            fwrite(STDOUT, "LOCKED\n");
            fflush(STDOUT);
            $entrada = [STDIN];
            $salida = [];
            $errores = [];
            if (stream_select($entrada, $salida, $errores, 20) !== 1 || trim((string) fgets(STDIN)) !== 'RELEASE') {
                throw new RuntimeException('El controlador no liberó el bloqueo.');
            }
        }
    });
}
fwrite(STDOUT, 'CONN:'.DB::selectOne('select connection_id() as id')->id."\n");
fwrite(STDOUT, "START\n");
fflush(STDOUT);

try {
    if ($accion === 'interno') {
        $actor = User::query()->findOrFail((int) $argv[4]);
        $resultado = app(AdministrarRespaldo::class)->registrarInterno(TramiteAusencia::query()->findOrFail((int) $argv[3]), $actor);
    } elseif ($accion === 'externo') {
        [$personaId, $unidadId, $desde, $hasta] = array_slice($argv, 3, 4);
        $actor = User::query()->findOrFail((int) $argv[7]);
        $resultado = app(AdministrarRespaldo::class)->proponerExterno([
            'funcionario_origen_id' => (int) $personaId, 'unidad_origen_id' => (int) $unidadId,
            'fecha_desde' => $desde, 'fecha_hasta' => $hasta, 'referencia_acto' => 'QA-F2',
            'emisor_acto' => 'QA ficticia', 'fecha_acto' => '2026-12-01', 'fundamento' => 'Prueba concurrente',
        ], UploadedFile::fake()->create('acto.pdf', 8, 'application/pdf'), $actor);
    } elseif ($accion === 'v3') {
        [$solicitudId, $actorId, $personaId, $unidadId, $desde, $hasta] = array_slice($argv, 3, 6);
        $resultado = app(EscriturasPeriodosTransitorios::class)->registrarRespaldo(
            SolicitudContrato::query()->findOrFail((int) $solicitudId), User::query()->findOrFail((int) $actorId),
            ['funcionario_origen_id' => (int) $personaId, 'unidad_origen_id' => (int) $unidadId,
                'fecha_desde' => $desde, 'fecha_hasta' => $hasta, 'motivo' => 'QA ficticia'],
        );
    } elseif ($accion === 'correccion') {
        [$respaldoId, $actorId, $personaId, $unidadId, $desde, $hasta] = array_slice($argv, 3, 6);
        $actor = User::query()->findOrFail((int) $actorId);
        app(AdministrarRespaldo::class)->proponerCorreccion(RespaldoAdministrativo::query()->findOrFail((int) $respaldoId), $actor, [
            'funcionario_origen_id' => (int) $personaId, 'unidad_origen_id' => (int) $unidadId,
            'fecha_desde' => $desde, 'fecha_hasta' => $hasta, 'referencia_acto' => 'QA-F2-RECT',
            'emisor_acto' => 'QA ficticia', 'fecha_acto' => '2026-12-01', 'fundamento' => 'Rectificación concurrente',
            'motivo_correccion' => 'QA ficticia',
        ], UploadedFile::fake()->create('rectificacion.pdf', 8, 'application/pdf'));
        $resultado = RespaldoAdministrativo::query()->findOrFail((int) $respaldoId);
    } elseif ($accion === 'autorizar') {
        $actor = User::query()->findOrFail((int) $argv[4]);
        $resultado = RespaldoAdministrativo::query()->findOrFail((int) $argv[3]);
        app(AdministrarRespaldo::class)->decidirExterno($resultado, $actor, true, null);
    } else {
        throw new RuntimeException('Acción desconocida.');
    }

    fwrite(STDOUT, 'OK:'.$resultado->id."\n");
} catch (ValidationException|AuthorizationException) {
    fwrite(STDOUT, "CONFLICT\n");
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage()."\n");
    exit(2);
}
