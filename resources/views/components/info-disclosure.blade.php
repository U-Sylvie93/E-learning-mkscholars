@props(['label', 'heading' => null])

<details {{ $attributes }}>
    <summary @class([
        'mk-focus flex min-h-11 w-fit cursor-pointer list-none items-center gap-2 rounded-md px-2 text-mk-blue hover:bg-mk-cloud [&::-webkit-details-marker]:hidden',
        'min-w-11 justify-center' => ! $heading,
    ]) aria-label="{{ $label }}" title="{{ $label }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" class="size-5" aria-hidden="true">
            <circle cx="12" cy="12" r="9" />
            <path d="M12 11v5m0-8h.01" />
        </svg>
        @if ($heading)
            <span class="text-sm font-semibold">{{ $heading }}</span>
        @endif
    </summary>
    <div class="mt-2 rounded-lg border border-slate-200 bg-mk-cloud px-3 py-2 text-sm font-normal leading-relaxed text-slate-700">
        {{ $slot }}
    </div>
</details>
