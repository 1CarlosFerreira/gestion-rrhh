<x-app-layout>
    <x-slot name="header"><div class="flex items-center justify-between gap-3"><h1 class="text-xl font-semibold text-brand-text">{{ $bandeja === 'por_decidir' ? 'Ausencias pendientes de jefatura' : ($bandeja === 'por_validar' ? 'Ausencias pendientes de Gestión de Personas' : 'Gestión de Ausencias') }}</h1>@can('crear-ausencia')<a href="{{ route('ausencias.create') }}" class="rounded-md bg-brand-primary px-4 py-2 text-sm font-semibold text-white">Nueva ausencia</a>@endcan</div></x-slot>
    <div class="nexo-module mx-auto max-w-7xl space-y-5 px-4 py-8 sm:px-6">
        @if(session('status') && session('status_user_id') === auth()->id())<div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm">{{ session('status') }}</div>@endif
        @php($etiquetas = ['resumen' => 'Resumen', 'por_completar' => 'Por completar', 'en_tramite' => 'En trámite', 'por_decidir' => 'Por decidir', 'por_validar' => 'Por validar', 'historial' => 'Historial'])
        <nav aria-label="Bandejas de ausencias" class="flex flex-wrap gap-2">@foreach($disponibles as $nombre)<a href="{{ route('ausencias.index', ['bandeja' => $nombre]) }}" @class(['rounded-md border px-3 py-2 text-sm font-semibold', 'border-brand-primary bg-brand-primary-soft text-brand-primary-dark' => $bandeja === $nombre, 'border-gray-200 bg-white text-gray-700' => $bandeja !== $nombre])>{{ $etiquetas[$nombre] }} ({{ $conteos[$nombre] }})</a>@endforeach</nav>
        <form method="GET" action="{{ route('ausencias.index') }}" class="grid gap-3 rounded-xl bg-white p-4 shadow-sm sm:grid-cols-3 lg:grid-cols-6">
            <input type="hidden" name="bandeja" value="{{ $bandeja }}">
            <label class="text-sm">Código<input name="buscar" value="{{ $filtros['buscar'] ?? '' }}" maxlength="50" class="mt-1 w-full rounded-md border-gray-300"></label>
            <label class="text-sm">Estado<select name="estado" class="mt-1 w-full rounded-md border-gray-300"><option value="">Todos</option>@foreach(['BORRADOR' => 'Borrador', 'DEVUELTA_PARA_CORRECCION' => 'Devuelta', 'ENVIADA_JEFATURA' => 'En jefatura', 'ENVIADA_GESTION_PERSONAS' => 'En Gestión de Personas', 'APROBADA' => 'Aprobada'] as $codigo => $nombre)<option value="{{ $codigo }}" @selected(($filtros['estado'] ?? '') === $codigo)>{{ $nombre }}</option>@endforeach</select></label>
            <label class="text-sm">Unidad solicitante<select name="unidad" class="mt-1 w-full rounded-md border-gray-300"><option value="">Todas</option>@foreach($unidades as $unidad)<option value="{{ $unidad->id }}" @selected((int)($filtros['unidad'] ?? 0) === $unidad->id)>{{ $unidad->nombre }}</option>@endforeach</select></label>
            <label class="text-sm">Desde<input type="date" name="fecha_desde" value="{{ $filtros['fecha_desde'] ?? '' }}" class="mt-1 w-full rounded-md border-gray-300"></label>
            <label class="text-sm">Hasta<input type="date" name="fecha_hasta" value="{{ $filtros['fecha_hasta'] ?? '' }}" class="mt-1 w-full rounded-md border-gray-300"></label>
            <button class="self-end rounded-md bg-brand-primary px-4 py-2 text-sm font-semibold text-white">Filtrar</button>
        </form>
        <section class="nexo-panel" aria-label="{{ $etiquetas[$bandeja] }}"><p class="text-sm text-gray-600">{{ $tramites->total() }} solicitudes disponibles</p><ul class="mt-3 divide-y divide-gray-100">
            @forelse($tramites as $tramite)
                <li class="flex flex-wrap items-center justify-between gap-3 py-4"><div class="min-w-0"><div class="flex flex-wrap items-center gap-2"><p class="font-mono font-semibold text-slate-900">{{ $tramite->codigo }}</p><x-status-badge :estado="$tramite->estadoTramite" /></div><p class="mt-1 text-sm text-gray-600">{{ $tramite->unidadOrganizacional?->nombre }} · {{ $tramite->ausencia?->unidadDotacion?->nombre }}</p><p class="text-sm text-gray-600">{{ $tramite->ausencia?->funcionario?->nombre_completo }} · {{ $tramite->ausencia?->fecha_desde?->format('d/m/Y') }}–{{ $tramite->ausencia?->fecha_hasta?->format('d/m/Y') }}</p></div>
                    @if($bandeja === 'por_decidir' || $bandeja === 'por_validar')<a href="{{ route('ausencias.decision', $tramite) }}" class="text-sm font-semibold text-brand-primary-dark">Revisar ausencia</a>
                    @elseif($bandeja === 'por_completar')<a href="{{ route('ausencias.edit', $tramite) }}" class="text-sm font-semibold text-brand-primary-dark">Continuar borrador</a>
                    @elseif($bandeja === 'historial')<a href="{{ route('ausencias.historial', $tramite) }}" class="text-sm font-semibold text-brand-primary-dark">Ver historial</a>
                    @else<a href="{{ route('ausencias.resumen', $tramite) }}" class="text-sm font-semibold text-brand-primary-dark">Consultar resumen</a>@endif
                </li>
            @empty<li class="py-5 text-sm text-gray-600">No hay ausencias en esta bandeja.</li>@endforelse
        </ul><div class="mt-4">{{ $tramites->links() }}</div></section>
    </div>
</x-app-layout>
