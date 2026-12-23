@if (!$asignacion->liberado_at)
    @if ($asignacion->contratoActivo)
        @can('view', $asignacion->contratoActivo)
            <a class="nexo-link" href="{{ route('contratos-respaldo.show', $asignacion->contratoActivo) }}">@can('update', $asignacion->contratoActivo)Continuar contratación @else Ver contratación @endcan {{ $asignacion->contratoActivo->tramite->codigo }}</a>
        @endcan
    @elseif ($elegibles->contains($asignacion->id) && auth()->user()->can('viewAny', App\Models\ContratoRespaldo::class))
        @can('create', [App\Models\ContratoRespaldo::class, $asignacion])
            <a class="nexo-action" href="{{ route('contratos-respaldo.index', ['asignacion' => $asignacion->id]) }}">Iniciar contratación</a>
        @endcan
    @endif
@endif
