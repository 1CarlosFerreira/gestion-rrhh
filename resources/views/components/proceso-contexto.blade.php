@props(['etapa', 'siguiente', 'responsable', 'hitos' => []])
<section class="nexo-panel space-y-2" aria-label="Situación del proceso">
    <h3 class="font-semibold text-brand-primary-dark">Etapa actual: {{ $etapa }}</h3>
    @if(count($hitos))
        <ul class="flex flex-wrap gap-2 text-sm" aria-label="Hitos registrados">
            @foreach($hitos as $hito)<li class="rounded bg-emerald-50 px-2 py-1 text-emerald-900">{{ $hito }}</li>@endforeach
        </ul>
    @endif
    <p class="text-sm"><strong>Siguiente acción:</strong> {{ $siguiente }}</p>
    <p class="text-sm"><strong>Responsable:</strong> {{ $responsable }}</p>
    {{ $slot }}
</section>
