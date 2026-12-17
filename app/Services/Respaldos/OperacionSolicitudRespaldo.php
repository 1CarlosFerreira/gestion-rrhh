<?php

namespace App\Services\Respaldos;

use Closure;

class OperacionSolicitudRespaldo
{
    private ?array $actual = null;

    public function ejecutar(int $solicitudId, string $accion, int $actorId, Closure $operacion): mixed
    {
        if ($this->actual !== null) {
            throw new \LogicException('La operación de solicitud ya está en curso.');
        }
        $this->actual = compact('solicitudId', 'accion', 'actorId');
        try {
            return $operacion();
        } finally {
            $this->actual = null;
        }
    }

    public function corresponde(int $solicitudId, string $accion, int $actorId): bool
    {
        return $this->actual === compact('solicitudId', 'accion', 'actorId');
    }
}
