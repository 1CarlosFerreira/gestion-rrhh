<x-app-layout>
    <div class="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <header class="rounded-xl border border-brand-primary/20 bg-brand-primary-soft/60 px-5 py-4">
            <p class="text-xs font-semibold uppercase tracking-widest text-brand-primary-dark">Centro de trabajo</p>
            <h1 class="mt-1 text-xl font-semibold text-slate-900">Hola, {{ auth()->user()->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ now()->translatedFormat('l d \d\e F \d\e Y') }}</p>
        </header>
        <section class="grid gap-3 sm:grid-cols-2" aria-label="Indicadores principales">
            <a href="{{ route('trabajo.tareas') }}" class="rounded-xl border border-amber-200 bg-white px-5 py-4 hover:border-amber-400"><p class="text-sm font-semibold text-slate-700">Requieren mi atención</p><p class="mt-1 text-3xl font-semibold text-amber-800">{{ $totalTareas }}</p></a>
            <a href="{{ route('trabajo.seguimiento') }}" class="rounded-xl border border-slate-200 bg-white px-5 py-4 hover:border-brand-primary"><p class="text-sm font-semibold text-slate-700">En seguimiento</p><p class="mt-1 text-3xl font-semibold text-brand-primary-dark">{{ $totalSeguimiento }}</p></a>
        </section>
        <section aria-labelledby="dashboard-tareas" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4"><h2 id="dashboard-tareas" class="text-lg font-semibold text-slate-900">Tareas pendientes</h2><a href="{{ route('trabajo.tareas') }}" class="text-sm font-semibold text-brand-primary-dark hover:underline">Ver todas</a></div>
            <div class="divide-y divide-slate-100">
                @forelse($tareas as $fila)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3"><div class="min-w-0"><p class="text-xs font-semibold uppercase text-brand-primary-dark">{{ $fila['proceso'] }} · {{ $fila['unidad'] }}</p><p class="mt-1 font-mono text-sm font-semibold text-slate-900">{{ $fila['codigo'] }} <span class="font-sans font-normal text-slate-600">· {{ $fila['accion'] }}</span></p>@if(!empty($fila['responsable']))<p class="mt-1 text-xs text-slate-600">{{ $fila['estado'] }} · {{ $fila['responsable'] }} · {{ $fila['siguiente'] }}</p>@endif</div><a href="{{ $fila['href'] }}" class="text-sm font-semibold text-brand-primary-dark hover:underline">Abrir →</a></div>
                @empty<p class="px-5 py-6 text-sm text-slate-600">No tienes tareas pendientes.</p>@endforelse
            </div>
        </section>
        @if($accesos->isNotEmpty())
            <section aria-labelledby="dashboard-accesos"><h2 id="dashboard-accesos" class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-600">Accesos rápidos</h2><div class="flex flex-wrap gap-2">@foreach($accesos as [$nombre, $href])<a href="{{ $href }}" class="rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-medium text-brand-primary-dark hover:bg-brand-primary-soft">{{ $nombre }}</a>@endforeach</div></section>
        @endif
        <section aria-labelledby="dashboard-seguimiento" class="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4"><h2 id="dashboard-seguimiento" class="text-lg font-semibold text-slate-900">Seguimiento reciente</h2><a href="{{ route('trabajo.seguimiento') }}" class="text-sm font-semibold text-brand-primary-dark hover:underline">Ver todas</a></div>
            <div class="divide-y divide-slate-100">
                @forelse($seguimiento as $fila)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3"><div class="min-w-0"><p class="text-xs font-semibold uppercase text-brand-primary-dark">{{ $fila['proceso'] }} · {{ $fila['origen'] }}</p><p class="mt-1 font-mono text-sm font-semibold text-slate-900">{{ $fila['codigo'] }} <span class="font-sans font-normal text-slate-600">· {{ $fila['estado'] }}</span></p>@if(!empty($fila['responsable']))<p class="mt-1 text-xs text-slate-600">{{ $fila['responsable'] }} · {{ $fila['siguiente'] }}</p>@endif</div><a href="{{ $fila['href'] }}" class="text-sm font-semibold text-brand-primary-dark hover:underline">Consultar →</a></div>
                @empty<p class="px-5 py-6 text-sm text-slate-600">No hay trámites en seguimiento.</p>@endforelse
            </div>
        </section>
    </div>
</x-app-layout>
