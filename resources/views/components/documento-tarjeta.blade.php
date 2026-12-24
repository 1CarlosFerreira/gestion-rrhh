@props(['nombre', 'version', 'fecha', 'estado', 'ver', 'descargar', 'etiqueta' => null])
<article class="rounded-xl border border-slate-200 bg-white p-4 space-y-3" aria-label="{{ $nombre }}">
    <h4 class="font-semibold text-slate-900">{{ $nombre }}</h4>
    @if($etiqueta)<p class="text-sm font-medium text-brand-primary-dark">{{ $etiqueta }}</p>@endif
    <div class="flex flex-wrap items-center gap-2">
        <p class="text-sm text-slate-600">Versión {{ $version }} · Fecha de generación: {{ $fecha }}</p>
        <span @class(['rounded-full px-2.5 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-900' => $estado === 'VIGENTE', 'bg-slate-100 text-slate-700' => $estado !== 'VIGENTE'])>{{ $estado }}</span>
    </div>
    <div class="nexo-actions">
        <x-nexo-documento-accion :href="$ver">Ver PDF</x-nexo-documento-accion>
        <x-nexo-documento-accion tipo="descargar" :href="$descargar">Descargar PDF</x-nexo-documento-accion>
    </div>
    {{ $slot }}
</article>
