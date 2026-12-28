@if($contrato->formalizacion)
    @php
        $resultado = $contrato->formalizacion->incorporacion;
        $retraso = $contrato->ultimoRetraso;
        $desde = $contrato->fecha_desde->toDateString();
        $hasta = $contrato->fecha_hasta->toDateString();
        $limite = min($hasta, today()->toDateString());
    @endphp
    <section class="nexo-panel space-y-3" id="incorporacion">
        <h3 class="font-semibold">Incorporación a Dotación</h3>
        <p>Período contractual del {{ $contrato->fecha_desde->format('d/m/Y') }} al {{ $contrato->fecha_hasta->format('d/m/Y') }}.</p>
        @if($resultado?->vinculo_id)
            <p>Ingreso efectivo el {{ $resultado->fecha_efectiva->format('d/m/Y') }}. Confirmación registrada el {{ $resultado->registrado_at->format('d/m/Y H:i') }}. Vínculo de Dotación N.º {{ $resultado->vinculo_id }}.</p>
        @elseif($resultado?->fecha_no_presentacion)
            <p>No presentación el {{ $resultado->fecha_no_presentacion->format('d/m/Y') }}. Gestión de Personas debe revisar el caso. El respaldo sigue consumido y la reserva de la persona permanece activa.</p>
            @if(Gate::allows('reviewAny', $contrato::class) || Gate::allows('destinationChief', $contrato))
                <p>{{ $resultado->motivo }} · {{ $resultado->registrado_at->format('d/m/Y H:i') }}</p>
            @endif
        @else
            @if($retraso)
                <p>Retraso informado el {{ $retraso->occurred_at->format('d/m/Y') }}.
                    @if($retraso->metadata['fecha_estimada'] ?? null)
                        Ingreso estimado el {{ \Carbon\CarbonImmutable::parse($retraso->metadata['fecha_estimada'])->format('d/m/Y') }}.
                    @endif
                </p>
                @if(Gate::allows('reviewAny', $contrato::class) || Gate::allows('destinationChief', $contrato))
                    <p>{{ $retraso->observation }}</p>
                @endif
            @endif
            @can('incorporate', $contrato)
                <p>Confirme solo si la persona ya ingresó. El alta en Dotación comenzará en la fecha efectiva y finalizará al término del contrato.</p>
                <form method="POST" action="{{ route('contratos-respaldo.incorporacion.confirmar', $contrato) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <label>Fecha efectiva de ingreso <input class="block rounded border" type="date" name="fecha_efectiva" min="{{ $desde }}" max="{{ $limite }}" required></label>
                    <button class="nexo-action" @disabled($desde > $limite)>Confirmar incorporación</button>
                </form>
                <x-documento-desplegable titulo="Informar retraso" :abierto="$errors->has('fecha_estimada')">
                    <form method="POST" action="{{ route('contratos-respaldo.incorporacion.retrasar', $contrato) }}" class="space-y-3">
                        @csrf
                        <label class="block">Motivo del retraso <textarea class="block w-full rounded border" name="motivo" maxlength="2000" required></textarea></label>
                        <label class="block">Ingreso estimado, si se conoce <input class="rounded border" type="date" name="fecha_estimada" min="{{ $desde }}" max="{{ $hasta }}"></label>
                        <button class="nexo-action">Registrar retraso</button>
                    </form>
                </x-documento-desplegable>
                <x-documento-desplegable titulo="Informar no presentación" :abierto="$errors->has('fecha_no_presentacion')">
                    <form method="POST" action="{{ route('contratos-respaldo.incorporacion.no-presentacion', $contrato) }}" class="space-y-3">
                        @csrf
                        <p>Gestión de Personas recibirá una tarea de revisión. La reserva del candidato y el consumo del respaldo se mantienen.</p>
                        <label class="block">Fecha de no presentación <input class="rounded border" type="date" name="fecha_no_presentacion" min="{{ $desde }}" max="{{ $limite }}" required></label>
                        <label class="block">Motivo <textarea class="block w-full rounded border" name="motivo" maxlength="2000" required></textarea></label>
                        <button class="nexo-action" @disabled($desde > $limite)>Registrar no presentación</button>
                    </form>
                </x-documento-desplegable>
            @endcan
        @endif
    </section>
@endif
