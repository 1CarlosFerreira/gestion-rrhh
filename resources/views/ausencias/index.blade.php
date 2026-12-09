<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-brand-text">Gestión de Ausencias</h1>
                <p class="mt-1 text-sm text-gray-600">Borradores de unidades solicitantes y dotaciones en su alcance autorizado.</p>
            </div>
            @can('crear-ausencia')
                <a href="{{ route('ausencias.create') }}" class="rounded-md bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-dark focus:outline-none focus:ring-2 focus:ring-brand-primary focus:ring-offset-2">Nueva ausencia</a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-4 px-4 sm:px-6 lg:px-8">
            <div class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-600">{{ $tramites->total() }} {{ $tramites->total() === 1 ? 'borrador disponible' : 'borradores disponibles' }}</p>
                @if($tramites->isEmpty())
                    <p class="mt-4 rounded-lg bg-gray-50 p-5 text-sm text-gray-600">Todavía no hay borradores de ausencia en su alcance autorizado.</p>
                @else
                    <ul class="mt-4 divide-y divide-gray-100">
                        @foreach($tramites as $tramite)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-4">
                                <div>
                                    <p class="font-semibold text-gray-900">{{ $tramite->codigo }}</p>
                                    <p class="mt-1 text-sm text-gray-600">{{ $tramite->unidadOrganizacional?->nombre }} · {{ $tramite->ausencia?->unidadDotacion?->nombre }}</p>
                                    <p class="mt-1 text-sm text-gray-600">{{ $tramite->ausencia?->funcionario?->nombre_completo }} · {{ $tramite->ausencia?->fecha_desde?->format('d/m/Y') }}–{{ $tramite->ausencia?->fecha_hasta?->format('d/m/Y') }}</p>
                                </div>
                                @can('editar-ausencia', $tramite)
                                    <a href="{{ route('ausencias.edit', $tramite) }}" class="rounded-md border border-brand-primary/30 px-3 py-2 text-sm font-semibold text-brand-primary-dark hover:bg-brand-primary-soft focus:outline-none focus:ring-2 focus:ring-brand-primary">Continuar borrador</a>
                                @else
                                    <a href="{{ route('ausencias.resumen', $tramite) }}" class="rounded-md border border-brand-primary/30 px-3 py-2 text-sm font-semibold text-brand-primary-dark hover:bg-brand-primary-soft focus:outline-none focus:ring-2 focus:ring-brand-primary">Consultar resumen</a>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            {{ $tramites->links() }}
        </div>
    </div>
</x-app-layout>
