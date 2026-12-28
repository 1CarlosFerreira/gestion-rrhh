<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-5 px-4 py-8 sm:px-6 lg:px-8">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div><p class="text-xs font-semibold uppercase tracking-widest text-brand-primary">Mi trabajo</p><h1 class="mt-1 text-2xl font-semibold text-slate-900">{{ $tareas ? 'Tareas pendientes' : 'Solicitudes y seguimiento' }}</h1><p class="mt-1 text-sm text-slate-600">{{ $tareas ? 'Acciones que puedes realizar ahora.' : 'Trámites visibles dentro de tu ámbito autorizado.' }}</p></div>
            <a href="{{ route('dashboard') }}" class="text-sm font-semibold text-brand-primary-dark hover:underline">Volver al Dashboard</a>
        </header>
        <form method="GET" class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-5" aria-label="Filtros del centro de trabajo">
            <label class="text-xs font-semibold text-slate-600">Proceso<select name="proceso" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">Todos</option>@foreach($procesos as $codigo => $nombre)<option value="{{ $codigo }}" @selected(($filtros['proceso'] ?? '') === $codigo)>{{ $nombre }}</option>@endforeach</select></label>
            <label class="text-xs font-semibold text-slate-600">Estado<select name="estado" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">Todos</option>@foreach($estados as $estado)<option value="{{ $estado->codigo }}" @selected(($filtros['estado'] ?? '') === $estado->codigo)>{{ $estado->nombre }}</option>@endforeach</select></label>
            <label class="text-xs font-semibold text-slate-600">Unidad<select name="unidad" class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">Todas</option>@foreach($unidades as $unidad)<option value="{{ $unidad->id }}" @selected((string) ($filtros['unidad'] ?? '') === (string) $unidad->id)>{{ $unidad->nombre }}</option>@endforeach</select></label>
            <label class="text-xs font-semibold text-slate-600">Código<input name="codigo" value="{{ $filtros['codigo'] ?? '' }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm" maxlength="50" placeholder="Prefijo"></label>
            <div class="flex items-end gap-2"><button type="submit" class="rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-dark">Filtrar</button><a href="{{ $tareas ? route('trabajo.tareas') : route('trabajo.seguimiento') }}" class="rounded-lg px-3 py-2 text-sm text-slate-600 hover:bg-slate-100">Limpiar</a></div>
        </form>
        <section class="overflow-hidden rounded-xl border border-slate-200 bg-white" aria-label="Resultados">
            <div class="border-b border-slate-100 px-5 py-3 text-sm text-slate-600">{{ $registros->total() }} {{ $registros->total() === 1 ? 'trámite' : 'trámites' }}</div>
            <div class="divide-y divide-slate-100">
                @forelse($filas as $fila)
                    <article class="grid gap-3 px-5 py-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-center">
                        <div class="min-w-0"><p class="text-xs font-semibold uppercase tracking-wide text-brand-primary-dark">{{ $fila['proceso'] }}</p><p class="mt-1 font-mono text-sm font-semibold text-slate-900">{{ $fila['codigo'] }}</p><p class="mt-1 truncate text-sm text-slate-600">{{ $fila['unidad'] }}</p></div>
                        <div class="text-sm"><p class="font-medium text-slate-800">{{ $tareas ? $fila['accion'] : $fila['estado'] }}</p><p class="mt-1 text-xs text-slate-500">{{ $fila['origen'] }} · {{ $fila['fecha']?->format('d/m/Y') ?? 'Sin fecha' }}</p>@if(!empty($fila['responsable']))<p class="mt-1 text-xs text-slate-600">@if($tareas){{ $fila['estado'] }} · @endif{{ $fila['responsable'] }} · {{ $fila['siguiente'] }}</p>@endif</div>
                        <a href="{{ $fila['href'] }}" class="inline-flex justify-center rounded-lg border border-brand-primary/30 bg-brand-primary-soft px-3 py-2 text-sm font-semibold text-brand-primary-dark hover:bg-brand-primary-soft/70">{{ $tareas ? $fila['accion'] : 'Consultar' }}</a>
                    </article>
                @empty
                    <p class="px-5 py-7 text-sm text-slate-600">{{ $tareas ? 'No tienes tareas pendientes.' : 'No hay trámites visibles con estos filtros.' }}</p>
                @endforelse
            </div>
        </section>
        {{ $registros->links() }}
    </div>
</x-app-layout>
