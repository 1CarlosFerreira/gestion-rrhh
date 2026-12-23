@php($ausenciaInicial = $ausenciaInicial ?? null)
<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ isset($solicitud) ? 'Editar solicitud' : 'Nueva solicitud de respaldos' }}</h2></x-slot>
    <div class="nexo-module mx-auto max-w-3xl p-6">
        @if($errors->any()) <div role="alert" class="mb-4 rounded bg-red-50 p-3 text-red-800"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div> @endif
        <form class="space-y-4 nexo-panel" method="POST" action="{{ isset($solicitud) ? route('solicitudes-respaldo.update', $solicitud) : route('solicitudes-respaldo.store') }}">
            @csrf @isset($solicitud) @method('PUT') @endisset
            <label class="block">Unidad solicitante
                <select class="mt-1 w-full rounded border-gray-300" name="unidad_solicitante_id" required>
                    @foreach($unidades as $unidad)<option value="{{ $unidad->id }}" @selected(old('unidad_solicitante_id', $solicitud->unidad_solicitante_id ?? $ausenciaInicial?->tramite->unidad_organizacional_id ?? null) == $unidad->id)>{{ $unidad->nombre }}</option>@endforeach
                </select>
            </label>
            <label class="block">Unidad receptora
                <select class="mt-1 w-full rounded border-gray-300" name="unidad_receptora_id" required>
                    @foreach($unidades as $unidad)<option value="{{ $unidad->id }}" @selected(old('unidad_receptora_id', $solicitud->unidad_receptora_id ?? $ausenciaInicial?->tramite->unidad_organizacional_id ?? null) == $unidad->id)>{{ $unidad->nombre }}</option>@endforeach
                </select>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label>Desde<input class="mt-1 w-full rounded border-gray-300" type="date" name="fecha_desde" required value="{{ old('fecha_desde', isset($solicitud) ? $solicitud->fecha_desde->toDateString() : ($ausenciaInicial?->fecha_desde?->toDateString() ?? '')) }}"></label>
                <label>Hasta<input class="mt-1 w-full rounded border-gray-300" type="date" name="fecha_hasta" required value="{{ old('fecha_hasta', isset($solicitud) ? $solicitud->fecha_hasta->toDateString() : ($ausenciaInicial?->fecha_hasta?->toDateString() ?? '')) }}"></label>
            </div>
            <label class="block">Cantidad de respaldos<input class="mt-1 w-full rounded border-gray-300" type="number" min="1" max="100" name="cantidad" required value="{{ old('cantidad', $solicitud->cantidad ?? 1) }}"></label>
            <label class="block">Justificación<textarea class="mt-1 w-full rounded border-gray-300" name="justificacion" maxlength="2000" required>{{ old('justificacion', $solicitud->justificacion ?? '') }}</textarea></label>
            <label class="block">Ausencia aprobada relacionada (opcional)<select class="mt-1 w-full rounded border-gray-300" name="tramite_ausencia_id"><option value="">Sin vínculo</option>@foreach($ausencias as $ausencia)<option value="{{ $ausencia->id }}" @selected(old('tramite_ausencia_id', $solicitud->tramite_ausencia_id ?? $ausenciaInicial?->id ?? null) == $ausencia->id)>{{ $ausencia->tramite->codigo }}</option>@endforeach</select></label>
            <button class="nexo-action">Guardar borrador</button>
        </form>
    </div>
</x-app-layout>
