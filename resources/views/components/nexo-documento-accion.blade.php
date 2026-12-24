@props(['href', 'tipo' => 'visualizar', 'secundario' => false])
<a href="{{ $href }}" {{ $attributes->class([
    'inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg px-4 py-2 text-center text-sm font-semibold transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-primary sm:w-auto',
    'nexo-action' => $tipo === 'visualizar' && !$secundario,
    'border border-brand-primary/40 bg-white text-brand-primary-dark hover:border-brand-primary hover:bg-brand-primary-soft' => $tipo === 'descargar' || $secundario,
]) }}>
    <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
        @if($tipo === 'descargar')
            <path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>
        @else
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
        @endif
    </svg>
    <span>{{ $slot }}</span>
</a>
