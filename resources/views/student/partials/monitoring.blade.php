<section class="mx-5 my-4 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm" data-monitoring data-focus-guard="{{ ($preflight ? ($activeAttempt?->supervision_focus_guard ?? true) : $attempt->supervision_focus_guard) ? '1' : '0' }}" data-new-object-checks="{{ ($preflight ? ($activeAttempt?->supervision_new_objects ?? true) : $attempt->supervision_new_objects) ? '1' : '0' }}" data-scene-baseline="{{ json_encode($preflight ? $activeAttempt?->supervision_scene_baseline : $attempt->supervision_scene_baseline) }}" data-visibility-stop="{{ ($preflight ? ($activeAttempt?->supervision_strict_visibility ?? true) : $attempt->supervision_strict_visibility) ? '1' : '0' }}" data-attempt-id="{{ $preflight ? ($activeAttempt?->id ?? '') : $attempt->id }}" data-warning-used="{{ !$preflight && $attempt->supervision_warned_at ? '1' : '0' }}" data-object-checks="{{ ($preflight ? ($activeAttempt?->supervision_object_checks ?? true) : $attempt->supervision_object_checks) ? '1' : '0' }}" data-auto-stop="{{ $preflight ? (($activeAttempt?->integrity_auto_stop ?? true) ? '1' : '0') : ($attempt->integrity_auto_stop ? '1' : '0') }}" data-face-module="{{ asset('js/exam-face-detector.mjs') }}?v=3" data-preflight="{{ $preflight ? '1' : '0' }}" data-endpoint="{{ $preflight ? '' : route('student.monitoring.store', $attempt) }}">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-3 py-3 sm:px-5">
        <h2 class="text-sm font-bold text-mk-navy">{{ $preflight ? 'Exam readiness' : 'Exam supervision' }}</h2>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">Private preview</span>
    </div>
    <div class="grid gap-3 p-3 sm:grid-cols-[180px_1fr] sm:gap-5 sm:p-5">
        <div class="relative flex aspect-video items-center justify-center overflow-hidden rounded-lg bg-mk-navy">
            <span class="absolute text-xs text-white/70">Camera preview</span>
            <video muted autoplay playsinline class="relative h-full w-full object-contain" aria-label="Your camera preview"></video>
        </div>
        <div class="min-w-0">
            <p role="status" aria-live="polite" data-monitoring-status class="text-sm font-semibold text-mk-navy">Ready to check your camera</p>
            <p class="mt-1 text-xs leading-5 text-slate-500" data-face-status></p>
            <p class="mt-1 text-xs leading-5 text-slate-500" data-object-status></p>
            @if (!$preflight && !$attempt->supervision_focus_guard)
                <p class="mt-2 rounded-lg bg-amber-50 p-2 text-xs font-semibold text-amber-900">This older attempt keeps its original stop policy. Window-focus and shortcut stops apply to newly started monitored attempts.</p>
            @endif
            @if (!$preflight && !$attempt->supervision_object_checks)
                <p class="mt-1 text-xs text-slate-500">Phone and book checks apply to newly started monitored attempts.</p>
            @endif
            <div class="mt-3 flex flex-wrap items-center gap-3">
                <button type="button" class="min-h-11 rounded-lg bg-mk-navy px-4 py-2 text-sm font-bold text-white hover:bg-slate-700 focus:ring-2 focus:ring-mk-gold" data-camera-start>{{ $preflight ? 'Check camera' : 'Reconnect camera' }}</button>
                <span data-integrity-warning role="status" aria-live="polite" class="text-xs font-semibold text-amber-800">Keep the exam tab open</span>
            </div>
        </div>
    </div>
    <x-info-disclosure label="Privacy and exam integrity policy" :heading="'Privacy & exam integrity policy'" class="border-t border-slate-100 px-3 py-1 sm:px-5">
        <p>No audio, video or images are recorded or uploaded. Tab changes and camera interruptions are logged; face counting runs on this device. Repeated incidents trigger warnings for review, never an automatic grade penalty. Looking away alone is not proof of misconduct.</p>
        <p class="mt-2">After hearing your explanation, an instructor may issue a formal warning or deduct up to 100 percentage points for confirmed misconduct under your institution's policy. Written reasons appear with your result, where you can submit an explanation or appeal. Contact your instructor for camera accommodations.</p>
    </x-info-disclosure>
    <dialog data-supervision-dialog aria-labelledby="supervision-dialog-title" aria-describedby="supervision-dialog-message" class="m-auto max-h-[calc(100dvh_-_2rem)] w-[calc(100%_-_2rem)] max-w-md overflow-y-auto rounded-2xl border-0 p-0 shadow-2xl backdrop:bg-slate-950/70">
        <div class="p-4 sm:p-6">
            <p class="text-xs font-black uppercase tracking-wide text-amber-700">Exam supervision</p>
            <h2 id="supervision-dialog-title" data-dialog-title class="mt-2 text-xl font-black text-mk-navy">Camera warning</h2>
            <p id="supervision-dialog-message" data-dialog-message class="mt-3 text-sm leading-6 text-slate-700"></p>
            <div class="mt-5 flex flex-wrap gap-3">
                <button type="button" data-dialog-dismiss class="min-h-11 rounded-lg bg-mk-navy px-4 py-2 text-sm font-bold text-white">I understand</button>
                <a data-dialog-return hidden href="{{ route('student.courses.learn', $course) }}" class="rounded-lg bg-mk-navy px-4 py-3 text-sm font-bold text-white">Return to course</a>
            </div>
        </div>
    </dialog>
    @if ($preflight && ($activeAttempt?->integrity_auto_stop ?? true))
        <p class="border-t border-amber-200 bg-amber-50 px-5 py-3 text-xs font-semibold leading-5 text-amber-900">You receive one camera warning across the entire attempt. Switching tabs or minimizing stops this attempt for review. After camera setup, leaving the exam window (including browser controls) for more than a brief focus transition also stops it. A screenshot-related shortcut stops it only if that key event reaches this page. Screenshots and eye movements are not reliably detectable and are not treated as proof of cheating. Continued face absence (10 seconds), multiple faces (3 seconds), or a visible phone/book (8 seconds) stops the attempt and notifies your instructor. Clear loose items before the setup scan and keep the camera fixed. Newly detected object categories that remain visible for 8 seconds also stop the test for review. Ordinary head/hand movement alone is not treated as an object. Objects the model cannot recognize can still be missed. Only your instructor can resume it. No automatic failure or misconduct finding is made.</p>
    @endif
    <script src="{{ asset('js/final-test-monitoring.js') }}?v=10" defer></script>
</section>
