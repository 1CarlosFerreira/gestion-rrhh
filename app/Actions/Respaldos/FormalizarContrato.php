<?php

namespace App\Actions\Respaldos;

use App\Actions\Tramites\TransicionarTramite;
use App\Models\ContratoFirmaRegistrada;
use App\Models\ContratoFormalizacion;
use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\ReservaContratoRespaldo;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAsignacion;
use App\Models\TramiteAdjunto;
use App\Models\User;
use App\Services\Documentos\EmitirPdfVersionado;
use App\Services\Respaldos\ConflictosPeriodosTransitorios;
use App\Services\Respaldos\OperacionContratoRespaldo;
use App\Services\Respaldos\PeriodosInclusivos;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class FormalizarContrato
{
    public function __construct(
        private readonly TransaccionPeriodosTransitorios $transaccion,
        private readonly ConflictosPeriodosTransitorios $conflictos,
        private readonly PeriodosInclusivos $periodos,
        private readonly GestionarDocumentacionContrato $documentacion,
        private readonly EmitirPdfVersionado $emisor,
        private readonly OperacionContratoRespaldo $operacion,
        private readonly TransicionarTramite $transicionar,
    ) {}

    public function ejecutar(ContratoRespaldo $contrato, User $actor, array $datos): ContratoFormalizacion
    {
        Gate::forUser($actor)->authorize('formalize', $contrato);
        if (! in_array($datos['validar_evidencia'] ?? null, ['1', 1, true, 'on', 'yes', 'true'], true)) {
            throw ValidationException::withMessages(['validar_evidencia' => 'Valide expresamente la evidencia del memorándum firmado.']);
        }
        $actual = ContratoRespaldo::query()->with('asignacion.version')->findOrFail($contrato->id);
        $ids = array_filter([$actual->asignacion->version->funcionario_origen_id, $actual->candidato_persona_id]);
        $paths = [];
        try {
            $resultado = $this->transaccion->ejecutar($ids, function () use ($actual, $actor, $datos, &$paths): ContratoFormalizacion {
                $respaldo = RespaldoAdministrativo::query()->lockForUpdate()->findOrFail($actual->respaldo_id);
                $asignacion = RespaldoAsignacion::query()->lockForUpdate()->findOrFail($actual->asignacion_id);
                $contrato = ContratoRespaldo::query()->lockForUpdate()->findOrFail($actual->id);
                $contrato->setRelation('tramite', $contrato->tramite()->lockForUpdate()->firstOrFail());
                Gate::forUser($actor)->authorize('formalize', $contrato);
                $reserva = $this->validarReservas($actual, $contrato, $respaldo, $asignacion);
                $documento = $this->documentacion->documentoVigente($contrato);
                $this->validarSeguimiento($contrato, $documento, $datos);
                $firma = $this->evidencia($contrato, $documento, $actor, $datos, $paths);

                return $this->consumir($contrato, $actor, $reserva, $firma, $datos['referencia']);
            });
        } catch (Throwable $error) {
            $this->emisor->compensar($paths);
            throw $error;
        }

        // Un reintento por interbloqueo puede haber generado archivos de intentos revertidos.
        if ($paths !== []) {
            $this->emisor->compensar($paths, $resultado->firma->adjunto->storage_path);
        }

        return $resultado;
    }

    private function validarReservas(ContratoRespaldo $actual, ContratoRespaldo $contrato, RespaldoAdministrativo $respaldo, RespaldoAsignacion $asignacion): ReservaContratoRespaldo
    {
        if ($contrato->candidato_persona_id !== $actual->candidato_persona_id || ! $contrato->candidato?->active
            || $contrato->respaldo_id !== $respaldo->id || $contrato->asignacion_id !== $asignacion->id
            || $asignacion->respaldo_id !== $respaldo->id || $asignacion->liberado_at !== null
            || $asignacion->unidad_receptora_id !== $contrato->unidad_receptora_id
            || $respaldo->version_vigente_id !== $asignacion->version_id
            || $respaldo->tramite->estadoTramite->codigo !== 'DISPONIBLE'
            || $contrato->fecha_desde === null || $contrato->fecha_hasta === null
            || ! $this->periodos->contiene($asignacion->fecha_desde->toDateString(), $asignacion->fecha_hasta->toDateString(), $contrato->fecha_desde->toDateString(), $contrato->fecha_hasta->toDateString())
            || ! DB::table('respaldo_asignaciones_activas')->where('respaldo_id', $respaldo->id)->where('asignacion_id', $asignacion->id)->lockForUpdate()->exists()
            || ContratoFormalizacion::query()->where('respaldo_id', $respaldo->id)->exists()) {
            throw ValidationException::withMessages(['contrato' => 'Revise el contrato, la asignación y la vigencia del respaldo.']);
        }

        $reserva = $contrato->reservasRespaldo()->where('respaldo_id', $respaldo->id)->where('asignacion_id', $asignacion->id)
            ->whereNull('liberado_at')->lockForUpdate()->first();
        if (! $reserva || ! DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $respaldo->id)
            ->where('asignacion_id', $asignacion->id)->where('reserva_id', $reserva->id)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['respaldo' => 'El contrato debe mantener su reserva exclusiva de respaldo.']);
        }

        $desde = $contrato->fecha_desde->toDateString();
        $hasta = $contrato->fecha_hasta->toDateString();
        $persona = $contrato->reservasPersona()->where('persona_id', $contrato->candidato_persona_id)
            ->whereDate('fecha_desde', $desde)->whereDate('fecha_hasta', $hasta)->whereNull('liberado_at')->lockForUpdate()->first();
        if (! $persona || ! DB::table('reservas_contrato_persona_activas')->where('contrato_id', $contrato->id)
            ->where('reserva_id', $persona->id)->lockForUpdate()->exists()
            || $this->conflictos->reservaBajoBloqueo($persona->persona_id, $desde, $hasta, null, $persona->id)) {
            throw ValidationException::withMessages(['candidato' => 'La reserva del candidato debe ser vigente y compatible con el período contractual.']);
        }

        return $reserva;
    }

    private function validarSeguimiento(ContratoRespaldo $contrato, DocumentoGenerado $documento, array $datos): void
    {
        if ((int) $datos['documento_generado_id'] !== $documento->id || $documento->adjunto->tramite_id !== $contrato->tramite_id
            || ($documento->metadata['candidato']['rut'] ?? null) !== $contrato->candidato->rut
            || ($documento->metadata['contrato']['codigo'] ?? null) !== $contrato->tramite->codigo) {
            throw ValidationException::withMessages(['documento' => 'Revise la versión vigente del contrato y su candidato.']);
        }
        $envio = $contrato->tramite->historial()->where('action_code', 'REGISTRAR_ENVIO_DOCDIGITAL')
            ->where('metadata->documento_generado_id', $documento->id)->get()
            ->first(fn ($evento) => $evento->metadata['referencia'] === trim($datos['referencia']));
        if (! $envio) {
            throw ValidationException::withMessages(['referencia' => 'Indique la referencia DocDigital registrada para la versión vigente.']);
        }
        $this->verificarArchivo($contrato, $envio->metadata['adjunto_id']);
    }

    private function verificarArchivo(ContratoRespaldo $contrato, int $id): TramiteAdjunto
    {
        $adjunto = $contrato->tramite->adjuntos()->whereKey($id)->where('status', 'ACTIVO')
            ->where('mime_type', 'application/pdf')->lockForUpdate()->first();
        if (! $adjunto) {
            throw ValidationException::withMessages(['archivo' => 'La evidencia debe pertenecer al trámite y continuar activa.']);
        }
        $this->emisor->verificarIntegridad($adjunto);

        return $adjunto;
    }

    private function evidencia(ContratoRespaldo $contrato, DocumentoGenerado $documento, User $actor, array $datos, array &$paths): ContratoFirmaRegistrada
    {
        $firma = $contrato->firmaRegistrada()->lockForUpdate()->first();
        if ($firma) {
            if ((int) ($datos['firma_id'] ?? 0) !== $firma->id || $firma->documento_generado_id !== $documento->id
                || isset($datos['archivo']) || blank($firma->autoridad_declarada) || $firma->fecha_firma_declarada->isFuture()) {
                throw ValidationException::withMessages(['firma' => 'Revise la evidencia histórica vinculada al memorándum vigente.']);
            }
            $this->verificarArchivo($contrato, $firma->adjunto_id);

            return $firma;
        }
        if (! empty($datos['firma_id']) || empty($datos['archivo']) || blank($datos['autoridad_declarada'] ?? null)
            || empty($datos['fecha_firma_declarada']) || $datos['fecha_firma_declarada'] > today()->toDateString()) {
            throw ValidationException::withMessages(['firma' => 'Informe autoridad, fecha y PDF firmado de la versión vigente.']);
        }
        $adjunto = $this->emisor->guardarEvidencia($contrato->tramite, $actor, $datos['archivo'], $paths);

        return $this->documentacion->registrarFirmaBajoBloqueo($contrato, $actor, $documento, $adjunto,
            $datos['autoridad_declarada'], $datos['fecha_firma_declarada']);
    }

    private function consumir(ContratoRespaldo $contrato, User $actor, ReservaContratoRespaldo $reserva, ContratoFirmaRegistrada $firma, string $referencia): ContratoFormalizacion
    {
        $hecho = ContratoFormalizacion::query()->create([
            'contrato_id' => $contrato->id, 'respaldo_id' => $contrato->respaldo_id,
            'reserva_respaldo_id' => $reserva->id, 'firma_id' => $firma->id,
            'referencia' => trim($referencia), 'formalizado_por' => $actor->id, 'formalizado_at' => now(),
        ]);
        $metadata = ['formalizacion_id' => $hecho->id, 'firma_registrada_id' => $firma->id,
            'documento_generado_id' => $firma->documento_generado_id, 'respaldo_id' => $reserva->respaldo_id,
            'asignacion_id' => $reserva->asignacion_id, 'reserva_respaldo_id' => $reserva->id];
        $this->operacion->ejecutar($contrato->id, 'FORMALIZAR', $actor->id,
            fn () => $this->transicionar->execute($contrato->tramite, 'FORMALIZAR', $actor, null, $metadata));

        $reserva->update(['liberado_por' => $actor->id, 'liberado_at' => $hecho->formalizado_at, 'motivo_liberacion' => 'CONSUMIDA']);
        DB::table('reservas_contrato_respaldo_activas')->where('reserva_id', $reserva->id)->delete();
        $tramite = $contrato->respaldo->tramite;
        $tramite->historial()->create([
            'user_id' => $actor->id, 'action_code' => 'CONSUMIR_RESPALDO', 'to_estado_id' => $tramite->estado_tramite_id,
            'metadata' => $metadata, 'occurred_at' => $hecho->formalizado_at,
        ]);

        return $hecho;
    }
}
