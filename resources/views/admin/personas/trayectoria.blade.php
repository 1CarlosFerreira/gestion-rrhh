<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Hoja de vida institucional</h2></x-slot>
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        <a class="text-sm text-blue-700 underline" href="{{ route('admin.personas.show', $persona) }}">Volver a la ficha</a>
        <header class="rounded-xl bg-white p-6 shadow-sm">
            <p class="text-sm text-gray-500">Identificación</p>
            <h1 class="text-2xl font-semibold">{{ $persona->nombre_completo }}</h1>
            <p class="mt-1 text-sm">RUT {{ $persona->rut }} · {{ $persona->active ? 'Identidad activa' : 'Identidad inactiva' }}</p>
            <p class="mt-3 text-sm text-gray-600">Los contratos pendientes no constituyen dotación. La incorporación contractual permanece bloqueada hasta resolver DF060.</p>
        </header>
        <nav aria-label="Secciones de la hoja de vida" class="flex flex-wrap gap-4 text-sm text-blue-700 underline">
            <a href="#dotacion">Dotación</a><a href="#contratos">Contrataciones</a><a href="#ausencias">Ausencias</a><a href="#reemplazos">Reemplazos</a><a href="#trayectoria">Línea temporal</a>
        </nav>
        <section id="dotacion" class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold">Unidades de desempeño y vínculos</h2>
            @forelse($vinculos as $vinculo)
                <article class="mt-4 border-t pt-4">
                    <h3 class="font-medium">{{ $vinculo->unidad->nombre }} · {{ $vinculo->estadoEn(today())->value }}</h3>
                    <p class="text-sm">{{ $vinculo->cargo_funcion }} · {{ $vinculo->estamento->nombre }} · {{ $vinculo->calidadContractual->nombre }}</p>
                    <p class="text-sm text-gray-600">{{ $vinculo->vigente_desde->format('d/m/Y') }} a {{ $vinculo->vigente_hasta?->format('d/m/Y') ?? 'sin término registrado' }}@if($vinculo->tramiteOrigen) · Trámite {{ $vinculo->tramiteOrigen->codigo }}@endif</p>
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin vínculos visibles.</p> @endforelse
            {{ $vinculos->links() }}
        </section>
        <section id="contratos" class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold">Contrataciones pendientes de incorporación</h2>
            @forelse($contratosPagina as $contrato)
                <article class="mt-4 border-t pt-4">
                    <h3 class="font-medium">{{ $contrato->tramite->codigo }} · {{ $contrato->tramite->estadoTramite->nombre }}</h3>
                    <p class="text-sm">{{ $contrato->unidadReceptora->nombre }} · {{ $contrato->cargo ?? 'Condiciones pendientes' }}</p>
                    <p class="text-sm text-gray-600">{{ $contrato->fecha_desde?->format('d/m/Y') ?? 'Sin inicio' }} a {{ $contrato->fecha_hasta?->format('d/m/Y') ?? 'sin término' }} · No constituye dotación</p>
                    <a class="text-sm text-blue-700 underline" href="{{ route('contratos-respaldo.show', $contrato) }}">Ver contrato</a>
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin contrataciones visibles.</p> @endforelse
            {{ $contratosPagina->links() }}
        </section>
        <section id="ausencias" class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold">Ausencias registradas</h2>
            @forelse($ausenciasPagina as $ausencia)
                <article class="mt-4 border-t pt-4">
                    <h3 class="font-medium">{{ $ausencia->tramite->codigo }} · {{ $ausencia->tramite->estadoTramite->nombre }}</h3>
                    <p class="text-sm text-gray-600">{{ $ausencia->unidadDotacion?->nombre }} · {{ $ausencia->fecha_desde?->format('d/m/Y') }} a {{ $ausencia->fecha_hasta?->format('d/m/Y') }}</p>
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin ausencias visibles.</p> @endforelse
            {{ $ausenciasPagina->links() }}
        </section>
        <section id="reemplazos" class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold">Reemplazos V2/V3</h2>
            @forelse($reemplazosPagina as $reemplazo)
                <article class="mt-4 border-t pt-4">
                    <h3 class="font-medium">{{ $reemplazo->tramite->codigo }} · {{ $reemplazo->tramite->estadoTramite->nombre }}</h3>
                    <p class="text-sm text-gray-600">{{ $reemplazo->fecha_reemplazante_desde?->format('d/m/Y') }} a {{ $reemplazo->fecha_reemplazante_hasta?->format('d/m/Y') }}</p>
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin reemplazos visibles.</p> @endforelse
            {{ $reemplazosPagina->links() }}
        </section>
        <section id="trayectoria" class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold">Línea temporal de registros visibles</h2>
            <p class="text-xs text-gray-500">Acontecimientos autorizados, ordenados por fecha.</p>
            @forelse($eventos as $evento)
                <p class="mt-3 border-l-2 border-blue-200 pl-3 text-sm">{{ \Illuminate\Support\Carbon::parse($evento->fecha)->format('d/m/Y') }} · {{ $evento->tipo }} · {{ $evento->referencia }}</p>
            @empty <p class="mt-3 text-sm text-gray-500">Sin acontecimientos visibles.</p> @endforelse
            {{ $eventos->links() }}
        </section>
        <section class="rounded-xl bg-white p-6 shadow-sm"><h2 class="text-lg font-semibold">Historial de incorporación</h2><p class="mt-2 text-sm text-gray-500">Aún no existe un registro de confirmación de incorporación para este proceso.</p></section>
    </div>
</x-app-layout>
