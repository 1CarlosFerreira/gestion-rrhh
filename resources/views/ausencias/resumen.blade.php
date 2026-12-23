<x-app-layout>
    <x-slot name="header">
        <nav aria-label="Ruta de navegación" class="mb-2 text-sm text-gray-500"><a href="{{ route('ausencias.index') }}" class="hover:text-brand-primary-dark">Ausencias</a><span class="mx-2" aria-hidden="true">/</span>Resumen</nav>
        <h1 class="text-xl font-semibold text-brand-text">Resumen de ausencia</h1>
    </x-slot>

    <div class="nexo-module py-8">
        <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
            @include('ausencias.partials.continuidad')
            <div class="rounded-xl border border-gray-100 bg-white p-6 shadow-sm">
                <dl class="grid gap-5 sm:grid-cols-2">
                    <div><dt class="text-sm font-medium text-gray-600">Código</dt><dd class="mt-1 text-gray-900">{{ $tramite->codigo }}</dd></div>
                    <div><dt class="text-sm font-medium text-gray-600">Estado</dt><dd class="mt-1 text-gray-900">{{ $tramite->estadoTramite?->nombre }}</dd></div>
                    <div><dt class="text-sm font-medium text-gray-600">Funcionario</dt><dd class="mt-1 text-gray-900">{{ $tramite->ausencia?->funcionario?->nombre_completo }}</dd></div>
                    <div><dt class="text-sm font-medium text-gray-600">Unidad de dotación</dt><dd class="mt-1 text-gray-900">{{ $tramite->ausencia?->unidadDotacion?->nombre }}</dd></div>
                    <div><dt class="text-sm font-medium text-gray-600">Período</dt><dd class="mt-1 text-gray-900">{{ $tramite->ausencia?->fecha_desde?->format('d/m/Y') }}–{{ $tramite->ausencia?->fecha_hasta?->format('d/m/Y') }}</dd></div>
                    <div><dt class="text-sm font-medium text-gray-600">Unidad solicitante</dt><dd class="mt-1 text-gray-900">{{ $tramite->unidadOrganizacional?->nombre }}</dd></div>
                </dl>
                <a href="{{ route('ausencias.index') }}" class="mt-6 inline-block text-sm font-medium text-brand-primary-dark underline">Volver al listado</a>
            </div>
        </div>
    </div>
</x-app-layout>
