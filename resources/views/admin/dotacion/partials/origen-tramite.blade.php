@if ($contratacion = $vinculo->tramiteOrigen?->contratoRespaldo)
    <p class="mt-2 text-xs font-medium text-brand-primary-dark">
        Incorporación confirmada · Inicio efectivo {{ $vinculo->vigente_desde->format('d/m/Y') }}
        @can('view', $contratacion)
            · <a class="underline" href="{{ route('contratos-respaldo.show', $contratacion) }}">{{ $vinculo->tramiteOrigen->codigo }}</a>
        @endcan
    </p>
@elseif ($vinculo->esGeneradoPorTramite())
    <p class="mt-2 text-xs font-medium text-brand-primary-dark">
        Generado por trámite
        @can('view', $vinculo->tramiteOrigen)
            <a class="underline hover:text-brand-primary-dark" href="{{ route('reemplazos.show', $vinculo->tramiteOrigen) }}">{{ $vinculo->tramiteOrigen->codigo }}</a>
        @else
            {{ $vinculo->tramiteOrigen->codigo }}
        @endcan
    </p>
@endif
