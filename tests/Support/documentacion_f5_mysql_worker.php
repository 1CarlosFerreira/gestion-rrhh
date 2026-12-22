<?php

use App\Actions\Respaldos\GestionarDocumentacionContrato;
use App\Models\ContratoRespaldo;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config(['filesystems.disks.private.root' => $argv[4]]);

try {
    $documento = app(GestionarDocumentacionContrato::class)->generar(
        ContratoRespaldo::query()->findOrFail((int) $argv[1]),
        User::query()->findOrFail((int) $argv[2]),
        'Generación concurrente QA '.$argv[3],
    );
    echo json_encode(['version' => $documento->version, 'path' => $documento->adjunto->storage_path]);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage());
    exit(1);
}
