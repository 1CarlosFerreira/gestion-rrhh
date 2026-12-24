<?php

namespace App\Actions\Ausencias;

use App\Models\DocumentoGenerado;
use App\Models\DocumentoPlantilla;
use App\Models\PersonaUnidadVinculo;
use App\Models\Tramite;
use App\Models\User;
use App\Services\Documentos\EmitirPdfVersionado;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Validation\ValidationException;
use Throwable;

class GestionarDocumentacionAusencia
{
    public function __construct(private readonly EmitirPdfVersionado $emisor) {}

    public function previsualizar(Tramite $tramite, User $actor): string
    {
        Gate::forUser($actor)->authorize('generar-documento-ausencia', $tramite);
        $plantilla = $this->plantilla($tramite);

        return $this->emisor->renderizar($plantilla, $this->snapshot($tramite, $plantilla));
    }

    public function generar(Tramite $tramite, User $actor, ?string $motivo): DocumentoGenerado
    {
        Gate::forUser($actor)->authorize('generar-documento-ausencia', $tramite);
        $paths = [];
        try {
            $documento = DB::transaction(function () use ($tramite, $actor, $motivo, &$paths) {
                $tramite = Tramite::query()->lockForUpdate()->findOrFail($tramite->id);
                Gate::forUser($actor)->authorize('generar-documento-ausencia', $tramite);
                $plantilla = $this->plantilla($tramite);

                return $this->emisor->emitir($tramite, $actor, $plantilla, $this->snapshot($tramite, $plantilla),
                    $motivo, 'Ausencia', 'GENERAR_DOCUMENTO_AUSENCIA', $paths, $tramite->ausencia->funcionario_id);
            }, 3);
        } catch (Throwable $exception) {
            $this->emisor->compensar($paths);
            throw $exception;
        }
        $this->emisor->compensar($paths, $documento->adjunto->storage_path);

        return $documento;
    }

    public function registrarSeguimiento(Tramite $tramite, User $actor, string $referencia, UploadedFile $archivo): void
    {
        Gate::forUser($actor)->authorize('generar-documento-ausencia', $tramite);
        $paths = [];
        try {
            $adjunto = DB::transaction(function () use ($tramite, $actor, $referencia, $archivo, &$paths) {
                $tramite = Tramite::query()->lockForUpdate()->findOrFail($tramite->id);
                Gate::forUser($actor)->authorize('generar-documento-ausencia', $tramite);
                $documento = $tramite->documentosGenerados()->where('status', 'VIGENTE')->first();
                if (! $documento || ! $documento->adjunto || $documento->adjunto->status !== 'ACTIVO') {
                    throw ValidationException::withMessages(['documento' => 'Genere primero un documento de ausencia vigente.']);
                }
                $this->emisor->verificarIntegridad($documento->adjunto);
                $adjunto = $this->emisor->guardarEvidencia($tramite, $actor, $archivo, $paths);
                $tramite->historial()->create([
                    'user_id' => $actor->id, 'action_code' => 'REGISTRAR_ENVIO_DOCDIGITAL',
                    'to_estado_id' => $tramite->estado_tramite_id, 'occurred_at' => now(),
                    'metadata' => ['documento_generado_id' => $documento->id, 'referencia' => trim($referencia), 'adjunto_id' => $adjunto->id],
                ]);

                return $adjunto;
            }, 3);
        } catch (Throwable $exception) {
            $this->emisor->compensar($paths);
            throw $exception;
        }
        $this->emisor->compensar($paths, $adjunto->storage_path);
    }

    private function plantilla(Tramite $tramite): DocumentoPlantilla
    {
        $plantilla = null;
        if (app()->environment('testing') || (app()->environment('local') && config('rrhh.documentos_ficticios'))) {
            $plantilla = DocumentoPlantilla::query()->where('tipo_tramite_id', $tramite->tipo_tramite_id)
                ->where('codigo', 'AUSENCIA_DOCUMENTO_NO_OFICIAL')->where('active', true)->where('mime_type', 'application/pdf')
                ->orderByDesc('version')->first();
        }
        if (! $plantilla || ! str_starts_with($plantilla->template_path, 'pdf.ausencias.') || ! View::exists($plantilla->template_path)
            || $plantilla->sha256 !== hash_file('sha256', resource_path('views/'.str_replace('.', '/', $plantilla->template_path).'.blade.php'))) {
            throw ValidationException::withMessages(['plantilla' => 'No existe una plantilla de ausencia de pruebas verificable.']);
        }

        return $plantilla;
    }

    private function snapshot(Tramite $tramite, DocumentoPlantilla $plantilla): array
    {
        $tramite->load(['creador', 'unidadOrganizacional', 'ausencia.funcionario', 'ausencia.motivo', 'ausencia.unidadDotacion', 'historial.usuario']);
        $ausencia = $tramite->ausencia;
        $vinculos = PersonaUnidadVinculo::query()->where('persona_id', $ausencia->funcionario_id)
            ->where('unidad_organizacional_id', $ausencia->unidad_dotacion_id)->vigentesEn($ausencia->fecha_desde)
            ->with(['estamento', 'profesion', 'calidadContractual'])->limit(2)->get();
        if ($vinculos->count() !== 1) {
            throw ValidationException::withMessages(['documento' => 'No existe un vínculo laboral histórico inequívoco para el inicio de esta ausencia. Revise la dotación.']);
        }
        $vinculo = $vinculos->sole();
        $gp = $tramite->historial->where('action_code', 'VALIDAR_GP')->sortByDesc('id')->first();
        $jefatura = $tramite->historial->filter(fn ($h) => $h->action_code === 'AUTORIZAR_JEFATURA' || ($h->metadata['autorizacion_jefatura_en_envio'] ?? false))->sortByDesc('id')->first();

        return [
            'schema_version' => 1, 'plantilla' => ['codigo' => $plantilla->codigo, 'version' => $plantilla->version, 'sha256' => $plantilla->sha256],
            'generado_at' => now()->toIso8601String(), 'remitente' => $tramite->creador?->name,
            'ausencia' => ['codigo' => $tramite->codigo, 'unidad_solicitante' => $tramite->unidadOrganizacional?->nombre,
                'unidad_dotacion' => $ausencia->unidadDotacion?->nombre, 'motivo' => $ausencia->motivo?->nombre,
                'desde' => $ausencia->fecha_desde->toDateString(), 'hasta' => $ausencia->fecha_hasta->toDateString(),
                'justificacion' => $ausencia->justificacion, 'modalidad' => $ausencia->modalidad_entrada, 'referencia_previa' => $ausencia->referencia_autorizacion_previa],
            'funcionario' => ['id' => $ausencia->funcionario_id, 'nombre' => $ausencia->funcionario->nombre_completo, 'rut' => $ausencia->funcionario->rut,
                'vinculo_id' => $vinculo->id, 'cargo' => $vinculo->cargo_funcion, 'estamento' => $vinculo->estamento?->nombre,
                'profesion' => $vinculo->profesion?->nombre, 'calidad' => $vinculo->calidadContractual?->nombre],
            'jefatura' => $jefatura ? ['evento_id' => $jefatura->id, 'actor' => $jefatura->usuario?->name, 'fecha' => $jefatura->occurred_at?->format('d/m/Y')] : null,
            'revision_gp' => $gp ? ['evento_id' => $gp->id, 'actor' => $gp->usuario?->name, 'fecha' => $gp->occurred_at?->format('d/m/Y'), 'observacion' => $gp->observation] : null,
        ];
    }
}
