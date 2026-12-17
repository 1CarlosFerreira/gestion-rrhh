<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Asignación directa de respaldo</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 p-6">
        @if($errors->any())<p role="alert" class="rounded bg-red-50 p-3 text-red-800">{{ $errors->first() }}</p>@endif
        <form method="GET" class="flex flex-wrap gap-3 rounded bg-white p-4 shadow"><label>Desde<input type="date" name="fecha_desde" class="block rounded border-gray-300" required value="{{ request('fecha_desde') }}"></label><label>Hasta<input type="date" name="fecha_hasta" class="block rounded border-gray-300" required value="{{ request('fecha_hasta') }}"></label><button class="self-end rounded bg-brand-primary px-4 py-2 text-white">Buscar compatibles</button></form>
        @if(request()->filled('fecha_desde'))
            <form method="POST" action="{{ route('solicitudes-respaldo.direct.store') }}" class="space-y-4 rounded bg-white p-5 shadow">@csrf
                <input type="hidden" name="fecha_desde" value="{{ request('fecha_desde') }}"><input type="hidden" name="fecha_hasta" value="{{ request('fecha_hasta') }}">
                <label class="block">Respaldo<select name="respaldo_id" class="mt-1 w-full rounded border-gray-300" required><option value="">Seleccione</option>@foreach($compatibles as $respaldo)<option value="{{ $respaldo->id }}">{{ $respaldo->tramite->codigo }} · {{ $respaldo->vigente->fecha_desde->format('d/m/Y') }} – {{ $respaldo->vigente->fecha_hasta->format('d/m/Y') }}</option>@endforeach</select></label>
                <label class="block">Unidad receptora<select name="unidad_receptora_id" class="mt-1 w-full rounded border-gray-300" required><option value="">Seleccione</option>@foreach($unidades as $unidad)<option value="{{ $unidad->id }}">{{ $unidad->nombre }}</option>@endforeach</select></label>
                <label class="block">Fundamento<textarea name="fundamento" class="mt-1 w-full rounded border-gray-300" maxlength="2000" required></textarea></label>
                <button class="rounded bg-brand-primary px-4 py-2 text-white" @disabled($compatibles->isEmpty())>Asignar directamente</button>
            </form>
        @endif
    </div>
</x-app-layout>
