<x-app-layout>
    <x-slot name="header"><h1 class="text-xl font-semibold text-brand-text">Historial de ausencia {{ $tramite->codigo }}</h1></x-slot>
    <div class="nexo-module mx-auto max-w-6xl space-y-5 px-4 py-8 sm:px-6"><p class="rounded-lg bg-blue-50 p-4 text-sm text-blue-900">Consulta histórica de solo lectura. Estado: {{ $tramite->estadoTramite?->nombre }}.</p>
        @include('ausencias.partials.continuidad')
        @include('ausencias.partials.antecedentes-revision', ['vinculo' => null])
        @include('ausencias.partials.historial-revision')
        <a href="{{ route('ausencias.index', ['bandeja' => 'historial']) }}" class="text-sm font-semibold text-brand-primary-dark">Volver al historial</a>
    </div>
</x-app-layout>
