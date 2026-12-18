<?php

namespace App\Services\Respaldos;

use Closure;
use LogicException;

class OperacionContratoRespaldo
{
    private ?array $actual = null;

    public function ejecutar(int $contratoId, string $accion, int $actorId, Closure $operacion): mixed
    {
        if ($this->actual !== null) {
            throw new LogicException('Ya existe una operación contractual en curso.');
        }
        $this->actual = compact('contratoId', 'accion', 'actorId');
        try {
            return $operacion();
        } finally {
            $this->actual = null;
        }
    }

    public function corresponde(int $contratoId, string $accion, int $actorId): bool
    {
        return $this->actual === compact('contratoId', 'accion', 'actorId');
    }
}
