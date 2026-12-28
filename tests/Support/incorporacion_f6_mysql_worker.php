<?php

use App\Actions\Respaldos\GestionarContratosRespaldo;
use App\Actions\Respaldos\GestionarIncorporacionContrato;
use App\Models\ContratoRespaldo;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $operacion, $contratoId, $usuarioId, $competidorId] = $argv;
$database = getenv('RRHH_MYSQL_F6_TEST_DATABASE');
if (! is_string($database) || ! str_starts_with($database, 'gestion_rrhh_f6_test_')
    || ! app()->environment('testing') || DB::getDriverName() !== 'mysql'
    || DB::connection()->getDatabaseName() !== $database || DB::selectOne('SELECT DATABASE() AS nombre')->nombre !== $database) {
    throw new RuntimeException('Este proceso solo admite el esquema aislado de incorporación.');
}

Carbon::setTestNow('2027-01-03 10:00:00');
$contrato = ContratoRespaldo::query()->findOrFail($contratoId);
$actor = User::query()->findOrFail($usuarioId);
echo DB::selectOne('SELECT CONNECTION_ID() AS numero')->numero.PHP_EOL;
fflush(STDOUT);

try {
    if ($operacion === 'confirmar') {
        app(GestionarIncorporacionContrato::class)->confirmar($contrato, $actor, ['fecha_efectiva' => '2027-01-02']);
    } elseif ($operacion === 'reservar') {
        app(GestionarContratosRespaldo::class)->guardar(ContratoRespaldo::query()->findOrFail($competidorId), $actor, [
            'fecha_desde' => '2027-01-08', 'fecha_hasta' => '2027-01-10',
            'candidato_persona_id' => $contrato->candidato_persona_id,
            'estamento_id' => $contrato->estamento_id, 'calidad_contractual_id' => $contrato->calidad_contractual_id,
            'cargo' => 'Otra función QA ficticia', 'jornada_horas' => 22,
        ]);
    } else {
        throw new LogicException('Operación QA inválida.');
    }
    echo 'OK';
} catch (ValidationException|AuthorizationException) {
    echo 'CONFLICTO';
}
