<?php

namespace App\Actions\Respaldos;

use App\Actions\Tramites\GenerarCodigoTramite;
use App\Actions\Tramites\TransicionarTramite;
use App\Models\ContratoFormalizacion;
use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\EstadoTramite;
use App\Models\Persona;
use App\Models\Profesion;
use App\Models\ReservaContratoPersona;
use App\Models\ReservaContratoRespaldo;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAsignacion;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\User;
use App\Services\Respaldos\ConflictosPeriodosTransitorios;
use App\Services\Respaldos\OperacionContratoRespaldo;
use App\Services\Respaldos\PeriodosInclusivos;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use App\Support\Rut\Rut;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GestionarContratosRespaldo
{
    public function __construct(
        private readonly GenerarCodigoTramite $codigo,
        private readonly TransicionarTramite $transicionar,
        private readonly OperacionContratoRespaldo $operacion,
        private readonly PeriodosInclusivos $periodos,
        private readonly TransaccionPeriodosTransitorios $transaccion,
        private readonly ConflictosPeriodosTransitorios $conflictos,
    ) {}

    public function crear(User $actor, RespaldoAsignacion $asignacion): ContratoRespaldo
    {
        $origenId = $asignacion->version()->value('funcionario_origen_id');

        return $this->transaccion->ejecutar([$origenId], function () use ($actor, $asignacion): ContratoRespaldo {
            $respaldo = RespaldoAdministrativo::query()->lockForUpdate()->findOrFail($asignacion->respaldo_id);
            $asignacion = RespaldoAsignacion::query()->with('unidadReceptora')->lockForUpdate()->findOrFail($asignacion->id);
            Gate::forUser($actor)->authorize('create', [ContratoRespaldo::class, $asignacion]);

            return $this->crearBajoBloqueo($actor, $respaldo, $asignacion);
        });
    }

    public function crearAutomaticoBajoBloqueo(User $actor, RespaldoAdministrativo $respaldo, RespaldoAsignacion $asignacion): ?ContratoRespaldo
    {
        $ausencia = $respaldo->ausencia()->first();
        if ($ausencia === null || $ausencia->unidad_dotacion_id !== $asignacion->unidad_receptora_id
            || ($ausencia->candidato_persona_id === null && blank($ausencia->candidato_nuevo_rut))) {
            return null;
        }

        return $this->crearBajoBloqueo($actor, $respaldo, $asignacion, [
            'candidato_propuesto_rut' => $ausencia->candidato_persona_id === null
                ? $ausencia->candidato_nuevo_rut : Persona::query()->whereKey($ausencia->candidato_persona_id)->value('rut'),
            'candidato_propuesto_nombre' => $ausencia->candidato_persona_id === null
                ? $ausencia->candidato_nuevo_nombre : Persona::query()->find($ausencia->candidato_persona_id)?->nombre_completo,
            // La propuesta no confirma ni reserva a la persona.
        ]);
    }

    private function crearBajoBloqueo(User $actor, RespaldoAdministrativo $respaldo, RespaldoAsignacion $asignacion, array $propuesta = []): ContratoRespaldo
    {
        if ($asignacion->liberado_at !== null || $respaldo->version_vigente_id !== $asignacion->version_id
            || ContratoFormalizacion::query()->where('respaldo_id', $respaldo->id)->exists()
            || ! DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $respaldo->id)->where('asignacion_id', $asignacion->id)->exists()
            || DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $respaldo->id)->exists()) {
            throw ValidationException::withMessages(['asignacion' => 'La asignación ya no admite una contratación nueva.']);
        }
        $tipo = TipoTramite::query()->where('codigo', 'CONTRATO_RESPALDO')->where('activo', true)->firstOrFail();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'BORRADOR')->firstOrFail();
        $tramite = Tramite::query()->create([
            'public_id' => (string) Str::ulid(), 'codigo' => $this->codigo->execute(),
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
            'unidad_organizacional_id' => $asignacion->unidad_receptora_id, 'created_by' => $actor->id,
        ]);
        $contrato = ContratoRespaldo::query()->create([
            'tramite_id' => $tramite->id, 'asignacion_id' => $asignacion->id,
            'respaldo_id' => $respaldo->id, 'unidad_receptora_id' => $asignacion->unidad_receptora_id,
            ...$propuesta,
        ]);
        $reserva = ReservaContratoRespaldo::query()->create([
            'contrato_id' => $contrato->id, 'asignacion_id' => $asignacion->id,
            'respaldo_id' => $respaldo->id, 'reservado_por' => $actor->id, 'reservado_at' => now(),
        ]);
        DB::table('reservas_contrato_respaldo_activas')->insert([
            'respaldo_id' => $respaldo->id, 'asignacion_id' => $asignacion->id, 'reserva_id' => $reserva->id,
        ]);
        $tramite->historial()->create([
            'user_id' => $actor->id, 'action_code' => 'CREAR_BORRADOR', 'to_estado_id' => $estado->id,
            'metadata' => ['asignacion_id' => $asignacion->id, 'reserva_id' => $reserva->id], 'occurred_at' => now(),
        ]);

        return $contrato;
    }

    public function guardar(ContratoRespaldo $contrato, User $actor, array $datos): void
    {
        $actual = ContratoRespaldo::query()->findOrFail($contrato->id);
        $origenId = $actual->asignacion->version()->value('funcionario_origen_id');
        $personaAnterior = $actual->candidato_persona_id;
        $personaNueva = $datos['candidato_persona_id'] ?? null;
        $ids = array_filter([$origenId, $personaAnterior, $personaNueva]);
        $this->transaccion->ejecutar($ids, function () use ($contrato, $actor, $datos, $personaAnterior): void {
            $contrato = ContratoRespaldo::query()->with(['tramite.estadoTramite', 'unidadReceptora'])->lockForUpdate()->findOrFail($contrato->id);
            if ($contrato->candidato_persona_id !== $personaAnterior) {
                throw ValidationException::withMessages(['candidato_persona_id' => 'El candidato cambió concurrentemente; revise y reintente.']);
            }
            $respaldo = RespaldoAdministrativo::query()->lockForUpdate()->findOrFail($contrato->respaldo_id);
            $asignacion = RespaldoAsignacion::query()->lockForUpdate()->findOrFail($contrato->asignacion_id);
            Gate::forUser($actor)->authorize('update', $contrato);
            $this->validarAsignacion($contrato, $respaldo, $asignacion);
            $desde = $datos['fecha_desde'];
            $hasta = $datos['fecha_hasta'];
            $this->periodos->validar($desde, $hasta);
            if (! $this->periodos->contiene($asignacion->fecha_desde->toDateString(), $asignacion->fecha_hasta->toDateString(), $desde, $hasta)) {
                throw ValidationException::withMessages(['fecha_desde' => 'El período debe estar dentro de la cobertura asignada.']);
            }
            if (! empty($datos['profesion_id']) && ! Profesion::query()->whereKey($datos['profesion_id'])
                ->where('activo', true)->where(function ($query) use ($datos): void {
                    $query->whereNull('estamento_id')->orWhere('estamento_id', $datos['estamento_id']);
                })->exists()) {
                throw ValidationException::withMessages(['profesion_id' => 'La profesión no corresponde al estamento seleccionado.']);
            }
            $persona = $this->resolverPersona($datos);
            $this->liberarReservaPersona($contrato, $actor, 'Cambio de condiciones o candidato');
            if ($persona !== null) {
                if ($this->conflictos->reservaBajoBloqueo($persona->id, $desde, $hasta)
                    || DB::table('reservas_contrato_persona')->where('persona_id', $persona->id)->whereNull('liberado_at')
                        ->whereDate('fecha_desde', '<=', $hasta)->whereDate('fecha_hasta', '>=', $desde)->exists()) {
                    throw ValidationException::withMessages(['candidato_persona_id' => 'La persona tiene una reserva incompatible en el período.']);
                }
                $reserva = ReservaContratoPersona::query()->create([
                    'contrato_id' => $contrato->id, 'persona_id' => $persona->id, 'fecha_desde' => $desde,
                    'fecha_hasta' => $hasta, 'reservado_por' => $actor->id, 'reservado_at' => now(),
                ]);
                DB::table('reservas_contrato_persona_activas')->insert(['contrato_id' => $contrato->id, 'reserva_id' => $reserva->id]);
            }
            $contrato->update([
                'candidato_persona_id' => $persona?->id, 'fecha_desde' => $desde, 'fecha_hasta' => $hasta,
                'cargo' => trim($datos['cargo']), 'estamento_id' => $datos['estamento_id'],
                'profesion_id' => $datos['profesion_id'] ?? null, 'calidad_contractual_id' => $datos['calidad_contractual_id'],
                'jornada_horas' => $datos['jornada_horas'],
            ]);
            $contrato->tramite->historial()->create([
                'user_id' => $actor->id, 'action_code' => 'CORREGIR_BORRADOR',
                'to_estado_id' => $contrato->tramite->estado_tramite_id,
                'metadata' => ['candidato_persona_id' => $persona?->id], 'occurred_at' => now(),
            ]);
        });
    }

    public function transitar(ContratoRespaldo $contrato, User $actor, string $accion, ?string $motivo = null, ?int $grado = null): void
    {
        if (! in_array($accion, ['ENVIAR', 'REENVIAR', 'DEVOLVER', 'APROBAR', 'DEVOLVER_DOCUMENTO'], true)) {
            throw ValidationException::withMessages(['accion' => 'La acción requiere su operación contractual específica.']);
        }

        $actual = ContratoRespaldo::query()->findOrFail($contrato->id);
        $ids = array_filter([$actual->asignacion->version()->value('funcionario_origen_id'), $actual->candidato_persona_id]);
        $candidatoAnterior = $actual->candidato_persona_id;
        $this->transaccion->ejecutar($ids, function () use ($contrato, $actor, $accion, $motivo, $grado, $candidatoAnterior): void {
            $contrato = ContratoRespaldo::query()->with(['tramite.estadoTramite', 'unidadReceptora'])->lockForUpdate()->findOrFail($contrato->id);
            if ($contrato->candidato_persona_id !== $candidatoAnterior) {
                throw ValidationException::withMessages(['candidato_persona_id' => 'El candidato cambió concurrentemente; revise y reintente.']);
            }
            $respaldo = RespaldoAdministrativo::query()->lockForUpdate()->findOrFail($contrato->respaldo_id);
            $asignacion = RespaldoAsignacion::query()->lockForUpdate()->findOrFail($contrato->asignacion_id);
            $this->validarAsignacion($contrato, $respaldo, $asignacion);
            if ($accion === 'APROBAR') {
                if ($grado !== null && ($grado < 1 || $grado > 65535)) {
                    throw ValidationException::withMessages(['grado_eus' => 'El grado indicado no es válido.']);
                }
                $contrato->update(['grado_eus' => $grado]);
            }
            $this->operacion->ejecutar($contrato->id, $accion, $actor->id,
                fn () => $this->transicionar->execute($contrato->tramite, $accion, $actor, $motivo));
            if ($accion === 'DEVOLVER_DOCUMENTO') {
                DocumentoGenerado::query()->where('tramite_id', $contrato->tramite_id)
                    ->where('status', 'VIGENTE')->update(['status' => 'REEMPLAZADO']);
            }
        });
    }

    public function cancelar(ContratoRespaldo $contrato, User $actor, string $motivo, bool $liberarAsignacion): void
    {
        $actual = ContratoRespaldo::query()->findOrFail($contrato->id);
        $ids = array_filter([$actual->asignacion->version()->value('funcionario_origen_id'), $actual->candidato_persona_id]);
        $candidatoAnterior = $actual->candidato_persona_id;
        $this->transaccion->ejecutar($ids, function () use ($contrato, $actor, $motivo, $liberarAsignacion, $candidatoAnterior): void {
            $contrato = ContratoRespaldo::query()->with(['tramite.estadoTramite', 'unidadReceptora'])->lockForUpdate()->findOrFail($contrato->id);
            if ($contrato->candidato_persona_id !== $candidatoAnterior) {
                throw ValidationException::withMessages(['candidato_persona_id' => 'El candidato cambió concurrentemente; revise y reintente.']);
            }
            $respaldo = RespaldoAdministrativo::query()->lockForUpdate()->findOrFail($contrato->respaldo_id);
            $asignacion = RespaldoAsignacion::query()->lockForUpdate()->findOrFail($contrato->asignacion_id);
            $this->validarAsignacion($contrato, $respaldo, $asignacion);
            Gate::forUser($actor)->authorize('cancel', $contrato);
            if (blank($motivo)) {
                throw ValidationException::withMessages(['motivo' => 'Indique el motivo de cancelación.']);
            }
            $this->operacion->ejecutar($contrato->id, 'CANCELAR', $actor->id,
                fn () => $this->transicionar->execute($contrato->tramite, 'CANCELAR', $actor, $motivo,
                    ['liberar_asignacion' => $liberarAsignacion]));
            DocumentoGenerado::query()->where('tramite_id', $contrato->tramite_id)
                ->where('status', 'VIGENTE')->update(['status' => 'ANULADO']);
            $this->liberarReservaPersona($contrato, $actor, $motivo);
            $activa = DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $respaldo->id)->first();
            ReservaContratoRespaldo::query()->whereKey($activa->reserva_id)->update([
                'liberado_por' => $actor->id, 'liberado_at' => now(), 'motivo_liberacion' => trim($motivo),
            ]);
            DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $respaldo->id)->delete();
            if ($liberarAsignacion) {
                app(GestionarSolicitudesRespaldo::class)->liberarBajoBloqueo($actor, $respaldo, $asignacion, $motivo);
            }
        });
    }

    private function resolverPersona(array $datos): ?Persona
    {
        if (! empty($datos['candidato_persona_id'])) {
            return Persona::query()->whereKey($datos['candidato_persona_id'])->where('active', true)->firstOrFail();
        }
        if (empty($datos['candidato_nuevo_rut'])) {
            return null;
        }
        $rut = Rut::normalize($datos['candidato_nuevo_rut']);
        if (! Rut::validate($rut)) {
            throw ValidationException::withMessages(['candidato_nuevo_rut' => 'El RUT no es válido.']);
        }
        $existente = Persona::query()->where('rut', $rut)->first();
        if ($existente !== null) {
            throw ValidationException::withMessages(['candidato_nuevo_rut' => 'La persona ya está registrada; selecciónela.']);
        }

        return Persona::query()->create([
            'rut' => $rut, 'nombres' => trim($datos['candidato_nuevo_nombres']),
            'apellido_paterno' => trim($datos['candidato_nuevo_apellido_paterno']),
            'apellido_materno' => trim($datos['candidato_nuevo_apellido_materno'] ?? ''), 'active' => true,
        ]);
    }

    private function validarAsignacion(ContratoRespaldo $contrato, RespaldoAdministrativo $respaldo, RespaldoAsignacion $asignacion): void
    {
        if ($asignacion->liberado_at !== null || $respaldo->version_vigente_id !== $asignacion->version_id
            || ! DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $respaldo->id)->where('asignacion_id', $asignacion->id)->exists()
            || ! DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $respaldo->id)->where('asignacion_id', $asignacion->id)->exists()) {
            throw ValidationException::withMessages(['contrato' => 'La asignación y su reserva deben continuar vigentes.']);
        }
    }

    private function liberarReservaPersona(ContratoRespaldo $contrato, User $actor, string $motivo): void
    {
        $activa = DB::table('reservas_contrato_persona_activas')->where('contrato_id', $contrato->id)->first();
        if ($activa === null) {
            return;
        }
        ReservaContratoPersona::query()->whereKey($activa->reserva_id)->update([
            'liberado_por' => $actor->id, 'liberado_at' => now(), 'motivo_liberacion' => $motivo,
        ]);
        DB::table('reservas_contrato_persona_activas')->where('contrato_id', $contrato->id)->delete();
    }
}
