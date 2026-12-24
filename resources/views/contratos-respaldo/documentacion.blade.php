@php
    $interno = Gate::allows('viewDocument', $contrato);
    $compartido = Gate::allows('viewSharedDocuments', $contrato);
    $memorandos = $interno ? $contrato->tramite->documentosGenerados->sortByDesc('version') : collect();
    $anteriores = $memorandos->where('status', '!=', 'VIGENTE');
    $firma = $contrato->firmaRegistrada;
    $versionFirmada = $firma ? $contrato->tramite->documentosGenerados->find($firma->documento_generado_id) : null;
    $firmaVigente = $firmaVisible && $vigente && $versionFirmada?->id === $vigente->id;
    $seguimientos = $interno ? $contrato->tramite->historial->where('action_code', 'REGISTRAR_ENVIO_DOCDIGITAL') : collect();
@endphp
@if($interno || $compartido)
<section id="documentacion" class="space-y-3 nexo-panel">
    <h3 class="font-semibold">Documentación contractual</h3>
    <p class="text-sm text-amber-800">Formato NO OFICIAL. La evidencia de firma no formaliza la contratación ni consume el respaldo.</p>
    @if($firmaVigente && ($interno || $puedeConsultarVigente))
        @include('contratos-respaldo.firma-documental')
    @endif
    @if($vigente && ($interno || $puedeConsultarVigente))
        <x-documento-tarjeta nombre="Memorándum de contratación" etiqueta="Última versión generada · Memorándum vigente" :version="$vigente->version" :estado="$vigente->status"
            :fecha="$vigente->generated_at->format('d/m/Y H:i')" :ver="route('contratos-respaldo.documentos.view', [$contrato, $vigente])"
            :descargar="route('contratos-respaldo.documentos.view', [$contrato, $vigente, 'descargar' => 1])" />
    @else
        <p class="rounded-lg bg-slate-50 p-3 text-sm font-medium text-slate-700">Pendiente de generación. Sin memorándum vigente.</p>
    @endif
    @can('document', $contrato)
        @if($memorandos->isEmpty())
            <div class="nexo-actions">
                <x-nexo-documento-accion :href="route('contratos-respaldo.documentos.preview', $contrato)" :secundario="true" target="_blank" rel="noopener">Previsualizar memorándum</x-nexo-documento-accion>
                <form method="POST" action="{{ route('contratos-respaldo.documentos.generate', $contrato) }}">@csrf
                    <button class="nexo-action w-full sm:w-auto">Generar documento</button>
                </form>
            </div>
        @else
            <x-documento-desplegable titulo="Generar nueva versión" :abierto="$errors->has('observacion')">
                <x-nexo-documento-accion :href="route('contratos-respaldo.documentos.preview', $contrato)" target="_blank" rel="noopener">Previsualizar memorándum</x-nexo-documento-accion>
                <form method="POST" action="{{ route('contratos-respaldo.documentos.generate', $contrato) }}" class="space-y-2">@csrf
                    <label class="block">Motivo de nueva versión <input class="w-full rounded border" name="observacion" maxlength="2000" required value="{{ old('observacion') }}"></label>
                    <button class="nexo-action">Generar nueva versión</button>
                </form>
            </x-documento-desplegable>
        @endif
        @if($vigente)
            @can('trackDocument', $contrato)
                <x-documento-desplegable titulo="Registrar seguimiento DocDigital" :abierto="$errors->hasAny(['referencia', 'archivo'])">
                    <form method="POST" enctype="multipart/form-data" action="{{ route('contratos-respaldo.documentos.track', $contrato) }}" class="space-y-2">@csrf
                        <label class="block">Referencia externa <input class="w-full rounded border" name="referencia" maxlength="255" required></label>
                        <label class="block">Archivo PDF de seguimiento <input type="file" name="archivo" accept="application/pdf" required></label>
                        <button class="nexo-action">Registrar seguimiento</button>
                    </form>
                </x-documento-desplegable>
            @endcan
            @if($seguimiento)
                @can('registerSignature', $contrato)
                    <x-documento-desplegable titulo="Registrar firma declarada" :abierto="$errors->hasAny(['autoridad_declarada', 'fecha_firma_declarada', 'firma'])">
                        <form method="POST" enctype="multipart/form-data" action="{{ route('contratos-respaldo.documentos.signed', $contrato) }}" class="space-y-2">@csrf
                            <label class="block">Autoridad firmante declarada <input class="w-full rounded border" name="autoridad_declarada" maxlength="255" required></label>
                            <label class="block">Fecha de firma declarada <input class="rounded border" type="date" name="fecha_firma_declarada" required></label>
                            <label class="block">PDF firmado <input type="file" name="archivo" accept="application/pdf" required></label>
                            <button class="nexo-action">Registrar PDF firmado</button>
                        </form>
                    </x-documento-desplegable>
                @endcan
            @endif
        @endif
        <x-documento-desplegable titulo="Devolver para revisión contractual" :abierto="$errors->has('motivo')">
            <form method="POST" action="{{ route('contratos-respaldo.documentos.return', $contrato) }}" class="space-y-2">@csrf
                <label class="block">Motivo de devolución o corrección contractual <textarea class="w-full rounded border" name="motivo" required></textarea></label>
                <button class="rounded bg-amber-600 px-3 py-2 text-white">Devolver para revisión contractual</button>
            </form>
        </x-documento-desplegable>
    @endcan
    @if($interno && ($anteriores->isNotEmpty() || $seguimientos->isNotEmpty() || ($firmaVisible && !$firmaVigente)))
        <x-documento-desplegable titulo="Historial documental y evidencias">
            @if($anteriores->isNotEmpty())
                <h4 class="font-semibold">Versiones anteriores (reemplazadas o anuladas)</h4>
                @foreach($anteriores as $documento)
                    <div class="border-b pb-3">
                        @include('contratos-respaldo.version-documento')
                        @php($emision = $contrato->tramite->historial->first(fn($evento) => $evento->action_code === 'GENERAR_MEMORANDUM' && ($evento->metadata['documento_generado_id'] ?? null) == $documento->id))
                        @if($emision)<p class="mt-1 text-sm text-slate-600">{{ $emision->usuario?->name }} @if($emision->observation) · Motivo: {{ $emision->observation }} @endif</p>@endif
                    </div>
                @endforeach
            @endif
            @if($firmaVisible && !$firmaVigente)
                @include('contratos-respaldo.firma-documental')
            @endif
            @if($seguimientos->isNotEmpty())
                <h4 class="font-semibold">Evidencia de seguimiento DocDigital</h4>
                @foreach($seguimientos as $evento)
                    @php($versionSeguimiento = $memorandos->find($evento->metadata['documento_generado_id'] ?? null))
                    <div class="space-y-2 border-b pb-3">
                        <p class="text-sm">Seguimiento manual: {{ $evento->metadata['referencia'] ?? '' }} · {{ $evento->occurred_at?->format('d-m-Y H:i') }} · {{ $evento->usuario?->name }}
                            @if($versionSeguimiento) · Memorándum versión {{ $versionSeguimiento->version }} ({{ $versionSeguimiento->status }}) @endif
                        </p>
                        @if(isset($evento->metadata['adjunto_id']))<x-nexo-documento-accion tipo="descargar" :href="route('contratos-respaldo.documentos.attachment', [$contrato, $evento->metadata['adjunto_id']])">Descargar evidencia de seguimiento</x-nexo-documento-accion>@endif
                    </div>
                @endforeach
            @endif
        </x-documento-desplegable>
    @endif
    <div class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
        <h4 class="font-semibold">Formalización definitiva pendiente</h4>
        <p>Formalización y consumo pendientes de definición institucional.</p>
    </div>
</section>
@endif
