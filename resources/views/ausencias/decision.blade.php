<x-app-layout>
    <x-slot name="header">
        <h1 class="text-xl font-semibold text-brand-text">Decidir ausencia {{ $tramite->codigo }}</h1>
    </x-slot>
    <div class="nexo-module mx-auto max-w-6xl space-y-5 px-4 py-8 sm:px-6">
        @include('ausencias.partials.continuidad')
        @include('ausencias.partials.antecedentes-revision')
        @if($calidadAutoridad)<p class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm">Interviene como: {{ match($calidadAutoridad) { 'TITULAR' => 'titular', 'SUBROGANTE' => 'subrogante', default => 'superior competente' } }}</p>@endif
        @include('ausencias.partials.historial-revision')
        @if($adjuntos->isNotEmpty())
            <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm" aria-label="Documentos del expediente"><h2 class="text-lg font-semibold">Documentos del expediente</h2><ul class="mt-3 space-y-2 text-sm">@foreach($adjuntos as $adjunto)<li>{{ $adjunto->original_name }} · versión {{ $adjunto->version }}</li>@endforeach</ul></section>
        @endif
        @if($errors->any())<div role="alert" class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ route('ausencias.decidir', $tramite) }}" class="space-y-4 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
            @csrf
            <label for="observacion" class="block text-sm font-medium">Observación (obligatoria al devolver)</label>
            <textarea id="observacion" name="observacion" rows="3" maxlength="2000" class="w-full rounded-md border-gray-300">{{ old('observacion') }}</textarea>
            <x-input-error :messages="$errors->get('observacion')" />
            @if($tramite->estadoTramite?->codigo === 'ENVIADA_GESTION_PERSONAS' && $tramite->ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA')
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="antecedente_validado" value="1" class="mt-1 rounded border-gray-300">Validé la referencia de autorización previa indicada</label>
                <x-input-error :messages="$errors->get('antecedente_validado')" />
            @endif
            <div class="flex flex-wrap gap-3">
                @if($tramite->estadoTramite?->codigo === 'ENVIADA_JEFATURA')
                    <button type="submit" name="accion" value="AUTORIZAR_JEFATURA" class="rounded-md bg-brand-primary px-4 py-2 text-sm font-semibold text-white">Autorizar como jefatura</button>
                    <button type="submit" name="accion" value="DEVOLVER_JEFATURA" class="rounded-md border px-4 py-2 text-sm font-semibold">Devolver</button>
                @else
                    <button type="submit" name="accion" value="VALIDAR_GP" class="rounded-md bg-brand-primary px-4 py-2 text-sm font-semibold text-white">Validar en Gestión de Personas</button>
                    <button type="submit" name="accion" value="DEVOLVER_GP" class="rounded-md border px-4 py-2 text-sm font-semibold">Devolver</button>
                @endif
            </div>
        </form>
        <a href="{{ route('ausencias.index') }}" class="text-sm text-brand-primary-dark underline">Volver al listado</a>
    </div>
</x-app-layout>
