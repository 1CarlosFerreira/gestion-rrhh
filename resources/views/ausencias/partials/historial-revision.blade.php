<section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm" aria-labelledby="historial-titulo">
    <h2 id="historial-titulo" class="text-lg font-semibold">Historial de tramitación</h2>
    <ol class="mt-4 divide-y divide-gray-100 text-sm">
        @foreach($tramite->historial as $evento)
            <li class="py-3"><p class="font-medium">{{ str_replace('_', ' ', $evento->action_code) }} @if($evento->estadoDestino) · {{ $evento->estadoDestino->nombre }} @endif</p><p class="text-gray-600">{{ $evento->occurred_at?->format('d/m/Y H:i') }} · {{ $evento->usuario?->persona?->nombre_completo ?? $evento->usuario?->name ?? 'Responsable no disponible' }}</p>@if($evento->observation)<p class="mt-1 whitespace-pre-wrap">{{ $evento->observation }}</p>@endif</li>
        @endforeach
    </ol>
</section>
