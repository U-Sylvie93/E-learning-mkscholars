<section class="m-5 rounded-lg border border-slate-200 bg-slate-50 p-4" data-monitoring data-preflight="{{ $preflight ? '1' : '0' }}" data-endpoint="{{ $preflight ? '' : route('student.monitoring.store', $attempt) }}">
    <h2 class="font-bold">Final test camera check</h2>
    <p class="text-sm">Camera images stay on your device. No audio or video is recorded or uploaded. Camera interruptions, hidden exam tabs and supported face checks are logged for your instructor. Flags do not prove cheating and do not change grades. Contact your instructor for an alternative arrangement if you cannot use a camera.</p>
    <video muted autoplay playsinline class="mt-3 w-40 rounded" aria-label="Your camera preview"></video>
    <p role="status" aria-live="polite" data-monitoring-status>Camera has not been checked.</p>
    <p class="text-sm" data-face-status></p>
    <button type="button" class="mt-2 rounded border p-2 font-bold" data-camera-start>Check / reconnect camera</button>
    <script src="{{ asset('js/final-test-monitoring.js') }}" defer></script>
</section>
