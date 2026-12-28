<?php

namespace App\Actions\Respaldos;

use App\Models\ContratoFirmaRegistrada;
use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\DocumentoPlantilla;
use App\Models\TramiteAdjunto;
use App\Models\User;
use App\Services\Documentos\EmitirPdfVersionado;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class GestionarDocumentacionContrato
{
    public function __construct(private readonly TransaccionPeriodosTransitorios $transaccion, private readonly EmitirPdfVersionado $emisor) {}

    public function previsualizar(ContratoRespaldo $contrato, User $actor): string
    {
        Gate::forUser($actor)->authorize('document', $contrato);
        $contrato = $this->antecedentes($contrato->id);
        $this->validarAprobado($contrato);

        $plantilla = $this->plantilla($contrato);

        return $this->emisor->renderizar($plantilla, $this->snapshot($contrato, $plantilla));
    }

    public function generar(ContratoRespaldo $contrato, User $actor, ?string $observacion): DocumentoGenerado
    {
        Gate::forUser($actor)->authorize('document', $contrato);
        $paths = [];
        try {
            $documento = $this->transaccion->ejecutar($this->personasParaBloqueo($contrato), function () use ($contrato, $actor, $observacion, &$paths): DocumentoGenerado {
                $contrato = $this->antecedentes($contrato->id, true);
                Gate::forUser($actor)->authorize('document', $contrato);
                $this->validarAprobado($contrato);
                $plantilla = $this->plantilla($contrato);

                return $this->emisor->emitir($contrato->tramite, $actor, $plantilla, $this->snapshot($contrato, $plantilla),
                    $observacion, 'Memorandum', 'GENERAR_MEMORANDUM', $paths);
            });
        } catch (Throwable $exception) {
            $this->emisor->compensar($paths);
            throw $exception;
        }
        $this->emisor->compensar($paths, $documento->adjunto->storage_path);

        return $documento;
    }

    public function registrarEnvio(ContratoRespaldo $contrato, User $actor, string $referencia, UploadedFile $archivo): void
    {
        $this->registrarArchivo($contrato, $actor, $archivo, 'trackDocument', function (ContratoRespaldo $locked, TramiteAdjunto $adjunto) use ($actor, $referencia): void {
            $documento = $this->documentoVigente($locked);
            $this->historia($locked, $actor, 'REGISTRAR_ENVIO_DOCDIGITAL', null,
                ['documento_generado_id' => $documento->id, 'referencia' => trim($referencia), 'adjunto_id' => $adjunto->id]);
        });
    }

    public function registrarFirma(ContratoRespaldo $contrato, User $actor, string $autoridad, string $fechaFirma, UploadedFile $archivo): void
    {
        $this->registrarArchivo($contrato, $actor, $archivo, 'registerSignature', function (ContratoRespaldo $locked, TramiteAdjunto $adjunto) use ($actor, $autoridad, $fechaFirma): void {
            $documento = $this->documentoVigente($locked);
            if (! $locked->tramite->historial()->where('action_code', 'REGISTRAR_ENVIO_DOCDIGITAL')
                ->where('metadata->documento_generado_id', $documento->id)->exists()) {
                throw ValidationException::withMessages(['firma' => 'Registre primero el seguimiento DocDigital de esta versión.']);
            }
            $this->registrarFirmaBajoBloqueo($locked, $actor, $documento, $adjunto, $autoridad, $fechaFirma);
        });
    }

    public function registrarFirmaBajoBloqueo(ContratoRespaldo $contrato, User $actor, DocumentoGenerado $documento, TramiteAdjunto $adjunto, string $autoridad, string $fechaFirma): ContratoFirmaRegistrada
    {
        Gate::forUser($actor)->authorize('registerSignature', $contrato);
        if (DB::transactionLevel() === 0 || $documento->tramite_id !== $contrato->tramite_id
            || $documento->status !== 'VIGENTE' || $adjunto->tramite_id !== $contrato->tramite_id) {
            throw ValidationException::withMessages(['firma' => 'La firma requiere el documento y la evidencia del contrato vigente.']);
        }
        $firma = ContratoFirmaRegistrada::query()->create([
            'contrato_id' => $contrato->id, 'documento_generado_id' => $documento->id,
            'adjunto_id' => $adjunto->id, 'autoridad_declarada' => trim($autoridad),
            'fecha_firma_declarada' => $fechaFirma, 'registrado_por' => $actor->id, 'registrado_at' => now(),
        ]);
        $this->historia($contrato, $actor, 'REGISTRAR_FIRMA_DECLARADA', null,
            ['firma_registrada_id' => $firma->id, 'documento_generado_id' => $documento->id, 'adjunto_id' => $adjunto->id]);

        return $firma;
    }

    private function registrarArchivo(ContratoRespaldo $contrato, User $actor, UploadedFile $archivo, string $permiso, callable $registrar): void
    {
        Gate::forUser($actor)->authorize($permiso, $contrato);
        if ($archivo->getMimeType() !== 'application/pdf' || ! str_starts_with((string) file_get_contents($archivo->getRealPath()), '%PDF')) {
            throw ValidationException::withMessages(['archivo' => 'El archivo debe ser un PDF válido.']);
        }
        $name = Str::ulid().'.pdf';
        $path = 'tramites/'.$contrato->tramite->public_id.'/documentos/'.$name;
        try {
            Storage::disk('private')->putFileAs('tramites/'.$contrato->tramite->public_id.'/documentos', $archivo, $name);
            $this->transaccion->ejecutar($this->personasParaBloqueo($contrato), function () use ($contrato, $actor, $archivo, $permiso, $registrar, $path, $name): void {
                $locked = $this->antecedentes($contrato->id, true);
                Gate::forUser($actor)->authorize($permiso, $locked);
                $this->validarAprobado($locked);
                $this->documentoVigente($locked);
                $adjunto = $this->adjunto($locked, $actor, null, $path, $name, $archivo->getClientOriginalName(), 1);
                $registrar($locked, $adjunto);
            });
        } catch (Throwable $exception) {
            Storage::disk('private')->delete($path);
            throw $exception;
        }
    }

    private function antecedentes(int $id, bool $lock = false): ContratoRespaldo
    {
        $query = ContratoRespaldo::query()->with([
            'tramite.estadoTramite', 'unidadReceptora', 'respaldo.tramite', 'asignacion.version',
            'candidato', 'estamento', 'profesion', 'calidadContractual', 'tramite.creador', 'tramite.historial.usuario', 'asignacion.solicitud.tramite',
        ]);
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($id);
    }

    private function personasParaBloqueo(ContratoRespaldo $contrato): array
    {
        $actual = ContratoRespaldo::query()->with('asignacion.version')->findOrFail($contrato->id);

        return array_filter([$actual->asignacion->version->funcionario_origen_id, $actual->candidato_persona_id]);
    }

    private function validarAprobado(ContratoRespaldo $contrato): void
    {
        if ($contrato->tramite->estadoTramite?->codigo !== 'APROBADA_PARA_DOCUMENTO'
            || $contrato->candidato === null || $contrato->fecha_desde === null || $contrato->fecha_hasta === null
            || blank($contrato->cargo) || $contrato->estamento === null || $contrato->calidadContractual === null
            || $contrato->jornada_horas === null || $contrato->asignacion->liberado_at !== null
            || ! DB::table('reservas_contrato_respaldo_activas')->where('respaldo_id', $contrato->respaldo_id)->where('asignacion_id', $contrato->asignacion_id)->exists()
            || ! DB::table('reservas_contrato_persona_activas')->where('contrato_id', $contrato->id)->exists()) {
            throw ValidationException::withMessages(['documento' => 'El contrato aprobado y sus reservas deben continuar vigentes.']);
        }
    }

    private function plantilla(ContratoRespaldo $contrato): DocumentoPlantilla
    {
        $query = DocumentoPlantilla::query()->where('tipo_tramite_id', $contrato->tramite->tipo_tramite_id)
            ->where('active', true)->where('mime_type', 'application/pdf');
        $plantilla = (clone $query)->where('codigo', 'CONTRATO_MEMORANDUM')->orderByDesc('version')->first();
        if ($plantilla === null && (app()->environment('testing') || (app()->environment('local') && config('rrhh.documentos_ficticios')))) {
            $plantilla = (clone $query)->where('codigo', 'CONTRATO_MEMORANDUM_NO_OFICIAL')->orderByDesc('version')->first();
        }
        if ($plantilla === null || ! str_starts_with($plantilla->template_path, 'pdf.contratos_respaldo.')
            || ! View::exists($plantilla->template_path)
            || $plantilla->sha256 !== hash_file('sha256', resource_path('views/'.str_replace('.', '/', $plantilla->template_path).'.blade.php'))) {
            throw ValidationException::withMessages(['plantilla' => 'No existe una plantilla de memorándum vigente y verificable.']);
        }

        return $plantilla;
    }

    private function snapshot(ContratoRespaldo $contrato, DocumentoPlantilla $plantilla): array
    {
        $asignacion = $contrato->asignacion;
        $origenInterno = $contrato->respaldo->origen === 'AUSENCIA';
        $mismaUnidad = $asignacion->version->unidad_origen_id === $contrato->unidad_receptora_id;
        $aprobacion = $contrato->tramite->historial->where('action_code', 'APROBAR')->sortByDesc('id')->first();

        return [
            'schema_version' => 2, 'plantilla' => ['codigo' => $plantilla->codigo, 'version' => $plantilla->version, 'sha256' => $plantilla->sha256],
            'generado_at' => now()->toIso8601String(),
            'contrato' => ['codigo' => $contrato->tramite->codigo, 'unidad' => $contrato->unidadReceptora->nombre,
                'desde' => $contrato->fecha_desde->toDateString(), 'hasta' => $contrato->fecha_hasta->toDateString(),
                'cargo' => $contrato->cargo, 'estamento' => $contrato->estamento->nombre,
                'profesion' => $contrato->profesion?->nombre, 'calidad' => $contrato->calidadContractual->nombre,
                'jornada_horas' => $contrato->jornada_horas, 'grado_eus' => $contrato->grado_eus],
            'respaldo' => ['codigo' => $contrato->respaldo->tramite->codigo, 'version' => $asignacion->version->numero,
                'origen' => $origenInterno ? 'Ausencia de origen' : 'Respaldo externo autorizado',
                'misma_unidad' => $mismaUnidad, 'desde' => $asignacion->version->fecha_desde->toDateString(),
                'hasta' => $asignacion->version->fecha_hasta->toDateString()],
            'asignacion' => ['id' => $asignacion->id, 'directa' => $asignacion->solicitud_respaldo_id === null, 'desde' => $asignacion->fecha_desde->toDateString(), 'hasta' => $asignacion->fecha_hasta->toDateString()],
            'solicitud' => $asignacion->solicitud && $asignacion->solicitud->unidad_solicitante_id === $contrato->unidad_receptora_id
                ? ['codigo' => $asignacion->solicitud->tramite->codigo] : null,
            'revision' => ['fecha' => $aprobacion?->occurred_at?->format('d/m/Y'), 'actor' => $aprobacion?->usuario?->name, 'observacion' => $aprobacion?->observation],
            'remitente' => $contrato->tramite->creador?->name,
            // Los antecedentes personales y textos libres de origen permanecen en su expediente de acceso restringido.
            'necesidad' => 'Cobertura temporal de '.$contrato->cargo.' en la unidad receptora durante el período contractual autorizado.',
            'candidato' => ['nombre' => $contrato->candidato->nombre_completo, 'rut' => $contrato->candidato->rut],
        ];
    }

    public function documentoVigente(ContratoRespaldo $contrato): DocumentoGenerado
    {
        $documento = DocumentoGenerado::query()->with('adjunto')->where('tramite_id', $contrato->tramite_id)
            ->where('status', 'VIGENTE')->first();
        if ($documento === null || $documento->adjunto === null || $documento->adjunto->status !== 'ACTIVO') {
            throw ValidationException::withMessages(['documento' => 'Genere primero un memorándum vigente.']);
        }
        $adjunto = $documento->adjunto;
        $this->emisor->verificarIntegridad($adjunto);

        return $documento;
    }

    private function adjunto(ContratoRespaldo $contrato, User $actor, ?int $tipoId, string $path, string $name, string $original, int $version): TramiteAdjunto
    {
        $disk = Storage::disk('private');
        $size = $disk->size($path);
        $hash = hash('sha256', $disk->get($path));

        return $contrato->tramite->adjuntos()->create([
            'tipo_documento_id' => $tipoId, 'uploaded_by' => $actor->id,
            'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', basename($original)) ?: 'documento.pdf', 255, ''),
            'stored_name' => $name, 'storage_path' => $path, 'mime_type' => 'application/pdf',
            'size_bytes' => $size, 'sha256' => $hash, 'version' => $version, 'status' => 'ACTIVO',
        ]);
    }

    private function historia(ContratoRespaldo $contrato, User $actor, string $accion, ?string $observacion, array $metadata): void
    {
        $contrato->tramite->historial()->create([
            'user_id' => $actor->id, 'action_code' => $accion,
            'to_estado_id' => $contrato->tramite->estado_tramite_id,
            'observation' => $observacion, 'metadata' => $metadata, 'occurred_at' => now(),
        ]);
    }
}
