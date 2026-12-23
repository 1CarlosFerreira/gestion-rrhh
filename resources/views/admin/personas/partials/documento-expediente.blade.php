<div class="space-y-1 text-sm">
    <p class="font-medium">{{ $documento['tipo'] }}</p>
    <p>Versión {{ $documento['version'] }} · {{ isset($documento['estado_archivo']) ? 'Documento asociado: ' : '' }}<span @class(['font-semibold', 'text-emerald-800' => $documento['estado'] === 'VIGENTE', 'text-slate-600' => $documento['estado'] !== 'VIGENTE'])>{{ $documento['estado'] }}</span>
        @isset($documento['estado_archivo']) · Evidencia: {{ $documento['estado_archivo'] }} @endisset
    </p>
    <p class="text-slate-600">Fecha de registro: {{ $documento['fecha']?->format('d/m/Y') }}</p>
    <div class="nexo-actions mt-2">
        @if(($documento['categoria'] ?? null) === 'memorandum')
            <x-nexo-documento-accion :href="$documento['url']">Ver memorándum PDF</x-nexo-documento-accion>
            <x-nexo-documento-accion tipo="descargar" :href="$documento['url'].'?descargar=1'">Descargar PDF</x-nexo-documento-accion>
        @else
            <x-nexo-documento-accion tipo="descargar" :href="$documento['url']">{{ match($documento['categoria'] ?? null) { 'firma' => 'Descargar evidencia de firma', 'seguimiento' => 'Descargar evidencia de seguimiento', default => 'Descargar documento' } }}</x-nexo-documento-accion>
        @endif
    </div>
</div>
