<section class="mx-5 my-4 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" data-monitoring data-face-module="{{ asset('js/exam-face-detector.mjs') }}?v=1" data-preflight="{{ $preflight ? '1' : '0' }}" data-warning-count="{{ $preflight ? 0 : $attempt->monitoringEvents()->where(function ($q) { $q->whereIn('type', ['no_face', 'multiple_faces'])->orWhere(function ($q) { $q->where('type', 'tab_hidden')->where('duration_seconds', '>', 0); }); })->count() }}" data-endpoint="{{ $preflight ? '' : route('student.monitoring.store', $attempt) }}">
    <div class="flex items-center justify-between border-b border-slate-100 px-5 py-3">
        <h2 class="text-sm font-bold text-mk-navy">{{ $preflight ? 'Exam readiness' : 'Exam supervision' }}</h2>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Private preview</span>
    </div>
    <div class="grid gap-5 p-5 sm:grid-cols-[180px_1fr]">
        <div class="relative flex aspect-video items-center justify-center overflow-hidden rounded-lg bg-mk-navy">
            <span class="absolute text-xs text-white/70">Camera preview</span>
            <video muted autoplay playsinline class="relative h-full w-full object-cover" aria-label="Your camera preview"></video>
        </div>
        <div class="min-w-0">
            <p role="status" aria-live="polite" data-monitoring-status class="text-sm font-semibold text-mk-navy">Ready to check your camera</p>
            <p class="mt-1 text-xs leading-5 text-slate-500" data-face-status></p>
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <button type="button" class="rounded-lg bg-mk-navy px-4 py-2 text-xs font-bold text-white hover:bg-slate-700 focus:ring-2 focus:ring-mk-gold" data-camera-start>{{ $preflight ? 'Check camera' : 'Reconnect camera' }}</button>
                <span data-integrity-warning role="status" aria-live="polite" class="text-xs font-semibold text-amber-800">Keep the exam tab open</span>
            </div>
        </div>
    </div>
    <details class="border-t border-slate-100 px-5 py-3 text-xs leading-5 text-slate-500">
        <summary class="cursor-pointer font-semibold text-slate-600">Privacy &amp; exam integrity policy</summary>
        <p class="mt-2">No audio, video or images are recorded or uploaded. Tab changes and camera interruptions are logged; face counting runs on this device. Repeated incidents trigger warnings for review, never an automatic grade penalty. Looking away alone is not proof of misconduct.</p>
        <p class="mt-2">After hearing your explanation, an instructor may issue a formal warning or deduct up to 100 percentage points for confirmed misconduct under your institution's policy. Written reasons appear with your result, where you can submit an explanation or appeal. Contact your instructor for camera accommodations.</p>
    </details>
    <script src="{{ asset('js/final-test-monitoring.js') }}?v=3" defer></script>
</section>
