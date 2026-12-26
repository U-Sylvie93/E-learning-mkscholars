@props(['id', 'title', 'confirmLabel', 'variant' => 'primary'])

<dialog id="{{ $id }}" data-confirmation-dialog aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-description" class="m-auto w-[calc(100%_-_2rem)] max-w-md rounded-xl border border-slate-200 bg-white p-5 text-slate-800 shadow-xl backdrop:bg-slate-950/60 sm:p-6">
    <h2 id="{{ $id }}-title" class="text-lg font-extrabold text-mk-navy">{{ $title }}</h2>
    <div id="{{ $id }}-description" class="mt-2 text-sm leading-relaxed text-slate-700">{{ $slot }}</div>
    <div class="mt-5 flex flex-wrap justify-end gap-3">
        <x-button type="button" variant="secondary" size="sm" data-cancel-confirmation autofocus>Cancel</x-button>
        <x-button type="submit" :variant="$variant" size="sm" data-confirm-submit>{{ $confirmLabel }}</x-button>
    </div>
</dialog>
