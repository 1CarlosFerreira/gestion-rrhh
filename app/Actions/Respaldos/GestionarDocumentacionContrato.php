<?php

namespace App\Actions\Respaldos;

use App\Models\ContratoFirmaRegistrada;
use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\DocumentoPlantilla;
use App\Models\TipoDocumento;
use App\Models\TramiteAdjunto;
use App\Models\User;
use App\Services\Respaldos\TransaccionPeriodosTransitorios;
use Barryvdh\DomPDF\Facade\Pdf;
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
    public function __construct(private readonly TransaccionPeriodosTransitorios $transaccion) {}

    public function previsualizar(ContratoRespaldo $contrato, User $actor): string
    {
        Gate::forUser($actor)->authorize('document', $contrato);
        $contrato = $this->antecedentes($contrato->id);
        $this->validarAprobado($contrato);

        $plantilla = $this->plantilla($contrato);

        return $this->pdf($plantilla, $this->snapshot($contrato, $plantilla));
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
                $tipo = TipoDocumento::query()->where('codigo', 'DOCUMENTO_GENERADO')->where('active', true)->firstOrFail();
                $anterior = DocumentoGenerado::query()->where('tramite_id', $contrato->tramite_id)
                    ->where('tipo_documento_id', $tipo->id)->orderByDesc('version')->lockForUpdate()->first();
                if ($anterior !== null && blank($observacion)) {
                    throw ValidationException::withMessages(['observacion' => 'Indique el motivo de la nueva versión.']);
                }
                $version = ($anterior?->version ?? 0) + 1;
                $snapshot = $this->snapshot($contrato, $plantilla);
                $bytes = $this->pdf($plantilla, $snapshot);
                $name = Str::ulid().'.pdf';
                $path = 'tramites/'.$contrato->tramite->public_id.'/documentos/'.$name;
                $paths[] = $path;
                Storage::disk('private')->put($path, $bytes);
                $this->verificarArchivo($path, strlen($bytes), hash('sha256', $bytes));
                $anterior?->update(['status' => 'REEMPLAZADO']);
                $adjunto = $this->adjunto($contrato, $actor, $tipo->id, $path, $name,
                    'Memorandum_'.$contrato->tramite->codigo.'_v'.$version.'.pdf', $version);
                $documento = DocumentoGenerado::query()->create([
                    'tramite_id' => $contrato->tramite_id, 'documento_plantilla_id' => $plantilla->id,
                    'tipo_documento_id' => $tipo->id, 'adjunto_id' => $adjunto->id, 'version' => $version,
                    'generated_by' => $actor->id, 'generated_at' => now(), 'status' => 'VIGENTE', 'metadata' => $snapshot,
                ]);
                $this->historia($contrato, $actor, 'GENERAR_MEMORANDUM', $observacion,
                    ['documento_generado_id' => $documento->id, 'version' => $version, 'sha256' => $adjunto->sha256]);

                return $documento;
            });
        } catch (Throwable $exception) {
            $this->compensarArchivos($paths);
            throw $exception;
        }
        $this->compensarArchivos($paths, $documento->adjunto->storage_path);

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
            $firma = ContratoFirmaRegistrada::query()->create([
                'contrato_id' => $locked->id, 'documento_generado_id' => $documento->id,
                'adjunto_id' => $adjunto->id, 'autoridad_declarada' => trim($autoridad),
                'fecha_firma_declarada' => $fechaFirma, 'registrado_por' => $actor->id, 'registrado_at' => now(),
            ]);
            $this->historia($locked, $actor, 'REGISTRAR_FIRMA_DECLARADA', null,
                ['firma_registrada_id' => $firma->id, 'documento_generado_id' => $documento->id, 'adjunto_id' => $adjunto->id]);
        });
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
            'candidato', 'estamento', 'profesion', 'calidadContractual',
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
        return [
            'schema_version' => 1, 'plantilla' => ['codigo' => $plantilla->codigo, 'version' => $plantilla->version, 'sha256' => $plantilla->sha256],
            'generado_at' => now()->toIso8601String(),
            'contrato' => ['codigo' => $contrato->tramite->codigo, 'unidad' => $contrato->unidadReceptora->nombre,
                'desde' => $contrato->fecha_desde->toDateString(), 'hasta' => $contrato->fecha_hasta->toDateString(),
                'cargo' => $contrato->cargo, 'estamento' => $contrato->estamento->nombre,
                'profesion' => $contrato->profesion?->nombre, 'calidad' => $contrato->calidadContractual->nombre,
                'jornada_horas' => $contrato->jornada_horas, 'grado_eus' => $contrato->grado_eus],
            'respaldo' => ['codigo' => $contrato->respaldo->tramite->codigo],
            'candidato' => ['nombre' => $contrato->candidato->nombre_completo, 'rut' => $contrato->candidato->rut],
        ];
    }

    private function pdf(DocumentoPlantilla $plantilla, array $snapshot): string
    {
        $bytes = Pdf::loadView($plantilla->template_path, ['snapshot' => $snapshot])->setPaper('a4')->output();
        if (! str_starts_with($bytes, '%PDF')) {
            throw new \RuntimeException('El generador no produjo un PDF válido.');
        }

        return $bytes;
    }

    private function documentoVigente(ContratoRespaldo $contrato): DocumentoGenerado
    {
        $documento = DocumentoGenerado::query()->with('adjunto')->where('tramite_id', $contrato->tramite_id)
            ->where('status', 'VIGENTE')->first();
        if ($documento === null || $documento->adjunto === null || $documento->adjunto->status !== 'ACTIVO') {
            throw ValidationException::withMessages(['documento' => 'Genere primero un memorándum vigente.']);
        }
        $adjunto = $documento->adjunto;
        $this->verificarArchivo($adjunto->storage_path, $adjunto->size_bytes, $adjunto->sha256);

        return $documento;
    }

    private function verificarArchivo(string $path, int $size, string $sha256): void
    {
        $disk = Storage::disk('private');
        if (! $disk->exists($path) || $disk->size($path) !== $size || hash('sha256', $disk->get($path)) !== $sha256) {
            throw ValidationException::withMessages(['archivo' => 'El archivo privado no conserva su integridad.']);
        }
    }

    private function compensarArchivos(array $paths, ?string $confirmado = null): void
    {
        foreach ($paths as $path) {
            if ($path !== $confirmado) {
                Storage::disk('private')->delete($path);
            }
        }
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
