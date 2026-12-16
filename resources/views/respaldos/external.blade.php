<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">{{ $respaldo ? 'Proponer corrección externa' : 'Registrar origen externo excepcional' }}</h2></x-slot>
    <div class="mx-auto max-w-3xl px-4 py-6">
        <form method="POST" enctype="multipart/form-data" action="{{ $respaldo ? route('respaldos.external.correct', $respaldo->tramite) : route('respaldos.external.store') }}" class="grid gap-4 rounded bg-white p-6 shadow sm:grid-cols-2">
            @csrf
            @if ($errors->any()) <div role="alert" class="rounded bg-red-50 p-3 text-red-800 sm:col-span-2">{{ $errors->first() }}</div> @endif
            <label class="text-sm">Funcionario de origen *<select required name="funcionario_origen_id" class="mt-1 w-full rounded border-gray-300"><option value="">Seleccione</option>@foreach ($personas as $persona)<option value="{{ $persona->id }}" @selected(old('funcionario_origen_id', $respaldo?->vigente?->funcionario_origen_id) == $persona->id)>{{ $persona->nombre_completo }} · {{ $persona->rut }}</option>@endforeach</select></label>
            <label class="text-sm">Unidad de origen<select name="unidad_origen_id" class="mt-1 w-full rounded border-gray-300"><option value="">No corresponde</option>@foreach ($unidades as $unidad)<option value="{{ $unidad->id }}" @selected(old('unidad_origen_id', $respaldo?->vigente?->unidad_origen_id) == $unidad->id)>{{ $unidad->nombre }}</option>@endforeach</select></label>
            @foreach (['fecha_desde' => 'Inicio del período', 'fecha_hasta' => 'Término del período', 'fecha_acto' => 'Fecha del acto'] as $campo => $titulo)
                <label class="text-sm">{{ $titulo }} *<input required type="date" name="{{ $campo }}" value="{{ old($campo, $respaldo?->vigente?->{$campo}?->format('Y-m-d')) }}" class="mt-1 w-full rounded border-gray-300"></label>
            @endforeach
            @foreach (['referencia_acto' => 'Referencia administrativa', 'emisor_acto' => 'Emisor'] as $campo => $titulo)
                <label class="text-sm">{{ $titulo }} *<input required name="{{ $campo }}" value="{{ old($campo, $respaldo?->vigente?->{$campo}) }}" class="mt-1 w-full rounded border-gray-300"></label>
            @endforeach
            <label class="text-sm sm:col-span-2">Fundamento *<textarea required name="fundamento" rows="3" class="mt-1 w-full rounded border-gray-300">{{ old('fundamento', $respaldo?->vigente?->fundamento) }}</textarea></label>
            @if ($respaldo)<label class="text-sm sm:col-span-2">Motivo de corrección *<textarea required name="motivo_correccion" rows="2" class="mt-1 w-full rounded border-gray-300">{{ old('motivo_correccion') }}</textarea></label>@endif
            <label class="text-sm sm:col-span-2">Documento de evidencia *<input required type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 w-full rounded border-gray-300"></label>
            <p class="text-sm text-gray-600 sm:col-span-2">La propuesta requiere autorización de la jefatura competente de Gestión de Personas. El proponente no puede autorizarla.</p>
            <button class="rounded bg-brand-primary px-4 py-2 text-white sm:col-span-2">{{ $respaldo ? 'Enviar corrección' : 'Registrar propuesta' }}</button>
        </form>
    </div>
</x-app-layout>
