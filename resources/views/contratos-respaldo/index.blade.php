<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-slate-900">Contratos desde respaldos</h2></x-slot>
    <div class="nexo-module mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6">
        @can('solicitudes_respaldo.ver_recibidas')<a class="nexo-link" href="{{ route('solicitudes-respaldo.recibidas') }}">Ver respaldos recibidos</a>@endcan
        @if(request()->filled('asignacion'))<a class="nexo-link ml-3" href="{{ route('contratos-respaldo.index') }}">Ver todas las contrataciones</a>@endif
        @if ($errors->any()) <p class="rounded bg-red-50 p-3">{{ $errors->first() }}</p> @endif
        @if ($asignaciones->isNotEmpty())
            <section class="nexo-panel"><h3 class="font-semibold">Asignaciones elegibles</h3>
                @foreach ($asignaciones as $asignacion)
                    <form method="POST" action="{{ route('contratos-respaldo.store') }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-3">@csrf
                        <input type="hidden" name="asignacion_id" value="{{ $asignacion->id }}">
                        <div class="min-w-0"><p class="font-mono font-semibold text-slate-900">{{ $asignacion->respaldo->tramite->codigo }}</p><p>{{ $asignacion->unidadReceptora->nombre }}</p><p class="text-xs text-slate-500">{{ $asignacion->fecha_desde->format('d-m-Y') }} a {{ $asignacion->fecha_hasta->format('d-m-Y') }}</p></div>
                        <button class="nexo-action">Crear borrador</button>
                    </form>
                @endforeach
            </section>
        @endif
        <section class="nexo-panel"><h3 class="font-semibold">Contrataciones</h3>
            @forelse ($contratos as $contrato)
                <article class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 py-4"><div class="min-w-0"><a class="nexo-link font-mono" href="{{ route('contratos-respaldo.show', $contrato) }}">{{ $contrato->tramite->codigo }}</a><p class="mt-1">{{ $contrato->unidadReceptora->nombre }}</p></div>@php($etapa = $contrato->etapa())
                    <div class="text-sm"><strong>{{ $etapa['etapa'] }}</strong><p>{{ $etapa['responsable'] }} · {{ $etapa['accion'] }}</p></div><a class="nexo-link" href="{{ route('contratos-respaldo.show', $contrato) }}">Ver detalle</a></article>
            @empty <p>No hay contrataciones en esta bandeja.</p> @endforelse
            {{ $contratos->links() }}
        </section>
    </div>
</x-app-layout>
