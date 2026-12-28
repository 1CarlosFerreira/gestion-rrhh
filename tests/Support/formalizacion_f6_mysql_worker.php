<?php

use App\Actions\Respaldos\FormalizarContrato;
use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$schema = getenv('RRHH_MYSQL_F6_TEST_DATABASE');
if (! app()->environment('testing') || DB::getDriverName() !== 'mysql'
    || ! is_string($schema) || ! str_starts_with($schema, 'gestion_rrhh_f6_test_')
    || DB::connection()->getDatabaseName() !== $schema) {
    exit(2);
}
config(['filesystems.disks.private.root' => $argv[4]]);
$contrato = ContratoRespaldo::query()->findOrFail((int) $argv[1]);
$actor = User::query()->findOrFail((int) $argv[2]);
$documento = DocumentoGenerado::query()->findOrFail((int) $argv[3]);
$pdf = Storage::disk('private')->get($documento->adjunto->storage_path);
$datos = [
    'documento_generado_id' => $documento->id, 'validar_evidencia' => true,
    'referencia' => 'QA-F6-REF', 'autoridad_declarada' => 'Autoridad ficticia',
    'fecha_firma_declarada' => today()->toDateString(),
    'archivo' => UploadedFile::fake()->createWithContent('prueba.pdf', $pdf),
];
$accion = app(FormalizarContrato::class);
echo "listo\n";
flush();
try {
    $accion->ejecutar($contrato, $actor, $datos);
    echo 'formalizada';
} catch (AuthorizationException) {
    echo 'rechazada';
}
