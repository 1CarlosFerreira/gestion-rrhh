<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Solicitudes de respaldos</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-4 p-6">
        @if(session('status')) <p role="status" class="rounded bg-green-50 p-3">{{ session('status') }}</p> @endif
        <div class="flex flex-wrap gap-4">
            @can('solicitudes_respaldo.crear')<a class="text-brand-primary underline" href="{{ route('solicitudes-respaldo.create') }}">Nueva solicitud</a>@endcan
            @if($gp)<a class="text-brand-primary underline" href="{{ route('solicitudes-respaldo.direct') }}">Asignación directa</a>@endif
            @can('solicitudes_respaldo.ver_recibidas')<a class="text-brand-primary underline" href="{{ route('solicitudes-respaldo.recibidas') }}">Asignaciones recibidas</a>@endcan
        </div>
        <div class="overflow-x-auto rounded bg-white shadow"><table class="min-w-full text-sm"><thead class="bg-gray-50 text-left"><tr><th class="p-3">Código</th><th class="p-3">Unidad</th><th class="p-3">Período</th><th class="p-3">Progreso</th><th class="p-3">Estado</th></tr></thead><tbody>
            @forelse($solicitudes as $solicitud)
                <tr class="border-t"><td class="p-3"><a class="text-brand-primary underline" href="{{ route('solicitudes-respaldo.show', $solicitud) }}">{{ $solicitud->tramite->codigo }}</a></td><td class="p-3">{{ $solicitud->unidadReceptora->nombre }}</td><td class="p-3">{{ $solicitud->fecha_desde->format('d/m/Y') }} – {{ $solicitud->fecha_hasta->format('d/m/Y') }}</td><td class="p-3">{{ $solicitud->cantidad_asignada }}/{{ $solicitud->cantidad }}; pendiente {{ max(0, $solicitud->cantidad - $solicitud->cantidad_asignada) }}</td><td class="p-3">{{ $solicitud->tramite->estadoTramite->nombre }}</td></tr>
            @empty <tr><td colspan="5" class="p-5 text-center">No hay solicitudes autorizadas.</td></tr> @endforelse
        </tbody></table></div>
        {{ $solicitudes->links() }}
    </div>
</x-app-layout>
