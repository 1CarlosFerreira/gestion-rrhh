<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Registrar desde ausencia aprobada</h2></x-slot>
    <div class="mx-auto max-w-5xl space-y-4 px-4 py-6">
        <a class="text-brand-primary underline" href="{{ route('respaldos.index') }}">Volver al Banco</a>
        <p class="text-sm text-gray-600">El registro es manual. Los antecedentes se recuperan de la ausencia aprobada.</p>
        <form method="GET" class="flex gap-2 rounded bg-white p-4 shadow"><input class="flex-1 rounded border-gray-300" name="buscar" value="{{ request('buscar') }}" placeholder="Código de ausencia"><button class="rounded bg-brand-primary px-4 text-white">Buscar</button></form>
        <div class="space-y-3">
            @forelse ($ausencias as $ausencia)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded bg-white p-4 shadow"><div><strong>{{ $ausencia->tramite->codigo }}</strong> · {{ $ausencia->funcionario->nombre_completo }}<div class="text-sm text-gray-600">{{ $ausencia->unidadDotacion->nombre }} · {{ $ausencia->fecha_desde->format('d/m/Y') }} – {{ $ausencia->fecha_hasta->format('d/m/Y') }}</div></div><form method="POST" action="{{ route('respaldos.internal.store', $ausencia->tramite) }}">@csrf<button class="rounded bg-brand-primary px-4 py-2 text-white">Registrar respaldo</button></form></div>
            @empty <p class="rounded bg-white p-5 text-gray-600">No hay ausencias aprobadas elegibles para esta búsqueda.</p> @endforelse
        </div>
        {{ $ausencias->links() }}
    </div>
</x-app-layout>
