<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-brand-text">{{ $perfilListado === 'gp' ? 'Ausencias pendientes de Gestión de Personas' : ($perfilListado === 'jefatura' ? 'Ausencias pendientes de jefatura' : ($perfilListado === 'ambas' ? 'Ausencias pendientes de decisión' : 'Gestión de Ausencias')) }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ $perfilListado === 'general' ? 'Borradores y solicitudes disponibles según su permiso y alcance. Las decisiones pendientes se muestran cuando corresponde.' : 'Solicitudes pendientes de su decisión. Una solicitud decidida deja de aparecer aquí.' }}</p>
            </div>
            @can('crear-ausencia')
                <a href="{{ route('ausencias.create') }}" class="rounded-md bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-dark focus:outline-none focus:ring-2 focus:ring-brand-primary focus:ring-offset-2">Nueva ausencia</a>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl space-y-4 px-4 sm:px-6 lg:px-8">
            @if(session('status') && session('status_user_id') === auth()->id())<div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>@endif
            <div class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                <p class="text-sm text-gray-600">{{ $tramites->total() }} {{ $tramites->total() === 1 ? ($perfilListado === 'general' ? 'ausencia disponible' : 'ausencia pendiente de decisión') : ($perfilListado === 'general' ? 'ausencias disponibles' : 'ausencias pendientes de decisión') }}</p>
                @if($tramites->isEmpty())
                    <p class="mt-4 rounded-lg bg-gray-50 p-5 text-sm text-gray-600">{{ $perfilListado === 'general' ? 'No hay ausencias disponibles en su alcance autorizado.' : 'No hay ausencias pendientes de su decisión.' }}</p>
                @else
                    <ul class="mt-4 divide-y divide-gray-100">
                        @foreach($tramites as $tramite)
                            <li class="flex flex-wrap items-center justify-between gap-3 py-4">
                                <div>
                                    <p class="font-semibold text-gray-900">{{ $tramite->codigo }}</p>
                                    <p class="mt-1 text-sm text-gray-600">{{ $tramite->estadoTramite?->nombre }}</p>
                                    <p class="mt-1 text-sm text-gray-600">{{ $tramite->unidadOrganizacional?->nombre }} · {{ $tramite->ausencia?->unidadDotacion?->nombre }}</p>
                                    <p class="mt-1 text-sm text-gray-600">{{ $tramite->ausencia?->funcionario?->nombre_completo }} · {{ $tramite->ausencia?->fecha_desde?->format('d/m/Y') }}–{{ $tramite->ausencia?->fecha_hasta?->format('d/m/Y') }}</p>
                                </div>
                                @if(Gate::allows('autorizar-jefatura-ausencia', $tramite) || Gate::allows('validar-gp-ausencia', $tramite))
                                    <a href="{{ route('ausencias.decision', $tramite) }}" class="rounded-md border border-brand-primary/30 px-3 py-2 text-sm font-semibold text-brand-primary-dark">Revisar ausencia</a>
                                @elseif(Gate::allows('editar-ausencia', $tramite))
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
