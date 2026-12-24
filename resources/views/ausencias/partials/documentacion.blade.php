@php
    $documentos = $tramite->documentosGenerados->filter(fn($documento) => Gate::allows('ver-documento-ausencia', [$tramite, $documento]))->sortByDesc('version');
    $vigente = $documentos->firstWhere('status', 'VIGENTE');
    $anteriores = $documentos->where('status', '!=', 'VIGENTE');
    $puedeGenerar = Gate::allows('generar-documento-ausencia', $tramite);
@endphp
@if($documentos->isNotEmpty() || $puedeGenerar)
<section class="nexo-panel space-y-3" id="documentacion-ausencia">
    <h3 class="font-semibold">Documento de ausencia de personal</h3>
    <p class="text-sm text-amber-900">Formato NO OFICIAL. Documenta la ausencia aprobada sin formalizar una contratación.</p>
    @if($vigente)
        <x-documento-tarjeta nombre="Documento de ausencia de personal" :version="$vigente->version" :estado="$vigente->status"
            :fecha="$vigente->generated_at->format('d/m/Y H:i')" :ver="route('ausencias.documentos.view', [$tramite, $vigente])"
            :descargar="route('ausencias.documentos.view', [$tramite, $vigente, 'descargar' => 1])" />
    @else
        <p class="rounded-lg bg-slate-50 p-3 text-sm font-medium text-slate-700">Pendiente de generación. Sin documento vigente.</p>
    @endif
    @if($puedeGenerar)
        @if($documentos->isEmpty())
            <div class="nexo-actions">
                <x-nexo-documento-accion :href="route('ausencias.documentos.preview', $tramite)" :secundario="true" target="_blank" rel="noopener">Previsualizar documento</x-nexo-documento-accion>
                <form method="POST" action="{{ route('ausencias.documentos.generate', $tramite) }}">@csrf
                    <button class="nexo-action w-full sm:w-auto">Generar documento de ausencia</button>
                </form>
            </div>
        @else
            <x-documento-desplegable titulo="Generar nueva versión" :abierto="$errors->has('observacion')">
                <x-nexo-documento-accion :href="route('ausencias.documentos.preview', $tramite)" target="_blank" rel="noopener">Previsualizar documento</x-nexo-documento-accion>
                <form method="POST" action="{{ route('ausencias.documentos.generate', $tramite) }}" class="space-y-2">@csrf
                    <label class="block">Motivo de nueva versión <input name="observacion" maxlength="2000" required value="{{ old('observacion') }}"></label>
                    <button class="nexo-action">Generar nueva versión</button>
                </form>
            </x-documento-desplegable>
        @endif
        @if($vigente)
            <x-documento-desplegable titulo="Registrar seguimiento DocDigital" :abierto="$errors->hasAny(['referencia', 'archivo'])">
                <form method="POST" enctype="multipart/form-data" action="{{ route('ausencias.documentos.track', $tramite) }}" class="space-y-2">@csrf
                    <label class="block">Referencia externa <input name="referencia" required maxlength="255"></label>
                    <label class="block">Evidencia PDF <input type="file" name="archivo" accept="application/pdf" required></label>
                    <button class="nexo-action">Registrar seguimiento</button>
                </form>
            </x-documento-desplegable>
        @endif
    @endif
    @php($seguimientos = $puedeGenerar ? $tramite->historial->where('action_code', 'REGISTRAR_ENVIO_DOCDIGITAL') : collect())
    @if($anteriores->isNotEmpty() || $seguimientos->isNotEmpty())
        <x-documento-desplegable titulo="Historial documental y evidencias">
            @foreach($anteriores as $documento)
                <div class="border-b pb-3">
                    <p class="text-sm font-medium">Versión {{ $documento->version }} · {{ $documento->status }} · {{ $documento->generated_at->format('d/m/Y H:i') }}</p>
                    @php($emision = $tramite->historial->first(fn($evento) => $evento->action_code === 'GENERAR_DOCUMENTO_AUSENCIA' && ($evento->metadata['documento_generado_id'] ?? null) == $documento->id))
                    @if($emision)<p class="text-sm text-slate-600">{{ $emision->usuario?->name }} @if($emision->observation) · Motivo: {{ $emision->observation }} @endif</p>@endif
                    <div class="nexo-actions mt-2">
                        <x-nexo-documento-accion :href="route('ausencias.documentos.view', [$tramite, $documento])">Ver PDF</x-nexo-documento-accion>
                        <x-nexo-documento-accion tipo="descargar" :href="route('ausencias.documentos.view', [$tramite, $documento, 'descargar' => 1])">Descargar PDF</x-nexo-documento-accion>
                    </div>
                </div>
            @endforeach
            @foreach($seguimientos as $evento)
                @php($version = $documentos->find($evento->metadata['documento_generado_id'] ?? null))
                @if($version && isset($evento->metadata['adjunto_id']))
                    <div class="space-y-2">
                        <p class="text-sm">Seguimiento manual · versión {{ $version->version }} · {{ $evento->metadata['referencia'] }} · {{ $evento->occurred_at?->format('d/m/Y H:i') }} · {{ $evento->usuario?->name }}</p>
                        <x-nexo-documento-accion tipo="descargar" :href="route('ausencias.documentos.attachment', [$tramite, $evento->metadata['adjunto_id']])">Descargar evidencia de seguimiento</x-nexo-documento-accion>
                    </div>
                @endif
            @endforeach
        </x-documento-desplegable>
    @endif
</section>
@endif
