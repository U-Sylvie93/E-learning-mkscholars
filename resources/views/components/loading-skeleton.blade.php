@props(['label'])

<div {{ $attributes->class('mx-auto w-full max-w-3xl space-y-4 rounded-lg border border-slate-200 bg-white p-5 sm:p-8') }}>
    <p class="sr-only" role="status">{{ $label }}</p>
    <div aria-hidden="true" class="space-y-4 motion-safe:animate-pulse">
        <div class="h-5 w-2/5 rounded bg-slate-200"></div>
        <div class="space-y-2">
            <div class="h-3 w-full rounded bg-slate-100"></div>
            <div class="h-3 w-11/12 rounded bg-slate-100"></div>
            <div class="h-3 w-3/4 rounded bg-slate-100"></div>
        </div>
        <div class="aspect-[4/3] rounded bg-slate-50"></div>
    </div>
</div>
