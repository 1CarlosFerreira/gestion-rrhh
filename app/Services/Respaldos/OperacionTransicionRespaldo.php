<?php

namespace App\Services\Respaldos;

use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Acota la transición del Banco a la operación que ya bloqueó al funcionario. */
class OperacionTransicionRespaldo
{
    private ?array $operacion = null;

    public function ejecutar(int $tramiteId, string $accion, int $actorId, int $versionId, int $funcionarioId, Closure $operacion): mixed
    {
        if ($this->operacion !== null || DB::transactionLevel() === 0) {
            throw new LogicException('La transición requiere una operación de respaldo transaccional exclusiva.');
        }

        $this->operacion = compact('tramiteId', 'accion', 'actorId', 'versionId', 'funcionarioId');
        try {
            return $operacion();
        } finally {
            $this->operacion = null;
        }
    }

    public function corresponde(int $tramiteId, string $accion, int $actorId, int $versionId, int $funcionarioId): bool
    {
        return DB::transactionLevel() > 0 && $this->operacion === compact('tramiteId', 'accion', 'actorId', 'versionId', 'funcionarioId');
    }
}
