<?php

namespace App\Services\Documentos;

use App\Models\DocumentoGenerado;
use App\Models\DocumentoPlantilla;
use App\Models\Tramite;
use App\Models\TramiteAdjunto;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmitirPdfVersionado
{
    public function renderizar(DocumentoPlantilla $plantilla, array $snapshot): string
    {
        $bytes = Pdf::loadView($plantilla->template_path, ['snapshot' => $snapshot])->setPaper('a4')->output();
        if (! str_starts_with($bytes, '%PDF')) {
            throw new \RuntimeException('El generador no produjo un PDF válido.');
        }

        return $bytes;
    }

    // El llamador debe mantener bloqueado el trámite y compensar los archivos si falla la transacción.
    public function emitir(Tramite $tramite, User $actor, DocumentoPlantilla $plantilla, array $snapshot,
        ?string $observacion, string $nombre, string $accion, array &$paths, ?int $personaId = null): DocumentoGenerado
    {
        if ($plantilla->tipoDocumento?->codigo !== 'DOCUMENTO_GENERADO' || ! $plantilla->tipoDocumento->active) {
            throw ValidationException::withMessages(['plantilla' => 'El tipo documental generado no está habilitado.']);
        }
        $tipo = $plantilla->tipo_documento_id;
        $anterior = $tramite->documentosGenerados()->where('tipo_documento_id', $tipo)->orderByDesc('version')->lockForUpdate()->first();
        if ($anterior && blank($observacion)) {
            throw ValidationException::withMessages(['observacion' => 'Indique el motivo de la nueva versión.']);
        }
        $version = ($anterior?->version ?? 0) + 1;
        $bytes = $this->renderizar($plantilla, $snapshot);
        $name = Str::ulid().'.pdf';
        $path = 'tramites/'.$tramite->public_id.'/documentos/'.$name;
        $paths[] = $path;
        $disk = Storage::disk('private');
        $disk->put($path, $bytes);
        if (! $disk->exists($path) || $disk->size($path) !== strlen($bytes) || hash('sha256', $disk->get($path)) !== hash('sha256', $bytes)) {
            throw ValidationException::withMessages(['archivo' => 'El archivo privado no conserva su integridad.']);
        }
        $anterior?->update(['status' => 'REEMPLAZADO']);
        $adjunto = $tramite->adjuntos()->create([
            'tipo_documento_id' => $tipo, 'persona_id' => $personaId, 'uploaded_by' => $actor->id,
            'original_name' => $nombre.'_'.$tramite->codigo.'_v'.$version.'.pdf',
            'stored_name' => $name, 'storage_path' => $path, 'mime_type' => 'application/pdf',
            'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'version' => $version, 'status' => 'ACTIVO',
        ]);
        $documento = $tramite->documentosGenerados()->create([
            'documento_plantilla_id' => $plantilla->id, 'tipo_documento_id' => $tipo, 'adjunto_id' => $adjunto->id,
            'version' => $version, 'generated_by' => $actor->id, 'generated_at' => now(), 'status' => 'VIGENTE', 'metadata' => $snapshot,
        ]);
        $tramite->historial()->create([
            'user_id' => $actor->id, 'action_code' => $accion, 'to_estado_id' => $tramite->estado_tramite_id, 'observation' => $observacion,
            'metadata' => ['documento_generado_id' => $documento->id, 'version' => $version, 'sha256' => $adjunto->sha256],
            'occurred_at' => now(),
        ]);

        return $documento;
    }

    public function guardarEvidencia(Tramite $tramite, User $actor, UploadedFile $archivo, array &$paths): TramiteAdjunto
    {
        $bytes = file_get_contents($archivo->getRealPath());
        if ($archivo->getMimeType() !== 'application/pdf' || ! str_starts_with((string) $bytes, '%PDF')) {
            throw ValidationException::withMessages(['archivo' => 'El archivo debe ser un PDF válido.']);
        }
        $name = Str::ulid().'.pdf';
        $path = 'tramites/'.$tramite->public_id.'/documentos/'.$name;
        $paths[] = $path;
        $disk = Storage::disk('private');
        $disk->put($path, $bytes);
        if (! $disk->exists($path) || $disk->size($path) !== strlen($bytes) || hash('sha256', $disk->get($path)) !== hash('sha256', $bytes)) {
            throw ValidationException::withMessages(['archivo' => 'El archivo privado no conserva su integridad.']);
        }

        return $tramite->adjuntos()->create([
            'uploaded_by' => $actor->id, 'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', basename($archivo->getClientOriginalName())) ?: 'documento.pdf', 255, ''),
            'stored_name' => $name, 'storage_path' => $path, 'mime_type' => 'application/pdf', 'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes), 'version' => 1, 'status' => 'ACTIVO',
        ]);
    }

    public function verificarIntegridad(TramiteAdjunto $adjunto): void
    {
        $disk = Storage::disk('private');
        if (! $disk->exists($adjunto->storage_path) || $disk->size($adjunto->storage_path) !== $adjunto->size_bytes
            || hash('sha256', $disk->get($adjunto->storage_path)) !== $adjunto->sha256) {
            throw ValidationException::withMessages(['archivo' => 'El archivo privado no conserva su integridad.']);
        }
    }

    public function compensar(array $paths, ?string $confirmado = null): void
    {
        foreach ($paths as $path) {
            if ($path !== $confirmado) {
                Storage::disk('private')->delete($path);
            }
        }
    }
}
