<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Respaldos recibidos</h2></x-slot>
    <div class="nexo-module mx-auto max-w-5xl space-y-4 p-6">
        @if(session('status'))<p role="status" class="rounded bg-green-50 p-3">{{ session('status') }}</p>@endif
        <div class="nexo-table"><table class="min-w-full text-sm"><thead class="bg-gray-50 text-left"><tr><th class="p-3">Respaldo</th><th class="p-3">Unidad</th><th class="p-3">Período autorizado</th><th class="p-3">Período asignado</th><th class="p-3">Situación</th><th class="p-3">Contratación</th>@if($gp)<th class="p-3">Acción</th>@endif</tr></thead><tbody>
            @forelse($asignaciones as $asignacion)<tr class="border-t"><td class="p-3">{{ $asignacion->respaldo->tramite->codigo }}</td><td class="p-3">{{ $asignacion->unidadReceptora->nombre }}</td><td class="p-3">{{ $asignacion->version->fecha_desde->format('d/m/Y') }} – {{ $asignacion->version->fecha_hasta->format('d/m/Y') }}</td><td class="p-3">{{ $asignacion->fecha_desde->format('d/m/Y') }} – {{ $asignacion->fecha_hasta->format('d/m/Y') }}</td><td class="p-3">{{ $asignacion->liberado_at ? 'Liberada' : 'Activa' }}</td><td class="p-3">@include('solicitudes-respaldo.continuidad-contrato')</td>@if($gp)<td class="p-3">@if(!$asignacion->liberado_at)<form method="POST" action="{{ route('solicitudes-respaldo.release', $asignacion) }}" class="flex gap-2">@csrf<input name="motivo" class="w-44 rounded border-gray-300" placeholder="Motivo" required><button class="text-red-700 underline">Liberar</button></form>@else <span class="text-gray-500">{{ $asignacion->motivo_liberacion }}</span> @endif</td>@endif</tr>
            @empty <tr><td colspan="{{ $gp ? 7 : 6 }}" class="p-5 text-center">No hay asignaciones recibidas.</td></tr> @endforelse
        </tbody></table></div>{{ $asignaciones->links() }}
    </div>
</x-app-layout>
