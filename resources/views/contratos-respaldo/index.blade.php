<x-app-layout>
    <x-slot name="header"><h2>Contratos desde respaldos</h2></x-slot>
    <div class="mx-auto max-w-5xl space-y-6 p-6">
        @if ($errors->any()) <p class="rounded bg-red-50 p-3">{{ $errors->first() }}</p> @endif
        @if ($asignaciones->isNotEmpty())
            <section class="rounded bg-white p-5 shadow"><h3 class="font-semibold">Asignaciones elegibles</h3>
                @foreach ($asignaciones as $asignacion)
                    <form method="POST" action="{{ route('contratos-respaldo.store') }}" class="flex items-center justify-between border-t py-2">@csrf
                        <input type="hidden" name="asignacion_id" value="{{ $asignacion->id }}">
                        <span>{{ $asignacion->respaldo->tramite->codigo }} · {{ $asignacion->unidadReceptora->nombre }} · {{ $asignacion->fecha_desde->format('d-m-Y') }} a {{ $asignacion->fecha_hasta->format('d-m-Y') }}</span>
                        <button class="rounded bg-blue-700 px-3 py-2 text-white">Crear borrador</button>
                    </form>
                @endforeach
            </section>
        @endif
        <section class="rounded bg-white p-5 shadow"><h3 class="font-semibold">Contrataciones</h3>
            @forelse ($contratos as $contrato)
                <a class="block border-t py-2 text-blue-700 underline" href="{{ route('contratos-respaldo.show', $contrato) }}">{{ $contrato->tramite->codigo }} · {{ $contrato->unidadReceptora->nombre }} · {{ $contrato->tramite->estadoTramite->nombre }}</a>
            @empty <p>No hay contrataciones en esta bandeja.</p> @endforelse
            {{ $contratos->links() }}
        </section>
    </div>
</x-app-layout>
