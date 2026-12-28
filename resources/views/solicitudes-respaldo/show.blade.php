<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Solicitud {{ $solicitud->tramite->codigo }}</h2></x-slot>
    <div class="nexo-module mx-auto max-w-5xl space-y-5 p-6">
        @if(session('status')) <p role="status" class="rounded bg-green-50 p-3">{{ session('status') }}</p> @endif
        @if($errors->any()) <div role="alert" class="rounded bg-red-50 p-3 text-red-800">{{ $errors->first() }}</div> @endif
        @php
            [$accion, $responsable] = match($solicitud->tramite->estadoTramite->codigo) {
                'BORRADOR', 'DEVUELTA_PARA_CORRECCION' => ['Completar o corregir y enviar la solicitud.', 'Solicitante autorizado'],
                'ENVIADA_GESTION_PERSONAS' => ['Revisar el saldo pendiente y asignar respaldos compatibles. Las asignaciones existentes pueden continuar a contratación.', 'Gestión de Personas y unidad receptora'],
                'ATENDIDA' => ['Consultar las asignaciones y continuar las contrataciones que correspondan.', 'Unidad receptora'],
                default => ['Consultar el historial de la solicitud.', 'Sin acción ordinaria pendiente'],
            };
        @endphp
        <x-proceso-contexto :etapa="$solicitud->tramite->estadoTramite->nombre" :siguiente="$accion" :responsable="$responsable" :hitos="[$solicitud->cantidadAsignada().' respaldo(s) asignado(s) de '.$solicitud->cantidad]">
            @if($solicitud->ausencia && Gate::allows('ver-historial-ausencia', $solicitud->ausencia->tramite))
                <x-nexo-acceso :href="route('ausencias.historial', $solicitud->ausencia->tramite)" titulo="Ausencia relacionada" :codigo="$solicitud->ausencia->tramite->codigo" />
            @endif
        </x-proceso-contexto>
        <section class="nexo-summary">
            <div class="flex items-center gap-2"><strong>Estado:</strong> <x-status-badge :estado="$solicitud->tramite->estadoTramite" /></div>
            <p><strong>Unidad:</strong> {{ $solicitud->unidadReceptora->nombre }}</p>
            <p><strong>Período:</strong> {{ $solicitud->fecha_desde->format('d/m/Y') }} – {{ $solicitud->fecha_hasta->format('d/m/Y') }}</p>
            <div class="sm:col-span-2"><p class="font-semibold text-slate-900">Atención</p><dl class="mt-2 grid grid-cols-3 gap-2"><div class="rounded-lg bg-white p-3"><dt class="text-xs text-slate-600">Solicitados</dt><dd class="text-xl font-semibold">{{ $solicitud->cantidad }}</dd></div><div class="rounded-lg bg-white p-3"><dt class="text-xs text-slate-600">Asignados</dt><dd class="text-xl font-semibold text-brand-primary-dark">{{ $solicitud->cantidadAsignada() }}</dd></div><div class="rounded-lg bg-white p-3"><dt class="text-xs text-slate-600">Pendiente</dt><dd class="text-xl font-semibold text-amber-800">{{ $solicitud->saldoPendiente() }}</dd></div></dl><p class="mt-2 text-xs text-slate-600">{{ $solicitud->cantidadAsignada() }} de {{ $solicitud->cantidad }}; pendiente {{ $solicitud->saldoPendiente() }}</p></div>
            <p class="sm:col-span-2"><strong>Justificación:</strong> {{ $solicitud->justificacion }}</p>
        </section>
        @can('update', $solicitud)<a class="nexo-link" href="{{ route('solicitudes-respaldo.edit', $solicitud) }}">Corregir borrador</a>@endcan
        @can('send', $solicitud)<form method="POST" action="{{ route('solicitudes-respaldo.send', $solicitud) }}">@csrf<button class="nexo-action">Enviar a Gestión de Personas</button></form>@endcan
        @can('cancel', $solicitud)
            @if(in_array($solicitud->tramite->estadoTramite->codigo, ['BORRADOR', 'DEVUELTA_PARA_CORRECCION', 'ENVIADA_GESTION_PERSONAS']) && $solicitud->cantidadAsignada() === 0)
                <form method="POST" action="{{ route('solicitudes-respaldo.cancel', $solicitud) }}" class="nexo-panel">@csrf<label>Motivo de cancelación<input class="mx-2 rounded border-gray-300" name="motivo" required></label><button class="text-red-700 underline">Cancelar solicitud</button></form>
            @endif
        @endcan
        @if($gp && $solicitud->tramite->estadoTramite->codigo === 'ENVIADA_GESTION_PERSONAS')
            <section class="space-y-3 nexo-panel"><h3 class="font-semibold">Decidir solicitud</h3>
                <form method="POST" action="{{ route('solicitudes-respaldo.decide', $solicitud) }}" class="flex flex-wrap gap-3">@csrf<input class="grow rounded border-gray-300" name="motivo" placeholder="Motivo obligatorio" required><button name="decision" value="DEVOLVER" class="nexo-link">Devolver</button><button name="decision" value="RECHAZAR" class="text-red-700 underline">Rechazar</button></form>
                @if($solicitud->cantidadAsignada() > 0)<p class="text-sm text-gray-600">Libere primero las asignaciones activas para devolver o rechazar.</p>@endif
            </section>
            @if($solicitud->saldoPendiente() > 0)
                <section class="space-y-3 nexo-panel"><h3 class="font-semibold">Respaldos compatibles</h3>
                    @forelse($compatibles as $respaldo)
                        <form method="POST" action="{{ route('solicitudes-respaldo.assign', $solicitud) }}" class="flex flex-wrap items-end gap-3 border-t pt-3">@csrf
                            <input type="hidden" name="respaldo_id" value="{{ $respaldo->id }}"><input type="hidden" name="unidad_receptora_id" value="{{ $solicitud->unidad_receptora_id }}"><input type="hidden" name="fecha_desde" value="{{ $solicitud->fecha_desde->toDateString() }}"><input type="hidden" name="fecha_hasta" value="{{ $solicitud->fecha_hasta->toDateString() }}">
                            <p class="text-sm">{{ $respaldo->tramite->codigo }} · {{ $respaldo->vigente->fecha_desde->format('d/m/Y') }} – {{ $respaldo->vigente->fecha_hasta->format('d/m/Y') }}</p>
                            <label class="text-sm">Fundamento<input class="block rounded border-gray-300" name="fundamento" maxlength="2000" required></label><button class="nexo-action">Asignar</button>
                        </form>
                    @empty <p class="text-sm text-gray-600">No hay respaldos compatibles disponibles.</p> @endforelse
                </section>
            @endif
        @endif
        <section class="nexo-panel"><h3 class="font-semibold">Asignaciones</h3>
            @forelse($solicitud->asignaciones as $asignacion)
                <div class="flex flex-wrap items-center gap-3 border-t py-3 text-sm"><span>{{ $asignacion->respaldo->tramite->codigo }} · {{ $asignacion->fecha_desde->format('d/m/Y') }} – {{ $asignacion->fecha_hasta->format('d/m/Y') }} · {{ $asignacion->liberado_at ? 'Liberada' : 'Activa' }}</span>
                    @include('solicitudes-respaldo.continuidad-contrato')
                    @if($gp && !$asignacion->liberado_at && !$asignacion->contratoActivo)<form method="POST" action="{{ route('solicitudes-respaldo.release', $asignacion) }}" class="flex flex-wrap gap-2">@csrf<input class="rounded border-gray-300" name="motivo" placeholder="Motivo de liberación" required><button class="text-red-700 underline">Liberar</button></form>@endif
                </div>
            @empty <p class="mt-2 text-sm text-gray-600">Aún no hay asignaciones.</p> @endforelse
        </section>
        <section class="nexo-panel"><h3 class="font-semibold">Historial</h3><ol class="nexo-timeline mt-4 text-sm">@foreach($solicitud->tramite->historial as $evento)<li>{{ $evento->occurred_at?->format('d/m/Y H:i') }} · {{ str_replace('_', ' ', $evento->action_code) }} @if($evento->observation) · {{ $evento->observation }} @endif</li>@endforeach</ol></section>
    </div>
</x-app-layout>
