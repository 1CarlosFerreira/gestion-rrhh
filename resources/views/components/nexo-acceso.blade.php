@props(['href', 'titulo', 'codigo' => null])
<a href="{{ $href }}" {{ $attributes->class(['group flex min-h-12 w-full min-w-0 items-center gap-3 rounded-lg border border-slate-200 bg-white p-3 text-brand-primary-dark transition hover:border-brand-primary hover:bg-brand-primary-soft focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-primary sm:w-auto']) }}>
    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-primary-soft" aria-hidden="true">
        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M7 3h7l5 5v13H5V3h2Zm7 0v6h5M8 13h8M8 17h5"/></svg>
    </span>
    <span class="min-w-0 flex-1">
        <span class="block break-words text-sm font-semibold">{{ $titulo }}</span>
        @if($codigo)<span class="block break-all font-mono text-xs text-slate-600">{{ $codigo }}</span>@endif
    </span>
    <svg class="h-4 w-4 shrink-0 transition group-hover:translate-x-0.5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
</a>
