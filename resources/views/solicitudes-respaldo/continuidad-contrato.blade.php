@if (!$asignacion->liberado_at)
    @if ($asignacion->contratoActivo)
        @can('view', $asignacion->contratoActivo)
            @php($etapa = $asignacion->contratoActivo->etapa())
            <p class="text-sm">{{ $etapa['etapa'] }} · {{ $etapa['responsable'] }} · {{ $etapa['accion'] }}</p>
            <x-nexo-acceso :href="route('contratos-respaldo.show', $asignacion->contratoActivo)" :titulo="Gate::allows('update', $asignacion->contratoActivo) ? 'Continuar contratación' : 'Ver contratación'" :codigo="$asignacion->contratoActivo->tramite->codigo" />
        @endcan
    @elseif ($elegibles->contains($asignacion->id) && auth()->user()->can('viewAny', App\Models\ContratoRespaldo::class))
        @can('create', [App\Models\ContratoRespaldo::class, $asignacion])
            <x-nexo-acceso :href="route('contratos-respaldo.index', ['asignacion' => $asignacion->id])" titulo="Iniciar contratación" :codigo="$asignacion->respaldo->tramite->codigo" />
        @endcan
    @endif
@endif
