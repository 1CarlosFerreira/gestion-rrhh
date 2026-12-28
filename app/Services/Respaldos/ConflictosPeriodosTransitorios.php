<?php

namespace App\Services\Respaldos;

use App\Models\ReservaPersonaPeriodo;
use Illuminate\Support\Facades\DB;
use LogicException;

class ConflictosPeriodosTransitorios
{
    public function __construct(private readonly PeriodosInclusivos $periodos) {}

    public function respaldo(int $funcionarioId, string $desde, string $hasta, ?int $excluirRespaldoId = null): bool
    {
        return $this->buscarRespaldo($funcionarioId, $desde, $hasta, $excluirRespaldoId, false);
    }

    public function respaldoBajoBloqueo(int $funcionarioId, string $desde, string $hasta, ?int $excluirRespaldoId = null): bool
    {
        $this->exigirTransaccion();

        return $this->buscarRespaldo($funcionarioId, $desde, $hasta, $excluirRespaldoId, true)
            || $this->buscarRespaldoAdministrativo($funcionarioId, $desde, $hasta, null, true);
    }

    public function respaldoAdministrativoBajoBloqueo(int $funcionarioId, string $desde, string $hasta, ?int $excluirAdministrativoId = null): bool
    {
        $this->exigirTransaccion();

        return $this->buscarRespaldo($funcionarioId, $desde, $hasta, null, true)
            || $this->buscarRespaldoAdministrativo($funcionarioId, $desde, $hasta, $excluirAdministrativoId, true);
    }

    private function buscarRespaldoAdministrativo(int $funcionarioId, string $desde, string $hasta, ?int $excluirId, bool $bloquear): bool
    {
        $consulta = DB::table('respaldos_administrativos as respaldo')
            ->join('respaldo_administrativo_versiones as version', 'version.id', '=', 'respaldo.version_vigente_id')
            ->join('tramites as tramite', 'tramite.id', '=', 'respaldo.tramite_id')
            ->join('estados_tramite as estado', 'estado.id', '=', 'tramite.estado_tramite_id')
            ->whereIn('estado.codigo', ['DISPONIBLE', 'PENDIENTE_AUTORIZACION'])
            ->where('version.funcionario_origen_id', $funcionarioId)
            ->whereDate('version.fecha_desde', '<=', $hasta)
            ->whereDate('version.fecha_hasta', '>=', $desde)
            ->when($excluirId !== null, fn ($query) => $query->where('respaldo.id', '!=', $excluirId));

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->exists();
    }

    public function reserva(int $personaId, string $desde, string $hasta, ?int $excluirReservaId = null): bool
    {
        return $this->buscarReserva($personaId, $desde, $hasta, $excluirReservaId, false);
    }

    public function reservaBajoBloqueo(int $personaId, string $desde, string $hasta, ?int $excluirReservaId = null, ?int $excluirReservaContratoId = null): bool
    {
        $this->exigirTransaccion();

        return $this->buscarReserva($personaId, $desde, $hasta, $excluirReservaId, true, $excluirReservaContratoId);
    }

    private function buscarRespaldo(int $funcionarioId, string $desde, string $hasta, ?int $excluirRespaldoId, bool $bloquear): bool
    {
        $this->periodos->validar($desde, $hasta);

        $consulta = DB::table('respaldo_transitorio_versiones as actual')
            ->where('actual.funcionario_origen_id', $funcionarioId)
            ->whereDate('actual.fecha_desde', '<=', $hasta)
            ->whereDate('actual.fecha_hasta', '>=', $desde)
            ->when($excluirRespaldoId !== null, fn ($query) => $query->where('actual.respaldo_id', '!=', $excluirRespaldoId))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')
                ->from('respaldo_transitorio_versiones as posterior')
                ->whereColumn('posterior.respaldo_id', 'actual.respaldo_id')
                ->whereColumn('posterior.version', '>', 'actual.version'));

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        return $consulta->first(['actual.id']) !== null;
    }

    private function buscarReserva(int $personaId, string $desde, string $hasta, ?int $excluirReservaId, bool $bloquear, ?int $excluirReservaContratoId = null): bool
    {
        $this->periodos->validar($desde, $hasta);

        $consulta = ReservaPersonaPeriodo::query()
            ->where('persona_id', $personaId)
            ->whereNull('liberado_at')
            ->whereDate('fecha_desde', '<=', $hasta)
            ->whereDate('fecha_hasta', '>=', $desde)
            ->when($excluirReservaId !== null, fn ($query) => $query->whereKeyNot($excluirReservaId));

        if ($bloquear) {
            $consulta->lockForUpdate();
        }

        if ($consulta->first(['id']) !== null) {
            return true;
        }

        $contratos = DB::table('reservas_contrato_persona')
            ->where('persona_id', $personaId)
            ->when($excluirReservaContratoId !== null, fn ($query) => $query->where('id', '!=', $excluirReservaContratoId))
            ->whereNull('liberado_at')
            ->whereDate('fecha_desde', '<=', $hasta)
            ->whereDate('fecha_hasta', '>=', $desde);
        if ($bloquear) {
            $contratos->lockForUpdate();
        }

        // Al confirmar, la cobertura efectiva sustituye a la reserva sin dejar un hueco concurrente.
        $coberturas = DB::table('persona_unidad_vinculos')
            ->where('persona_id', $personaId)
            ->whereNotNull('origen_tramite_id')
            ->where('vigente_desde', '<=', $hasta)
            ->where(fn ($query) => $query->whereNull('vigente_hasta')->orWhere('vigente_hasta', '>=', $desde));
        if ($bloquear) {
            $coberturas->lockForUpdate();
        }

        return $contratos->exists() || $coberturas->exists();
    }

    private function exigirTransaccion(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La validación con bloqueo requiere una transacción activa.');
        }
    }
}
