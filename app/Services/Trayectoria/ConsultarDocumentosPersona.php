<?php

namespace App\Services\Trayectoria;

use App\Models\ContratoRespaldo;
use App\Models\DocumentoGenerado;
use App\Models\Persona;
use App\Models\RespaldoAdministrativoVersion;
use App\Models\TramiteAdjunto;
use App\Services\Accesos\AccesoOperativoService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

class ConsultarDocumentosPersona
{
    public function consultar(Persona $persona, array $ausenciaIds, array $reemplazoIds): LengthAwarePaginator
    {
        $filas = collect();

        // La identidad del documento se obtiene del snapshot de cada versión.
        $interno = Gate::allows('reviewAny', ContratoRespaldo::class);
        $actor = auth()->user();
        if ($interno || ($actor->hasRole('Solicitante') && $actor->can('contratos_respaldo.consultar_documentos') && $actor->can('contratos_respaldo.ver'))) {
            ContratoRespaldo::query()->whereHas('tramite.documentosGenerados', fn ($q) => $q->where('metadata->candidato->rut', $persona->rut))
                ->when(! $interno, fn ($q) => $q->whereIn('unidad_receptora_id', app(AccesoOperativoService::class)->unidadesAccesibles($actor, now())->pluck('id')))
                ->with(['tramite.documentosGenerados.adjunto', 'tramite.estadoTramite', 'candidato', 'unidadReceptora', 'firmaRegistrada.adjunto', 'firmaRegistrada.documento.adjunto', 'formalizacion.incorporacion', 'ultimoRetraso'])
                ->when($interno, fn ($q) => $q->with(['tramite.historial', 'tramite.adjuntos']))
                ->chunkById(100, function ($contratos) use ($persona, $filas, $interno): void {
                    foreach ($contratos as $contrato) {
                        foreach ($contrato->tramite->documentosGenerados as $documento) {
                            if (($documento->metadata['candidato']['rut'] ?? null) !== $persona->rut || ! $documento->adjunto || Gate::denies('viewGeneratedDocument', [$contrato, $documento])) {
                                continue;
                            }
                            $filas->push($this->fila($documento->adjunto, 'Memorándum generado', $contrato->tramite->codigo,
                                $documento->version, $documento->status, route('contratos-respaldo.documentos.view', [$contrato, $documento])) + ['categoria' => 'memorandum', 'interno' => $interno, 'etapa' => $documento->status === 'VIGENTE' ? $contrato->etapa() : null, 'formalizado' => $contrato->formalizacion !== null]);
                            foreach ($interno ? $contrato->tramite->historial : [] as $evento) {
                                if (($evento->metadata['documento_generado_id'] ?? null) != $documento->id || $evento->action_code !== 'REGISTRAR_ENVIO_DOCDIGITAL') {
                                    continue;
                                }
                                $adjunto = $contrato->tramite->adjuntos->find($evento->metadata['adjunto_id'] ?? null);
                                if ($adjunto) {
                                    $filas->push($this->fila($adjunto, 'Evidencia de seguimiento DocDigital', $contrato->tramite->codigo,
                                        $documento->version, $documento->status, route('contratos-respaldo.documentos.attachment', [$contrato, $adjunto])) + ['categoria' => 'seguimiento', 'estado_archivo' => $adjunto->status]);
                                }
                            }
                            $firma = $contrato->firmaRegistrada;
                            if ($firma && $firma->documento_generado_id === $documento->id && ($adjunto = $firma->adjunto) && Gate::allows('viewDocumentAttachment', [$contrato, $adjunto])) {
                                $filas->push($this->fila($adjunto, 'PDF con firma declarada (sin verificación)', $contrato->tramite->codigo,
                                    $documento->version, $documento->status, route('contratos-respaldo.documentos.attachment', [$contrato, $adjunto])) + ['categoria' => 'firma', 'estado_archivo' => $adjunto->status, 'fecha_firma' => $firma->fecha_firma_declarada]);
                            }
                        }
                    }
                });
        }

        DocumentoGenerado::query()->whereHas('tramite.ausencia', fn ($q) => $q->whereIn('id', $ausenciaIds))
            ->where('metadata->funcionario->id', $persona->id)->with(['tramite.tipoTramite', 'tramite.estadoTramite', 'tramite.ausencia', 'tramite.unidadOrganizacional', 'adjunto'])
            ->chunkById(100, function ($documentos) use ($filas): void {
                foreach ($documentos as $documento) {
                    if (Gate::denies('ver-documento-ausencia', [$documento->tramite, $documento])) {
                        continue;
                    }
                    $filas->push($this->fila($documento->adjunto, 'Documento de ausencia', $documento->tramite->codigo,
                        $documento->version, $documento->status, route('ausencias.documentos.view', [$documento->tramite, $documento])) + ['categoria' => 'ausencia']);
                }
            });

        if (auth()->user()->can('tramites.adjuntos.descargar')) {
            TramiteAdjunto::query()->where('persona_id', $persona->id)->with(['tramite.tipoTramite', 'tipoDocumento', 'documentoGenerado'])
                ->where(function ($q) use ($ausenciaIds, $reemplazoIds) {
                    $q->whereHas('tramite.ausencia', fn ($a) => $a->whereIn('id', $ausenciaIds))
                        ->orWhereHas('tramite.reemplazo', fn ($r) => $r->whereIn('id', $reemplazoIds));
                })->chunkById(100, function ($adjuntos) use ($filas): void {
                    foreach ($adjuntos as $adjunto) {
                        if (($adjunto->tramite->tipoTramite?->codigo === 'AUSENCIA' && $adjunto->documentoGenerado) || Gate::denies('view', $adjunto->tramite)) {
                            continue;
                        }
                        $filas->push($this->fila($adjunto, $adjunto->tipoDocumento?->nombre ?? 'Adjunto', $adjunto->tramite->codigo,
                            $adjunto->version, $adjunto->documentoGenerado?->status ?? $adjunto->status,
                            route('reemplazos.adjuntos.download', [$adjunto->tramite, $adjunto])));
                    }
                });
        }

        // Los PDF históricos identifican a las personas en su propia versión.
        if (auth()->user()->can('tramites.adjuntos.descargar') || auth()->user()->can('reemplazos.generar_documento')) {
            DocumentoGenerado::query()->whereHas('tramite.tipoTramite', fn ($q) => $q->where('codigo', 'REEMPLAZO'))
                ->where(fn ($q) => $q->where('metadata->reemplazante->rut', $persona->rut)->orWhere('metadata->funcionario->rut', $persona->rut))
                ->with(['tramite.tipoTramite', 'tramite.reemplazo', 'adjunto'])->chunkById(100, function ($documentos) use ($filas): void {
                    foreach ($documentos as $documento) {
                        if (! $documento->adjunto || ! $documento->tramite->reemplazo) {
                            continue;
                        }
                        if ($documento->status === 'VIGENTE' && Gate::allows('generar-documento-reemplazo', $documento->tramite)) {
                            $url = route('reemplazos.documentos.download', [$documento->tramite, $documento]);
                        } elseif (auth()->user()->can('tramites.adjuntos.descargar') && Gate::allows('view', $documento->tramite)) {
                            $url = route('reemplazos.adjuntos.download', [$documento->tramite, $documento->adjunto]);
                        } else {
                            continue;
                        }
                        $filas->push($this->fila($documento->adjunto, 'PDF de reemplazo V2/V3', $documento->tramite->codigo,
                            $documento->version, $documento->status, $url));
                    }
                });
        }

        if (auth()->user()->can('respaldos.ver_adjuntos')) {
            RespaldoAdministrativoVersion::query()->where('funcionario_origen_id', $persona->id)->whereNotNull('evidencia_adjunto_id')
                ->with(['respaldo.tramite', 'evidencia'])->chunkById(100, function ($versiones) use ($filas): void {
                    foreach ($versiones as $version) {
                        if (! $version->evidencia || Gate::denies('documents', $version->respaldo)) {
                            continue;
                        }
                        $filas->push($this->fila($version->evidencia, 'Evidencia de respaldo', $version->respaldo->tramite->codigo,
                            $version->numero, $version->respaldo->version_vigente_id === $version->id ? 'VIGENTE' : 'Versión histórica',
                            route('respaldos.evidence.download', [$version->respaldo->tramite, $version->evidencia])));
                    }
                });
        }

        // Conservar cada expediente junto en una página para comparar sus versiones.
        $filas = $filas->unique('id')->sortByDesc('fecha')->groupBy('codigo')->values();
        $pagina = LengthAwarePaginator::resolveCurrentPage('documentos');

        return new LengthAwarePaginator($filas->forPage($pagina, 10), $filas->count(), 10, $pagina,
            ['path' => request()->url(), 'pageName' => 'documentos', 'query' => request()->query()]);
    }

    private function fila(TramiteAdjunto $adjunto, string $tipo, string $codigo, int $version, string $estado, string $url): array
    {
        return ['id' => $adjunto->id, 'tipo' => $tipo, 'codigo' => $codigo, 'version' => $version,
            'estado' => $estado, 'fecha' => $adjunto->created_at, 'url' => $url];
    }
}
