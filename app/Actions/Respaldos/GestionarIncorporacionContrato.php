<?php

namespace App\Actions\Respaldos;

use App\Actions\Tramites\TransicionarTramite;
use App\Models\ContratoFormalizacion;
use App\Models\ContratoRespaldo;
use App\Models\PersonaUnidadVinculo;
use App\Models\ReservaContratoPersona;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAsignacion;
use App\Models\Tramite;
use App\Models\User;
use App\Services\Dotacion\DotacionService;
use App\Services\Respaldos\ConflictosPeriodosTransitorios;
use App\Services\Respaldos\OperacionContratoRespaldo;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class GestionarIncorporacionContrato
{
    public function __construct(
        private readonly TransaccionPeriodosTransitorios $transaccion,
        private readonly OperacionContratoRespaldo $operacion,
        private readonly TransicionarTramite $transicion,
        private readonly ConflictosPeriodosTransitorios $conflictos,
        private readonly DotacionService $dotacion,
    ) {}

    public function confirmar(ContratoRespaldo $contrato, User $actor, array $datos): void
    {
        $this->ejecutar($contrato, $actor, function (ContratoRespaldo $actual, ContratoFormalizacion $formalizacion, ReservaContratoPersona $reserva) use ($actor, $datos): void {
            $fecha = $datos['fecha_efectiva'];
            $this->validarFecha($actual, 'fecha_efectiva', $fecha);
            $hasta = $actual->fecha_hasta->toDateString();
            if ($this->conflictos->reservaBajoBloqueo($reserva->persona_id, $fecha, $hasta, excluirReservaContratoId: $reserva->id)
                || PersonaUnidadVinculo::query()->where('origen_tramite_id', $actual->tramite_id)->exists()) {
                throw ValidationException::withMessages(['fecha_efectiva' => 'Ya existe un vínculo de origen o una cobertura incompatible en ese período.']);
            }

            $vinculo = $this->dotacion->crearDesdeDocumentoFirmado($actual->tramite, [
                'persona_id' => $reserva->persona_id,
                'unidad_organizacional_id' => $actual->unidad_receptora_id,
                'vigente_desde' => $fecha, 'vigente_hasta' => $hasta,
                'cargo_funcion' => $actual->cargo, 'estamento_id' => $actual->estamento_id,
                'profesion_id' => $actual->profesion_id, 'calidad_contractual_id' => $actual->calidad_contractual_id,
                'grado_eus' => $actual->grado_eus, 'jornada_horas' => $actual->jornada_horas,
            ], $actor);
            $alta = $formalizacion->incorporacion()->create([
                'vinculo_id' => $vinculo->id, 'fecha_efectiva' => $fecha,
                'registrado_por' => $actor->id, 'registrado_at' => now(),
            ]);
            $reserva->update([
                'liberado_at' => now(), 'liberado_por' => $actor->id,
                'motivo_liberacion' => 'Incorporación efectiva a Dotación',
            ]);
            DB::table('reservas_contrato_persona_activas')->where('contrato_id', $actual->id)->delete();
            $this->transitar($actual, $actor, 'CONFIRMAR_INCORPORACION', null, [
                'incorporacion_id' => $alta->id, 'vinculo_id' => $vinculo->id,
                'fecha_efectiva' => $fecha, 'reserva_persona_id' => $reserva->id,
            ]);
        });
    }

    public function retrasar(ContratoRespaldo $contrato, User $actor, array $datos): void
    {
        $this->ejecutar($contrato, $actor, function (ContratoRespaldo $actual) use ($actor, $datos): void {
            $estimada = $datos['fecha_estimada'] ?? null;
            if ($estimada !== null) {
                $this->validarFecha($actual, 'fecha_estimada', $estimada);
            }
            $anterior = $actual->tramite->historial()->where('action_code', 'INFORMAR_RETRASO')->reorder('id', 'desc')->first();
            if ($anterior && $anterior->observation === trim($datos['motivo']) && ($anterior->metadata['fecha_estimada'] ?? null) === $estimada) {
                throw ValidationException::withMessages(['motivo' => 'Este retraso ya fue informado.']);
            }
            $this->transitar($actual, $actor, 'INFORMAR_RETRASO', $datos['motivo'], ['fecha_estimada' => $estimada]);
        });
    }

    public function noPresentacion(ContratoRespaldo $contrato, User $actor, array $datos): void
    {
        $this->ejecutar($contrato, $actor, function (ContratoRespaldo $actual, ContratoFormalizacion $formalizacion) use ($actor, $datos): void {
            $fecha = $datos['fecha_no_presentacion'];
            $this->validarFecha($actual, 'fecha_no_presentacion', $fecha);
            $registro = $formalizacion->incorporacion()->create([
                'fecha_no_presentacion' => $fecha, 'motivo' => $datos['motivo'],
                'registrado_por' => $actor->id, 'registrado_at' => now(),
            ]);
            $this->transitar($actual, $actor, 'INFORMAR_NO_PRESENTACION', $datos['motivo'], [
                'incorporacion_id' => $registro->id, 'fecha_no_presentacion' => $fecha,
            ]);
        });
    }

    private function ejecutar(ContratoRespaldo $contrato, User $actor, Closure $accion): void
    {
        Gate::forUser($actor)->authorize('incorporate', $contrato);
        $personas = [$contrato->asignacion->version->funcionario_origen_id, $contrato->candidato_persona_id];

        $this->transaccion->ejecutar($personas, function () use ($contrato, $actor, $accion): void {
            RespaldoAdministrativo::query()->lockForUpdate()->findOrFail($contrato->respaldo_id);
            $asignacion = RespaldoAsignacion::query()->lockForUpdate()->findOrFail($contrato->asignacion_id);
            $actual = ContratoRespaldo::query()->lockForUpdate()->findOrFail($contrato->id);
            $actual->setRelation('tramite', Tramite::query()->lockForUpdate()->findOrFail($actual->tramite_id));
            Gate::forUser($actor)->authorize('incorporate', $actual);

            $reserva = $actual->reservasPersona()->whereNull('liberado_at')->lockForUpdate()->first();
            $formalizacion = ContratoFormalizacion::query()->where('contrato_id', $actual->id)->lockForUpdate()->first();
            if (! $formalizacion || $formalizacion->respaldo_id !== $actual->respaldo_id
                || $formalizacion->incorporacion()->exists() || $actual->tramite->estadoTramite->codigo !== 'FORMALIZADA'
                || $actual->candidato_persona_id !== $contrato->candidato_persona_id
                || $actual->respaldo_id !== $asignacion->respaldo_id || $actual->asignacion_id !== $asignacion->id
                || $actual->unidad_receptora_id !== $asignacion->unidad_receptora_id
                || ! $reserva || $reserva->persona_id !== $actual->candidato_persona_id
                || ! $reserva->fecha_desde->equalTo($actual->fecha_desde) || ! $reserva->fecha_hasta->equalTo($actual->fecha_hasta)
                || ! DB::table('reservas_contrato_persona_activas')->where('contrato_id', $actual->id)
                    ->where('reserva_id', $reserva->id)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['contrato' => 'La incorporación requiere una formalización pendiente de ingreso y su reserva de persona vigente.']);
            }

            $accion($actual, $formalizacion, $reserva);
        });
    }

    private function validarFecha(ContratoRespaldo $contrato, string $campo, string $fecha): void
    {
        if ($fecha < $contrato->fecha_desde->toDateString() || $fecha > $contrato->fecha_hasta->toDateString()
            || ($campo !== 'fecha_estimada' && $fecha > today()->toDateString())) {
            throw ValidationException::withMessages([$campo => 'Indique una fecha dentro del período contractual. Los hechos efectivos no pueden ser futuros.']);
        }
    }

    private function transitar(ContratoRespaldo $contrato, User $actor, string $accion, ?string $motivo, array $metadata): void
    {
        $this->operacion->ejecutar($contrato->id, $accion, $actor->id,
            fn () => $this->transicion->execute($contrato->tramite, $accion, $actor, $motivo, $metadata));
    }
}
