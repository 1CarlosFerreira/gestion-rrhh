<?php

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarSolicitudesRespaldo;
use App\Models\ContratoRespaldo;
use App\Models\RespaldoAsignacion;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $database, $operacion, $id, $actorId] = $argv;
$extra = $argv[5] ?? null;
if (! str_starts_with($database, 'gestion_rrhh_f4_test_') || app()->environment() !== 'testing') {
    fwrite(STDERR, "Entorno QA Fase 4 requerido.\n");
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
    $actor = User::query()->findOrFail((int) $actorId);
    if ($operacion === 'create') {
        app(GestionarContratosRespaldo::class)->crear($actor, RespaldoAsignacion::query()->findOrFail((int) $id));
    } elseif ($operacion === 'release') {
        app(GestionarSolicitudesRespaldo::class)->liberar($actor, RespaldoAsignacion::query()->findOrFail((int) $id), 'Liberación concurrente ficticia');
    } elseif ($operacion === 'candidate') {
        $contrato = ContratoRespaldo::query()->findOrFail((int) $id);
        app(GestionarContratosRespaldo::class)->guardar($contrato, $actor, [
            'fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-08',
            'cargo' => 'Cargo ficticio', 'estamento_id' => (int) $argv[6],
            'calidad_contractual_id' => (int) $argv[7], 'jornada_horas' => 44,
            'candidato_persona_id' => (int) $extra,
        ]);
    } elseif ($operacion === 'cancel') {
        app(GestionarContratosRespaldo::class)->cancelar(ContratoRespaldo::query()->findOrFail((int) $id), $actor,
            'Cancelación concurrente ficticia', true);
    } else {
        throw new RuntimeException('Operación no reconocida.');
    }
    fwrite(STDOUT, "OK\n");
} catch (ValidationException|AuthorizationException) {
    fwrite(STDOUT, "CONFLICT\n");
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage()."\n");
    exit(2);
}
