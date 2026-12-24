@props(['titulo', 'abierto' => false])
<details {{ $attributes->class(['group rounded-lg border border-slate-200 bg-white']) }} @if($abierto) open @endif>
    <summary class="flex cursor-pointer list-none items-center justify-between gap-3 rounded-lg px-3 py-3 text-sm font-semibold text-brand-primary-dark hover:bg-brand-primary-soft focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-primary">
        <span>{{ $titulo }}</span>
        <svg class="h-4 w-4 shrink-0 transition group-open:rotate-180" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </summary>
    <div class="space-y-3 border-t border-slate-100 p-3">{{ $slot }}</div>
</details>
