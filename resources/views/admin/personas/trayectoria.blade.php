<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Hoja de vida institucional</h2></x-slot>
    <div class="nexo-module mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6">
        <a class="text-sm nexo-link" href="{{ route('admin.personas.show', $persona) }}">Volver a la ficha</a>
        <header class="nexo-panel border-t-4 border-t-brand-primary">
            <div class="flex flex-wrap items-center gap-4">
                <x-avatar-initials :name="$persona->nombre_completo" size="h-16 w-16" class="text-xl" />
                <div class="min-w-0 flex-1">
                    <h1 class="break-words text-2xl font-semibold text-slate-900">{{ $persona->nombre_completo }}</h1>
                    <p class="mt-1 text-sm">RUT {{ $persona->rut }}</p>
                    <span @class(['mt-2 inline-flex rounded-full px-2.5 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-900' => $persona->active, 'bg-slate-100 text-slate-700' => ! $persona->active])>{{ $persona->active ? 'Identidad activa' : 'Identidad inactiva' }}</span>
                </div>
            </div>
            <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Los contratos pendientes no constituyen dotación. La incorporación contractual permanece bloqueada hasta resolver DF060.</p>
        </header>
        <nav aria-label="Secciones de la hoja de vida" class="nexo-section-nav">
            <a href="#dotacion">Dotación</a><a href="#contratos">Contrataciones</a><a href="#ausencias">Ausencias</a><a href="#reemplazos">Reemplazos</a><a href="#trayectoria">Línea temporal</a>
        </nav>
        <section id="dotacion" class="nexo-panel">
            <h2 class="text-lg font-semibold">Unidades de desempeño y vínculos</h2>
            @forelse($vinculos as $vinculo)
                <article class="mt-3 rounded-lg border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-semibold text-slate-900">{{ $vinculo->unidad->nombre }}</h3><span @class(['rounded-full px-2.5 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-900' => $vinculo->estadoEn(today())->value === 'VIGENTE', 'bg-slate-100 text-slate-700' => $vinculo->estadoEn(today())->value !== 'VIGENTE'])>{{ $vinculo->estadoEn(today())->value }}</span></div>
                    <p class="text-sm">{{ $vinculo->cargo_funcion }} · {{ $vinculo->estamento->nombre }} · {{ $vinculo->calidadContractual->nombre }}</p>
                    <p class="text-sm text-gray-600">{{ $vinculo->vigente_desde->format('d/m/Y') }} a {{ $vinculo->vigente_hasta?->format('d/m/Y') ?? 'sin término registrado' }}@if($vinculo->tramiteOrigen) · Trámite {{ $vinculo->tramiteOrigen->codigo }}@endif</p>
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin vínculos visibles.</p> @endforelse
            {{ $vinculos->links() }}
        </section>
        <section id="contratos" class="nexo-panel">
            <h2 class="text-lg font-semibold">Contrataciones pendientes de incorporación</h2>
            @forelse($contratosPagina as $contrato)
                <article class="mt-3 rounded-lg border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-mono font-semibold">{{ $contrato->tramite->codigo }}</h3><x-status-badge :estado="$contrato->tramite->estadoTramite" /></div>
                    <p class="text-sm">{{ $contrato->unidadReceptora->nombre }} · {{ $contrato->cargo ?? 'Condiciones pendientes' }}</p>
                    <p class="text-sm text-gray-600">{{ $contrato->fecha_desde?->format('d/m/Y') ?? 'Sin inicio' }} a {{ $contrato->fecha_hasta?->format('d/m/Y') ?? 'sin término' }} · No constituye dotación</p>
                    <a class="text-sm nexo-link" href="{{ route('contratos-respaldo.show', $contrato) }}">Ver contrato</a>
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin contrataciones visibles.</p> @endforelse
            {{ $contratosPagina->links() }}
        </section>
        <section id="ausencias" class="nexo-panel">
            <h2 class="text-lg font-semibold">Ausencias registradas</h2>
            @forelse($ausenciasPagina as $ausencia)
                <article class="mt-4 border-t pt-4">
                    <h3 class="font-medium">{{ $ausencia->tramite->codigo }} · {{ $ausencia->tramite->estadoTramite->nombre }}</h3>
                    <p class="text-sm text-gray-600">{{ $ausencia->unidadDotacion?->nombre }} · {{ $ausencia->fecha_desde?->format('d/m/Y') }} a {{ $ausencia->fecha_hasta?->format('d/m/Y') }}</p>
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin ausencias visibles.</p> @endforelse
            {{ $ausenciasPagina->links() }}
        </section>
        <section id="reemplazos" class="nexo-panel">
            <h2 class="text-lg font-semibold">Reemplazos V2/V3</h2>
            @forelse($reemplazosPagina as $reemplazo)
                <article class="mt-4 border-t pt-4">
                    <h3 class="font-medium">{{ $reemplazo->tramite->codigo }} · {{ $reemplazo->tramite->estadoTramite->nombre }}</h3>
                    <p class="text-sm text-gray-600">{{ $reemplazo->fecha_reemplazante_desde?->format('d/m/Y') }} a {{ $reemplazo->fecha_reemplazante_hasta?->format('d/m/Y') }}</p>
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin reemplazos visibles.</p> @endforelse
            {{ $reemplazosPagina->links() }}
        </section>
        <section id="trayectoria" class="nexo-panel">
            <h2 class="text-lg font-semibold">Línea temporal de registros visibles</h2>
            <p class="text-xs text-gray-500">Acontecimientos autorizados, ordenados por fecha.</p>
            <ol class="nexo-timeline mt-4">
                @forelse($eventos as $evento)
                    <li><time class="text-xs font-semibold text-slate-500" datetime="{{ \Illuminate\Support\Carbon::parse($evento->fecha)->toDateString() }}">{{ \Illuminate\Support\Carbon::parse($evento->fecha)->format('d/m/Y') }}</time><p class="font-semibold text-slate-900">{{ $evento->tipo }}</p><p>{{ $evento->referencia }}</p></li>
                @empty <li class="text-sm text-gray-500">Sin acontecimientos visibles.</li> @endforelse
            </ol>
            {{ $eventos->links() }}
        </section>
        <section class="nexo-panel"><h2 class="text-lg font-semibold">Historial de incorporación</h2><p class="mt-2 text-sm text-gray-500">Aún no existe un registro de confirmación de incorporación para este proceso.</p></section>
    </div>
</x-app-layout>
