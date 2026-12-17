<?php

namespace App\Actions\Respaldos;

use App\Actions\Tramites\GenerarCodigoTramite;
use App\Actions\Tramites\TransicionarTramite;
use App\Models\EstadoTramite;
use App\Models\RespaldoAdministrativo;
use App\Models\RespaldoAdministrativoVersion;
use App\Models\RespaldoCorreccionPendiente;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAusencia;
use App\Models\User;
use App\Services\Respaldos\AutoridadRespaldoService;
use App\Services\Respaldos\ConflictosPeriodosTransitorios;
use App\Services\Respaldos\OperacionTransicionRespaldo;
use App\Services\Respaldos\PeriodosInclusivos;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use App\Services\Respaldos\ValidarEvidenciaRespaldo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdministrarRespaldo
{
    public function __construct(
        private readonly TransaccionPeriodosTransitorios $transaccion,
        private readonly ConflictosPeriodosTransitorios $conflictos,
        private readonly GenerarCodigoTramite $codigo,
        private readonly TransicionarTramite $transicionar,
        private readonly AutoridadRespaldoService $autoridad,
        private readonly OperacionTransicionRespaldo $operacionTransicion,
        private readonly ValidarEvidenciaRespaldo $evidenciaRespaldo,
    ) {}

    public function registrarInterno(TramiteAusencia $ausencia, User $actor): RespaldoAdministrativo
    {
        Gate::forUser($actor)->authorize('create', RespaldoAdministrativo::class);
        $personaId = $ausencia->funcionario_id;

        return $this->transaccion->ejecutar([$personaId], function () use ($ausencia, $actor, $personaId): RespaldoAdministrativo {
            $ausencia = TramiteAusencia::query()->with('tramite.estadoTramite')->lockForUpdate()->findOrFail($ausencia->id);
            if ($ausencia->funcionario_id !== $personaId || $ausencia->tramite->estadoTramite?->codigo !== 'APROBADA'
                || RespaldoAdministrativo::query()->where('tramite_ausencia_id', $ausencia->id)->exists()) {
                throw ValidationException::withMessages(['ausencia' => 'La ausencia no es elegible.']);
            }
            $datos = ['funcionario_origen_id' => $personaId, 'unidad_origen_id' => $ausencia->unidad_dotacion_id,
                'fecha_desde' => $ausencia->fecha_desde->toDateString(), 'fecha_hasta' => $ausencia->fecha_hasta->toDateString()];
            $this->sinConflictos($datos);
            $tramite = $this->crearTramite($actor, 'DISPONIBLE', $ausencia->unidad_dotacion_id);
            $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'AUSENCIA', 'tramite_ausencia_id' => $ausencia->id]);
            $version = $this->version($respaldo, $actor, $datos);
            $respaldo->update(['version_vigente_id' => $version->id]);
            $this->historia($tramite, $actor, 'REGISTRAR_INTERNO', ['ausencia_tramite_id' => $ausencia->tramite_id, 'version_id' => $version->id]);

            return $respaldo;
        });
    }

    public function proponerExterno(array $datos, UploadedFile $archivo, User $actor): RespaldoAdministrativo
    {
        Gate::forUser($actor)->authorize('create', RespaldoAdministrativo::class);
        $path = null;
        try {
            return $this->transaccion->ejecutar([(int) $datos['funcionario_origen_id']], function () use ($datos, $archivo, $actor, &$path): RespaldoAdministrativo {
                $this->sinConflictos($datos);
                $tramite = $this->crearTramite($actor, 'PENDIENTE_AUTORIZACION', $datos['unidad_origen_id'] ?? null);
                $evidenciaId = $this->evidencia($tramite, $archivo, $actor, $path);
                $respaldo = RespaldoAdministrativo::query()->create(['tramite_id' => $tramite->id, 'origen' => 'EXTERNO']);
                $version = $this->version($respaldo, $actor, [...$datos, 'evidencia_adjunto_id' => $evidenciaId]);
                $respaldo->update(['version_vigente_id' => $version->id]);
                $this->historia($tramite, $actor, 'PROPONER_EXTERNO', ['version_id' => $version->id, 'evidencia_adjunto_id' => $evidenciaId]);

                return $respaldo;
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }
    }

    public function decidirExterno(RespaldoAdministrativo $respaldo, User $actor, bool $aprobar, ?string $motivo): void
    {
        $version = $respaldo->vigente()->firstOrFail();
        $this->transaccion->ejecutar([$version->funcionario_origen_id], function () use ($respaldo, $actor, $aprobar, $motivo, $version): void {
            $respaldo = RespaldoAdministrativo::query()->with(['tramite.estadoTramite', 'vigente'])->lockForUpdate()->findOrFail($respaldo->id);
            if ($respaldo->vigente?->funcionario_origen_id !== $version->funcionario_origen_id) {
                throw ValidationException::withMessages(['respaldo' => 'El funcionario de origen cambió; reintente.']);
            }
            $accion = $aprobar ? 'AUTORIZAR_EXTERNO' : 'RECHAZAR_EXTERNO';
            $this->operacionTransicion->ejecutar($respaldo->tramite_id, $accion, $actor->id, $respaldo->version_vigente_id,
                $version->funcionario_origen_id, function () use ($respaldo, $accion, $actor, $motivo): void {
                    $this->transicionar->execute($respaldo->tramite, $accion, $actor, $motivo,
                        ['responsabilidad_id' => $this->autoridad->resolver()?->id, 'version_id' => $respaldo->version_vigente_id]);
                });
        });
    }

    public function corregirInterno(RespaldoAdministrativo $respaldo, User $actor, string $motivo): void
    {
        $version = $respaldo->vigente()->firstOrFail();
        $this->transaccion->ejecutar([$version->funcionario_origen_id], function () use ($respaldo, $actor, $motivo): void {
            $respaldo = RespaldoAdministrativo::query()->with(['tramite.estadoTramite', 'ausencia.tramite.estadoTramite', 'vigente'])->lockForUpdate()->findOrFail($respaldo->id);
            Gate::forUser($actor)->authorize('correct', $respaldo);
            if ($respaldo->asignaciones()->whereNull('liberado_at')->exists()) {
                throw ValidationException::withMessages(['respaldo' => 'Libere la asignación activa antes de promover una nueva versión.']);
            }
            $ausencia = $respaldo->ausencia;
            if ($respaldo->origen !== 'AUSENCIA' || $respaldo->tramite->estadoTramite?->codigo !== 'DISPONIBLE'
                || $ausencia?->tramite?->estadoTramite?->codigo !== 'APROBADA' || $ausencia->funcionario_id !== $respaldo->vigente->funcionario_origen_id) {
                throw ValidationException::withMessages(['ausencia' => 'La fuente aprobada ya no sustenta el respaldo.']);
            }
            $datos = ['funcionario_origen_id' => $ausencia->funcionario_id, 'unidad_origen_id' => $ausencia->unidad_dotacion_id,
                'fecha_desde' => $ausencia->fecha_desde->toDateString(), 'fecha_hasta' => $ausencia->fecha_hasta->toDateString(), 'motivo_correccion' => $motivo];
            $this->sinConflictos($datos, $respaldo->id);
            $nueva = $this->version($respaldo, $actor, $datos);
            $respaldo->update(['version_vigente_id' => $nueva->id]);
            $this->historia($respaldo->tramite, $actor, 'CORREGIR_INTERNO', ['version_id' => $nueva->id, 'motivo' => $motivo]);
        });
    }

    public function proponerCorreccion(RespaldoAdministrativo $respaldo, User $actor, array $datos, UploadedFile $archivo): void
    {
        $vigente = $respaldo->vigente()->firstOrFail();
        $path = null;
        try {
            $this->transaccion->ejecutar([$vigente->funcionario_origen_id, (int) $datos['funcionario_origen_id']], function () use ($respaldo, $actor, $datos, $archivo, $vigente, &$path): void {
                $respaldo = RespaldoAdministrativo::query()->with(['tramite.estadoTramite', 'vigente'])->lockForUpdate()->findOrFail($respaldo->id);
                Gate::forUser($actor)->authorize('correct', $respaldo);
                if ($respaldo->vigente->funcionario_origen_id !== $vigente->funcionario_origen_id) {
                    throw ValidationException::withMessages(['correccion' => 'La versión vigente cambió; reintente.']);
                }
                if ($respaldo->origen !== 'EXTERNO' || $respaldo->tramite->estadoTramite?->codigo !== 'DISPONIBLE' || $respaldo->correccionPendiente()->exists()) {
                    throw ValidationException::withMessages(['correccion' => 'Ya existe una propuesta pendiente o el respaldo no admite corrección.']);
                }
                $this->sinConflictos($datos, $respaldo->id);
                $evidenciaId = $this->evidencia($respaldo->tramite, $archivo, $actor, $path);
                $nueva = $this->version($respaldo, $actor, [...$datos, 'evidencia_adjunto_id' => $evidenciaId]);
                RespaldoCorreccionPendiente::query()->create(['respaldo_id' => $respaldo->id, 'version_propuesta_id' => $nueva->id,
                    'version_base_id' => $respaldo->version_vigente_id, 'propuesto_por' => $actor->id]);
                $this->historia($respaldo->tramite, $actor, 'PROPONER_CORRECCION_EXTERNA', ['version_id' => $nueva->id, 'evidencia_adjunto_id' => $evidenciaId]);
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                Storage::disk('private')->delete($path);
            }
            throw $e;
        }
    }

    public function decidirCorreccion(RespaldoAdministrativo $respaldo, User $actor, bool $aprobar, ?string $motivo): void
    {
        $vigente = $respaldo->vigente()->firstOrFail();
        $propuesta = $respaldo->correccionPendiente?->propuesta()->firstOrFail();
        if ($propuesta === null) {
            throw ValidationException::withMessages(['correccion' => 'No hay corrección pendiente.']);
        }
        $this->transaccion->ejecutar([$vigente->funcionario_origen_id, $propuesta->funcionario_origen_id], function () use ($respaldo, $actor, $aprobar, $motivo, $vigente, $propuesta): void {
            $respaldo = RespaldoAdministrativo::query()->with(['tramite.estadoTramite', 'correccionPendiente.propuesta.evidencia'])->lockForUpdate()->findOrFail($respaldo->id);
            Gate::forUser($actor)->authorize('decide', $respaldo);
            $pendiente = $respaldo->correccionPendiente;
            if ($respaldo->origen !== 'EXTERNO' || $respaldo->tramite->estadoTramite?->codigo !== 'DISPONIBLE'
                || $pendiente === null || $pendiente->propuesto_por === $actor->id || $pendiente->version_base_id !== $respaldo->version_vigente_id) {
                throw new AuthorizationException;
            }
            if ($respaldo->version_vigente_id !== $vigente->id || $pendiente->version_propuesta_id !== $propuesta->id) {
                throw ValidationException::withMessages(['correccion' => 'La propuesta cambió; reintente.']);
            }
            if ($aprobar) {
                if ($respaldo->asignaciones()->whereNull('liberado_at')->exists()) {
                    throw ValidationException::withMessages(['respaldo' => 'Libere la asignación activa antes de aprobar la corrección.']);
                }
                $this->evidenciaRespaldo->validar($pendiente->propuesta, $respaldo->tramite_id);
                $this->sinConflictos($this->datos($pendiente->propuesta), $respaldo->id);
                $respaldo->update(['version_vigente_id' => $pendiente->version_propuesta_id]);
            } elseif (blank($motivo)) {
                throw ValidationException::withMessages(['motivo' => 'El rechazo requiere motivo.']);
            }
            $this->historia($respaldo->tramite, $actor, $aprobar ? 'AUTORIZAR_CORRECCION_EXTERNA' : 'RECHAZAR_CORRECCION_EXTERNA',
                ['version_id' => $pendiente->version_propuesta_id, 'motivo' => $motivo, 'responsabilidad_id' => $this->autoridad->resolver()?->id]);
            $pendiente->delete();
        });
    }

    private function sinConflictos(array $datos, ?int $excluirId = null): void
    {
        if ($this->conflictos->respaldoAdministrativoBajoBloqueo((int) $datos['funcionario_origen_id'], $datos['fecha_desde'], $datos['fecha_hasta'], $excluirId)) {
            throw ValidationException::withMessages(['fecha_desde' => 'Existe un respaldo superpuesto en el Banco o V3; se requiere revisión.']);
        }
    }

    private function crearTramite(User $actor, string $estadoCodigo, ?int $unidadId): Tramite
    {
        $tipo = TipoTramite::query()->where('codigo', 'RESPALDO_ADMINISTRATIVO')->where('activo', true)->firstOrFail();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', $estadoCodigo)->firstOrFail();

        return Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => $this->codigo->execute(),
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id, 'unidad_organizacional_id' => $unidadId, 'created_by' => $actor->id]);
    }

    private function version(RespaldoAdministrativo $respaldo, User $actor, array $datos): RespaldoAdministrativoVersion
    {
        app(PeriodosInclusivos::class)->validar($datos['fecha_desde'], $datos['fecha_hasta']);

        return $respaldo->versiones()->create(['numero' => ((int) $respaldo->versiones()->max('numero')) + 1,
            'funcionario_origen_id' => $datos['funcionario_origen_id'], 'unidad_origen_id' => $datos['unidad_origen_id'] ?? null,
            'fecha_desde' => $datos['fecha_desde'], 'fecha_hasta' => $datos['fecha_hasta'],
            'referencia_acto' => $datos['referencia_acto'] ?? null, 'emisor_acto' => $datos['emisor_acto'] ?? null,
            'fecha_acto' => $datos['fecha_acto'] ?? null, 'fundamento' => $datos['fundamento'] ?? null,
            'motivo_correccion' => $datos['motivo_correccion'] ?? null, 'evidencia_adjunto_id' => $datos['evidencia_adjunto_id'] ?? null,
            'registrado_por' => $actor->id]);
    }

    private function datos(RespaldoAdministrativoVersion $version): array
    {
        return ['funcionario_origen_id' => $version->funcionario_origen_id,
            'fecha_desde' => $version->fecha_desde->toDateString(), 'fecha_hasta' => $version->fecha_hasta->toDateString()];
    }

    private function evidencia(Tramite $tramite, UploadedFile $archivo, User $actor, ?string &$path): int
    {
        $mime = $archivo->getMimeType();
        if (! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw ValidationException::withMessages(['archivo' => 'La evidencia debe ser PDF o imagen.']);
        }
        $extension = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$mime];
        if ($path === null) {
            $nombre = Str::ulid().'.'.$extension;
            $path = 'respaldos/evidencias/'.$nombre;
            Storage::disk('private')->putFileAs('respaldos/evidencias', $archivo, $nombre);
        }
        $adjunto = $tramite->adjuntos()->create(['uploaded_by' => $actor->id,
            'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', basename($archivo->getClientOriginalName())) ?: 'evidencia', 255, ''),
            'stored_name' => basename($path), 'storage_path' => $path, 'mime_type' => $mime, 'size_bytes' => Storage::disk('private')->size($path),
            'sha256' => hash_file('sha256', Storage::disk('private')->path($path)), 'version' => 1, 'status' => 'ACTIVO']);

        return $adjunto->id;
    }

    private function historia(Tramite $tramite, User $actor, string $accion, array $metadata): void
    {
        $tramite->historial()->create(['user_id' => $actor->id, 'action_code' => $accion, 'to_estado_id' => $tramite->estado_tramite_id,
            'metadata' => $metadata, 'occurred_at' => now()]);
    }
}
