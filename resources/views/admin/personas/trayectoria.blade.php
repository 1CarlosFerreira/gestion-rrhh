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
            <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">Los contratos pendientes no constituyen dotación. La jefatura de la unidad receptora confirma el inicio efectivo tras la formalización.</p>
        </header>
        <nav aria-label="Secciones de la hoja de vida" class="nexo-section-nav">
            <a href="#dotacion">Dotación</a><a href="#contratos">Contrataciones</a><a href="#ausencias">Ausencias</a><a href="#reemplazos">Reemplazos</a><a href="#documentos">Documentos</a><a href="#trayectoria">Línea temporal</a>
        </nav>
        <section id="dotacion" class="nexo-panel">
            <h2 class="text-lg font-semibold">Unidades de desempeño y vínculos</h2>
            @forelse($vinculos as $vinculo)
                <article id="vinculo-{{ $vinculo->id }}" class="mt-3 rounded-lg border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-semibold text-slate-900">{{ $vinculo->unidad->nombre }}</h3><span @class(['rounded-full px-2.5 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-900' => $vinculo->estadoEn(today())->value === 'VIGENTE', 'bg-slate-100 text-slate-700' => $vinculo->estadoEn(today())->value !== 'VIGENTE'])>{{ $vinculo->estadoEn(today())->value }}</span></div>
                    <p class="text-sm">{{ $vinculo->cargo_funcion }} · {{ $vinculo->estamento->nombre }} · {{ $vinculo->calidadContractual->nombre }}</p>
                    <p class="text-sm text-gray-600">{{ $vinculo->vigente_desde->format('d/m/Y') }} a {{ $vinculo->vigente_hasta?->format('d/m/Y') ?? 'sin término registrado' }}</p>
                    @include('admin.dotacion.partials.origen-tramite')
                </article>
            @empty <p class="mt-3 text-sm text-gray-500">Sin vínculos visibles.</p> @endforelse
            {{ $vinculos->links() }}
        </section>
        <section id="contratos" class="nexo-panel">
            <h2 class="text-lg font-semibold">Contrataciones y situación de ingreso</h2>
            @forelse($contratosPagina as $contrato)
                <article class="mt-3 rounded-lg border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-mono font-semibold">{{ $contrato->tramite->codigo }}</h3><x-status-badge :estado="$contrato->tramite->estadoTramite" /></div>
                    <p class="text-sm">{{ $contrato->unidadReceptora->nombre }} · {{ $contrato->cargo ?? 'Condiciones pendientes' }}</p>
                    <p class="text-sm text-gray-600">Inicio contractual {{ $contrato->fecha_desde?->format('d/m/Y') ?? 'Sin inicio' }} a {{ $contrato->fecha_hasta?->format('d/m/Y') ?? 'sin término' }} @if(!$contrato->formalizacion?->incorporacion?->fecha_efectiva) · No constituye dotación @else<br>Fecha efectiva de incorporación {{ $contrato->formalizacion->incorporacion->fecha_efectiva->format('d/m/Y') }} @endif</p>
                    @if($formalizacion = $contrato->formalizacion)
                        <p class="text-sm">Contratación formalizada el {{ $formalizacion->formalizado_at->format('d/m/Y H:i') }}
                            @if($ingreso = $formalizacion->incorporacion)
                                <br>{{ $ingreso->fecha_no_presentacion ? 'No presentación registrada el' : 'Fecha y hora de confirmación' }} {{ $ingreso->registrado_at->format('d/m/Y H:i:s') }}
                                · Jefatura responsable {{ $ingreso->registradoPor->name }}
                                @if($ingreso->vinculo_id && $vinculos->getCollection()->contains('id', $ingreso->vinculo_id))
                                    · <a class="underline" href="#vinculo-{{ $ingreso->vinculo_id }}">Vínculo en Dotación #{{ $ingreso->vinculo_id }}</a>
                                @endif
                            @endif
                        </p>
                    @endif
                    @foreach($contrato->tramite->historial as $aviso)
                        <p class="mt-2 text-sm">Fecha del aviso de retraso {{ $aviso->occurred_at->format('d/m/Y H:i:s') }}
                            @if($estimada = $aviso->metadata['fecha_estimada'] ?? null)
                                <br><strong>Fecha estimada de incorporación {{ \Illuminate\Support\Carbon::parse($estimada)->format('d/m/Y') }}</strong>
                            @endif
                            <br>Motivo del retraso {{ $aviso->observation }}
                        </p>
                    @endforeach
                    @php
                        $etapa = $contrato->etapa();
                    @endphp
                    <p class="text-sm">{{ $etapa['etapa'] }} · {{ $etapa['responsable'] }} · {{ $etapa['accion'] }}</p>
                    <x-nexo-acceso class="mt-2" :href="route('contratos-respaldo.show', $contrato)" titulo="Ver contrato" :codigo="$contrato->tramite->codigo" />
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
        <section id="documentos" class="nexo-panel">
            <h2 class="text-lg font-semibold">Expediente documental</h2>
            <p class="text-sm text-slate-600">Documentos relacionados con esta persona que puede consultar. La formalización exige revisión administrativa de la evidencia vigente.</p>
            @forelse($documentos as $expediente)
                <article class="mt-4 rounded-lg border border-slate-200 p-4 space-y-3">
                    <h3 class="font-semibold text-slate-900">Trámite {{ $expediente->first()['codigo'] }}</h3>
                    @if($expediente->contains('categoria', 'memorandum') || $expediente->contains('categoria', 'ausencia'))
                        @php
                            $esContrato = $expediente->contains('categoria', 'memorandum');
                            $generados = $expediente->where('categoria', $esContrato ? 'memorandum' : 'ausencia')->sortByDesc('version');
                            $vigente = $generados->firstWhere('estado', 'VIGENTE');
                            $anteriores = $generados->where('estado', '!=', 'VIGENTE');
                            $firmas = $expediente->where('categoria', 'firma');
                            $seguimientos = $expediente->where('categoria', 'seguimiento');
                        @endphp
                        @foreach($firmas->where('estado', 'VIGENTE') as $documento)
                            <div class="rounded-lg border border-brand-primary/40 bg-slate-50 p-3">
                                <h4 class="font-semibold text-brand-primary-dark">Evidencia de firma declarada registrada</h4>
                                <p class="text-sm">Corresponde al memorándum · Versión {{ $documento['version'] }} ({{ $documento['estado'] }}).</p>
                                <p class="text-sm">Fecha de firma declarada: {{ $documento['fecha_firma']?->format('d/m/Y') }}.</p>
                                @include('admin.personas.partials.documento-expediente')
                            </div>
                        @endforeach
                        @if($vigente)
                            <x-documento-tarjeta :nombre="$esContrato ? 'Memorándum generado' : 'Documento de ausencia'"
                                :etiqueta="$esContrato ? 'Última versión generada para esta persona · Memorándum vigente' : 'Documento vigente'"
                                :version="$vigente['version']" :estado="$vigente['estado']" :fecha="$vigente['fecha']?->format('d/m/Y H:i')"
                                :ver="$vigente['url']" :descargar="$vigente['url'].'?descargar=1'" />
                        @else
                            <p class="rounded-lg bg-slate-50 p-3 text-sm font-medium">{{ $esContrato ? 'Sin memorándum vigente asociado a esta persona.' : 'Sin documento de ausencia vigente.' }}</p>
                        @endif
                        @if($anteriores->isNotEmpty() || $firmas->where('estado', '!=', 'VIGENTE')->isNotEmpty() || $seguimientos->isNotEmpty())
                            <x-documento-desplegable titulo="Historial documental y evidencias">
                                @if($anteriores->isNotEmpty())
                                    <h4 class="font-semibold">Versiones anteriores (reemplazadas o anuladas)</h4>
                                    @foreach($anteriores as $documento)
                                        @include('admin.personas.partials.documento-expediente')
                                    @endforeach
                                @endif
                                @foreach($firmas->where('estado', '!=', 'VIGENTE') as $documento)
                                    <h4 class="font-semibold">Evidencia de firma declarada registrada · Histórica</h4>
                                    @include('admin.personas.partials.documento-expediente')
                                @endforeach
                                @if($seguimientos->isNotEmpty())
                                    <h4 class="font-semibold">Evidencia de seguimiento DocDigital</h4>
                                    @foreach($seguimientos as $documento)
                                        @include('admin.personas.partials.documento-expediente')
                                    @endforeach
                                @endif
                            </x-documento-desplegable>
                        @endif
                        @if($esContrato && $vigente)
                            <div class="rounded-lg bg-slate-50 p-3 text-sm">
                                @if($vigente['formalizado'])
                                    <h4 class="font-semibold">Contratación formalizada · Respaldo consumido</h4>
                                @else
                                    <h4 class="font-semibold">Formalización definitiva pendiente</h4>
                                @endif
                                <p>{{ $vigente['etapa']['etapa'] }} · {{ $vigente['etapa']['responsable'] }} · {{ $vigente['etapa']['accion'] }}</p>
                            </div>
                        @endif
                    @else
                        @foreach($expediente as $documento)
                            @include('admin.personas.partials.documento-expediente')
                        @endforeach
                    @endif
                </article>
            @empty
                <p class="mt-3 text-sm text-slate-600">No hay documentos disponibles para su consulta.</p>
            @endforelse
            {{ $documentos->links() }}
        </section>
        <section id="trayectoria" class="nexo-panel">
            <h2 class="text-lg font-semibold">Línea temporal de registros visibles</h2>
            <p class="text-xs text-gray-500">Acontecimientos autorizados, ordenados por fecha.</p>
            <ol class="nexo-timeline mt-4">
                @forelse($eventos as $evento)
                    <li><time class="text-xs font-semibold text-slate-500" datetime="{{ \Illuminate\Support\Carbon::parse($evento->fecha)->toDateString() }}">{{ \Illuminate\Support\Carbon::parse($evento->fecha)->format('d/m/Y') }}</time><p class="font-semibold text-slate-900">{{ $evento->tipo }}</p><p>{{ $evento->referencia }}</p>
                        @if($evento->tipo === 'Retraso informado' && ($aviso = $avisosPorId->get($evento->id)))
                            <p>Motivo del retraso {{ $aviso->observation }}</p>
                            @if($estimada = $aviso->metadata['fecha_estimada'] ?? null)
                                <p>Fecha estimada de incorporación {{ \Illuminate\Support\Carbon::parse($estimada)->format('d/m/Y') }}</p>
                            @endif
                        @endif
                    </li>
                @empty <li class="text-sm text-gray-500">Sin acontecimientos visibles.</li> @endforelse
            </ol>
            {{ $eventos->links() }}
        </section>

    </div>
</x-app-layout>
