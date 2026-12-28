<x-app-layout>
    <x-slot name="header"><div class="flex flex-wrap items-center gap-3"><h2 class="font-mono text-xl font-semibold text-slate-900">{{ $contrato->tramite->codigo }}</h2><x-status-badge :estado="$contrato->tramite->estadoTramite" /></div></x-slot>
    <div class="nexo-module mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6">
        <a class="nexo-link" href="{{ route('contratos-respaldo.index') }}">Volver a contrataciones</a>
        @if (session('status')) <p class="rounded bg-green-50 p-3">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p class="rounded bg-red-50 p-3">{{ $errors->first() }}</p> @endif
        @if(Gate::allows('destinationChief', $contrato) && !Gate::allows('reviewAny', $contrato::class) && !Gate::allows('viewSharedDocuments', $contrato))
            @php
                $paso = $contrato->etapa();
            @endphp
            <x-proceso-contexto :etapa="$paso['etapa']" :siguiente="$paso['accion']" :responsable="$paso['responsable']" :hitos="['Contratación formalizada', 'Respaldo consumido']" />
            <section class="nexo-panel">
                <h3 class="font-semibold">{{ $contrato->candidato->nombre_completo }} · {{ $contrato->cargo }}</h3>
                <p>{{ $contrato->unidadReceptora->nombre }} · {{ $contrato->jornada_horas }} horas semanales</p>
                <p>{{ $contrato->estamento->nombre }} · {{ $contrato->calidadContractual->nombre }} · Grado E.U.S. {{ $contrato->grado_eus ?? 'sin registro' }}</p>
            </section>
            @include('contratos-respaldo.incorporacion')
        @else
        @php
            $estado = $contrato->tramite->estadoTramite->codigo;
            $vigente = $contrato->tramite->documentosGenerados->firstWhere('status', 'VIGENTE');
            $puedeConsultarVigente = $vigente && Gate::allows('viewGeneratedDocument', [$contrato, $vigente]);
            $firmaVisible = $contrato->firmaRegistrada?->adjunto && Gate::allows('viewDocumentAttachment', [$contrato, $contrato->firmaRegistrada->adjunto]);
            $seguimiento = $vigente && $contrato->tramite->historial->contains(fn($evento) => $evento->action_code === 'REGISTRAR_ENVIO_DOCDIGITAL' && ($evento->metadata['documento_generado_id'] ?? null) == $vigente->id);
            ['etapa' => $etapa, 'accion' => $accion, 'responsable' => $responsable] = $contrato->etapa();
            if ($estado === 'APROBADA_PARA_DOCUMENTO' && Gate::allows('viewDocument', $contrato) && !$contrato->firmaRegistrada) {
                $accion = !$vigente ? 'Generar memorándum PDF.' : (!$seguimiento ? 'Registrar seguimiento manual DocDigital de la versión vigente.' : 'Validar el memorándum firmado y formalizar.');
            }
        @endphp
        <x-proceso-contexto :etapa="$etapa" :siguiente="$accion" :responsable="$responsable" :hitos="array_filter([$contrato->formalizacion ? 'Contratación formalizada · Respaldo consumido' : null, $contrato->reservasRespaldo->contains(fn($r) => $r->liberado_at === null) ? 'Respaldo reservado' : null, $contrato->candidato_persona_id ? 'Candidato confirmado' : null, $estado === 'APROBADA_PARA_DOCUMENTO' ? 'Aprobación contractual registrada' : null, $puedeConsultarVigente ? 'PDF vigente generado' : null, Gate::allows('viewDocument', $contrato) && $seguimiento ? 'Seguimiento registrado' : null])">
            <div class="nexo-actions gap-3">
            @can('update', $contrato)<x-nexo-acceso href="#condiciones" titulo="Completar condiciones" />@endcan
            @can('decide', $contrato)<x-nexo-acceso href="#decision" titulo="Revisar contratación" />@endcan
            @can('view', $contrato->respaldo)<x-nexo-acceso :href="route('respaldos.show', $contrato->respaldo->tramite)" titulo="Consultar respaldo" :codigo="$contrato->respaldo->tramite->codigo" />@endcan
            @if($contrato->asignacion->solicitud && Gate::allows('view', $contrato->asignacion->solicitud))
                <x-nexo-acceso :href="route('solicitudes-respaldo.show', $contrato->asignacion->solicitud)" titulo="Consultar solicitud de respaldo" :codigo="$contrato->asignacion->solicitud->tramite->codigo" />
            @endif
            @if(Gate::allows('viewReceived', [\App\Models\SolicitudRespaldo::class, $contrato->unidadReceptora]))
                <x-nexo-acceso :href="route('solicitudes-respaldo.recibidas')" titulo="Respaldos recibidos de mi unidad" />
            @endif
            @if(Gate::allows('viewDocument', $contrato) || Gate::allows('viewSharedDocuments', $contrato))<x-nexo-acceso href="#documentacion" titulo="Documentación contractual" />@endif
            </div>
        </x-proceso-contexto>
        <section class="nexo-panel grid gap-x-6 gap-y-3 sm:grid-cols-2">
            <h3 class="font-semibold sm:col-span-2">Antecedentes de la contratación</h3>
            <p><strong>Contrato:</strong> {{ $contrato->tramite->codigo }} · {{ $contrato->tramite->estadoTramite->nombre }}</p>
            <p><strong>Respaldo asociado:</strong> {{ $contrato->respaldo->tramite->codigo }}</p>
            @can('reviewAny', \App\Models\ContratoRespaldo::class)
                <p><strong>Solicitante del contrato:</strong> {{ $contrato->tramite->creador?->name ?? 'Usuario no disponible' }}</p>
                <p><strong>Solicitud de respaldo:</strong> {{ $contrato->asignacion->solicitud?->tramite?->codigo ?? 'Asignación directa' }}@if($contrato->asignacion->solicitud) · {{ $contrato->asignacion->solicitud->tramite?->creador?->name ?? 'Usuario no disponible' }}@endif</p>
                <p><strong>Período autorizado:</strong> {{ $contrato->asignacion->version->fecha_desde->format('d-m-Y') }} a {{ $contrato->asignacion->version->fecha_hasta->format('d-m-Y') }}</p>
            @endcan
            <p><strong>Unidad receptora:</strong> {{ $contrato->unidadReceptora->nombre }}</p>
            <p><strong>Período asignado:</strong> {{ $contrato->asignacion->fecha_desde->format('d-m-Y') }} a {{ $contrato->asignacion->fecha_hasta->format('d-m-Y') }}</p>
            <p><strong>Período contractual:</strong> {{ $contrato->fecha_desde?->format('d-m-Y') ?? 'Pendiente' }} a {{ $contrato->fecha_hasta?->format('d-m-Y') ?? 'Pendiente' }}</p>
            @if ($contrato->candidato_propuesto_rut)<p><strong>Propuesta sin confirmar:</strong> {{ $contrato->candidato_propuesto_nombre }} · {{ $contrato->candidato_propuesto_rut }}</p>@endif
            <p><strong>Candidato confirmado:</strong> {{ $contrato->candidato?->nombre_completo ?? 'Pendiente' }}@if($contrato->candidato) · {{ $contrato->candidato->rut }}@endif</p>
            <p><strong>Cargo:</strong> {{ $contrato->cargo ?? 'Pendiente' }}</p>
            <p><strong>Estamento:</strong> {{ $contrato->estamento?->nombre ?? 'Pendiente' }} · <strong>Profesión:</strong> {{ $contrato->profesion?->nombre ?? 'No indicada' }}</p>
            <p><strong>Calidad contractual:</strong> {{ $contrato->calidadContractual?->nombre ?? 'Pendiente' }} · <strong>Jornada:</strong> {{ $contrato->jornada_horas === null ? 'Pendiente' : $contrato->jornada_horas.' horas semanales' }} · <strong>Grado E.U.S.:</strong> {{ $contrato->grado_eus ?? 'No indicado' }}</p>
            <p><strong>Asignación:</strong> {{ $contrato->asignacion->liberado_at ? 'Liberada' : 'Activa' }} · <strong>Reserva del respaldo:</strong> {{ $contrato->formalizacion ? 'Consumida' : ($contrato->reservasRespaldo->contains(fn ($reserva) => $reserva->liberado_at === null) ? 'Activa' : 'Liberada') }} · <strong>Reserva del candidato:</strong> {{ $contrato->reservasPersona->contains(fn ($reserva) => $reserva->liberado_at === null) ? 'Activa' : 'Sin reserva activa' }}</p>
        </section>
        @can('update', $contrato)
            <form method="GET" action="{{ route('contratos-respaldo.show', $contrato) }}" class="nexo-panel">
                <label>Buscar persona registrada por RUT o nombre <input class="rounded border" name="buscar_candidato" value="{{ $termino }}" minlength="2" required></label>
                <button class="rounded bg-gray-700 px-3 py-2 text-white">Buscar</button>
            </form>
            <form id="condiciones" method="POST" action="{{ route('contratos-respaldo.update', $contrato) }}" class="nexo-panel grid gap-4 sm:grid-cols-2">@csrf @method('PUT')
                <h3 class="font-semibold sm:col-span-2">Condiciones contractuales</h3>
                <label class="block">Desde <input class="rounded border" type="date" name="fecha_desde" value="{{ old('fecha_desde', $contrato->fecha_desde?->toDateString()) }}" required></label>
                <label class="block">Hasta <input class="rounded border" type="date" name="fecha_hasta" value="{{ old('fecha_hasta', $contrato->fecha_hasta?->toDateString()) }}" required></label>
                <label class="block">Cargo <input class="rounded border" name="cargo" value="{{ old('cargo', $contrato->cargo) }}" required></label>
                <label class="block">Jornada semanal (horas) <input class="rounded border" type="number" min="1" max="168" name="jornada_horas" value="{{ old('jornada_horas', $contrato->jornada_horas) }}" required></label>
                <label class="block">Estamento <select class="rounded border" id="estamento_id" name="estamento_id" required><option value="">Seleccione</option>@foreach($estamentos as $item)<option value="{{ $item->id }}" @selected(old('estamento_id', $contrato->estamento_id) == $item->id)>{{ $item->nombre }}</option>@endforeach</select></label>
                <label class="block">Calidad contractual <select class="rounded border" name="calidad_contractual_id" required><option value="">Seleccione</option>@foreach($calidades as $item)<option value="{{ $item->id }}" @selected(old('calidad_contractual_id', $contrato->calidad_contractual_id) == $item->id)>{{ $item->nombre }}</option>@endforeach</select></label>
                <label class="block">Profesión, si corresponde <select class="rounded border" id="profesion_id" name="profesion_id"><option value="">No corresponde</option>@foreach($profesiones as $item)<option value="{{ $item->id }}" data-estamento="{{ $item->estamento_id ?? '' }}" @selected(old('profesion_id', $contrato->profesion_id) == $item->id)>{{ $item->nombre }}</option>@endforeach</select></label>
                <h3 class="border-t border-slate-200 pt-4 font-semibold sm:col-span-2">Candidato</h3>
                <label class="block sm:col-span-2">Persona registrada <select class="rounded border" name="candidato_persona_id"><option value="">Seleccione o ingrese nueva</option>@foreach($candidatos as $persona)<option value="{{ $persona->id }}" @selected(old('candidato_persona_id', $contrato->candidato_persona_id) == $persona->id)>{{ $persona->nombre_completo }} · {{ $persona->rut }}</option>@endforeach</select></label>
                <p class="rounded-lg bg-slate-50 p-3 text-sm sm:col-span-2">Para persona nueva, deje vacía la selección anterior.</p>
                <label class="block">RUT <input class="rounded border" name="candidato_nuevo_rut" value="{{ old('candidato_nuevo_rut') }}"></label>
                <label class="block">Nombres <input class="rounded border" name="candidato_nuevo_nombres" value="{{ old('candidato_nuevo_nombres') }}"></label>
                <label class="block">Apellido paterno <input class="rounded border" name="candidato_nuevo_apellido_paterno" value="{{ old('candidato_nuevo_apellido_paterno') }}"></label>
                <label class="block">Apellido materno <input class="rounded border" name="candidato_nuevo_apellido_materno" value="{{ old('candidato_nuevo_apellido_materno') }}"></label>
                <div class="sm:col-span-2"><button class="nexo-action">Guardar condiciones y candidato</button></div>
            </form>
            <script>
                (() => {
                    const estamento = document.getElementById('estamento_id');
                    const profesion = document.getElementById('profesion_id');
                    const filtrar = () => {
                        const valor = estamento.value;
                        for (const opcion of profesion.options) {
                            const compatible = opcion.value === '' || opcion.dataset.estamento === '' || opcion.dataset.estamento === valor;
                            opcion.hidden = !compatible;
                            opcion.disabled = !compatible;
                            if (!compatible && opcion.selected) profesion.value = '';
                        }
                    };
                    estamento.addEventListener('change', filtrar);
                    filtrar();
                })();
            </script>
        @endcan
        @can('send', $contrato)<form method="POST" action="{{ route('contratos-respaldo.send', $contrato) }}">@csrf <button class="nexo-action">Enviar a Gestión de Personas</button></form>@endcan
        @can('decide', $contrato)
            <form id="decision" method="POST" action="{{ route('contratos-respaldo.decide', $contrato) }}" class="space-y-2 nexo-panel">@csrf
                <h3 class="font-semibold">Decisión de Gestión de Personas</h3>
                <label class="block">Grado E.U.S., si corresponde <input class="rounded border" type="number" min="1" max="65535" name="grado_eus" value="{{ $contrato->grado_eus }}"></label>
                <label class="block">Motivo de devolución <textarea class="block w-full rounded border" name="motivo"></textarea></label>
                <button class="rounded bg-amber-600 px-3 py-2 text-white" name="decision" value="DEVOLVER">Devolver</button>
                <button class="rounded bg-green-700 px-3 py-2 text-white" name="decision" value="APROBAR">Aprobar para documento</button>
            </form>
        @endcan
        @can('cancel', $contrato)
            <form method="POST" action="{{ route('contratos-respaldo.cancel', $contrato) }}" class="space-y-2 nexo-panel">@csrf
                <h3 class="font-semibold">Cancelación por Gestión de Personas</h3>
                <label class="block">Motivo <textarea class="block w-full rounded border" name="motivo" required></textarea></label>
                <label class="block">Efecto de la cancelación <select class="rounded border" name="liberar_asignacion" required><option value="0">Cancelar contrato y conservar asignación</option><option value="1">Cancelar contrato y liberar también la asignación</option></select></label>
                <p class="text-sm text-gray-700">Ambas opciones liberan las reservas del contrato. La segunda devuelve el respaldo a disponibilidad y, si existe una solicitud, recupera su saldo.</p>
                <button class="rounded bg-red-700 px-3 py-2 text-white" onclick="return confirm('¿Confirma la cancelación con el efecto de asignación seleccionado?')">Confirmar cancelación</button>
            </form>
        @endcan
        @include('contratos-respaldo.documentacion')
        @include('contratos-respaldo.incorporacion')
        <section class="nexo-panel"><h3 class="font-semibold">Historial</h3>@foreach($contrato->tramite->historial as $evento)<div class="mt-3 border-l-2 border-brand-primary/30 pl-4 py-2"><p>{{ $evento->occurred_at?->format('d-m-Y H:i') }} · {{ $evento->usuario?->name ?? 'Usuario no disponible' }} · {{ $evento->action_code }} · {{ $evento->estadoDestino?->nombre ?? 'Estado no disponible' }}</p>@if(filled($evento->observation))<p class="whitespace-pre-wrap">{{ $evento->observation }}</p>@endif</div>@endforeach</section>
        @endif
    </div>
</x-app-layout>
