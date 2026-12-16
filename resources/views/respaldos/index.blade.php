<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Banco de Respaldos</h2></x-slot>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-6 sm:px-6">
        @if (session('status')) <p role="status" class="rounded bg-green-50 p-3 text-green-900">{{ session('status') }}</p> @endif
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-600">La disponibilidad administrativa no autoriza coberturas fuera del período indicado.</p>
            @can('create', App\Models\RespaldoAdministrativo::class)
                <div class="flex gap-3"><a class="text-brand-primary underline" href="{{ route('respaldos.create') }}">Desde ausencia aprobada</a><a class="text-brand-primary underline" href="{{ route('respaldos.external.create') }}">Origen externo excepcional</a></div>
            @endcan
        </div>
        <form method="GET" class="grid gap-3 rounded bg-white p-4 shadow sm:grid-cols-3 lg:grid-cols-6">
            <label class="text-sm">Código o referencia<input class="mt-1 w-full rounded border-gray-300" name="buscar" value="{{ $filtros['buscar'] ?? '' }}"></label>
            <label class="text-sm">Origen<select class="mt-1 w-full rounded border-gray-300" name="origen"><option value="">Todos</option><option value="AUSENCIA" @selected(($filtros['origen'] ?? '') === 'AUSENCIA')>Ausencia</option><option value="EXTERNO" @selected(($filtros['origen'] ?? '') === 'EXTERNO')>Externo</option></select></label>
            <label class="text-sm">Situación<select class="mt-1 w-full rounded border-gray-300" name="estado"><option value="">Todas</option>@foreach (['PENDIENTE_AUTORIZACION' => 'Pendiente', 'DISPONIBLE' => 'Disponible', 'RECHAZADO' => 'Rechazado'] as $codigo => $nombre)<option value="{{ $codigo }}" @selected(($filtros['estado'] ?? '') === $codigo)>{{ $nombre }}</option>@endforeach</select></label>
            <label class="text-sm">Unidad<select class="mt-1 w-full rounded border-gray-300" name="unidad"><option value="">Todas</option>@foreach ($unidades as $unidad)<option value="{{ $unidad->id }}" @selected(($filtros['unidad'] ?? '') == $unidad->id)>{{ $unidad->nombre }}</option>@endforeach</select></label>
            <label class="text-sm">Desde<input type="date" class="mt-1 w-full rounded border-gray-300" name="fecha_desde" value="{{ $filtros['fecha_desde'] ?? '' }}"></label>
            <label class="text-sm">Hasta<input type="date" class="mt-1 w-full rounded border-gray-300" name="fecha_hasta" value="{{ $filtros['fecha_hasta'] ?? '' }}"></label>
            <button class="rounded bg-brand-primary px-4 py-2 text-white sm:col-span-3 lg:col-span-6">Filtrar</button>
        </form>
        <div class="overflow-x-auto rounded bg-white shadow">
            <table class="min-w-full divide-y text-sm"><thead class="bg-gray-50 text-left"><tr><th class="p-3">Código</th><th class="p-3">Funcionario</th><th class="p-3">Origen</th><th class="p-3">Período autorizado</th><th class="p-3">Disponibilidad administrativa</th><th class="p-3">Acción</th></tr></thead><tbody class="divide-y">
                @forelse ($respaldos as $respaldo)
                    <tr><td class="p-3">{{ $respaldo->tramite->codigo }}</td><td class="p-3">{{ $respaldo->vigente->funcionario?->nombre_completo }}</td><td class="p-3">{{ $respaldo->origen === 'AUSENCIA' ? 'Ausencia' : 'Externo' }}</td><td class="p-3">{{ $respaldo->vigente->fecha_desde->format('d/m/Y') }} – {{ $respaldo->vigente->fecha_hasta->format('d/m/Y') }}</td><td class="p-3">{{ $respaldo->tramite->estadoTramite->nombre }}</td><td class="p-3"><a class="text-brand-primary underline" href="{{ route('respaldos.show', $respaldo->tramite) }}">Ver detalle</a></td></tr>
                @empty <tr><td colspan="6" class="p-6 text-center text-gray-600">No hay respaldos para los filtros seleccionados.</td></tr> @endforelse
            </tbody></table>
        </div>
        {{ $respaldos->links() }}
    </div>
</x-app-layout>
