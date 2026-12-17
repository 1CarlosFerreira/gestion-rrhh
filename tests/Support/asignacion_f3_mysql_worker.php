<?php

use App\Actions\Respaldos\AdministrarRespaldo;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Models\RespaldoAdministrativo;
use App\Models\SolicitudRespaldo;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $database, $respaldoId, $solicitudId, $actorId, $unidadId] = $argv;
$operation = $argv[6] ?? 'assign';
if (! str_starts_with($database, 'gestion_rrhh_f3_test_') || app()->environment() !== 'testing') {
    fwrite(STDERR, "Entorno QA Fase 3 requerido.\n");
    exit(2);
}
config(['database.connections.mysql.database' => $database, 'database.default' => 'mysql']);
DB::purge('mysql');
if (DB::connection()->getDatabaseName() !== $database || ! str_starts_with(DB::selectOne('select version() as v')->v, '8.4.')) {
    fwrite(STDERR, "MySQL QA no aislado.\n");
    exit(2);
}
fwrite(STDOUT, 'CONN:'.DB::selectOne('select connection_id() as id')->id."\n");
fflush(STDOUT);
try {
    if ($operation === 'approve') {
        app(AdministrarRespaldo::class)->decidirCorreccion(
            RespaldoAdministrativo::query()->findOrFail((int) $respaldoId),
            User::query()->findOrFail((int) $actorId), true, null
        );
    } else {
        app(GestionarSolicitudesRespaldo::class)->asignar(
            User::query()->findOrFail((int) $actorId),
            RespaldoAdministrativo::query()->findOrFail((int) $respaldoId),
            $solicitudId === '0' ? null : SolicitudRespaldo::query()->findOrFail((int) $solicitudId),
            (int) $unidadId, '2027-01-01', '2027-01-10', 'Asignación concurrente ficticia'
        );
    }
    fwrite(STDOUT, "OK\n");
} catch (ValidationException|AuthorizationException) {
    fwrite(STDOUT, "CONFLICT\n");
} catch (Throwable $e) {
    fwrite(STDERR, $e::class.': '.$e->getMessage()."\n");
    exit(2);
}
