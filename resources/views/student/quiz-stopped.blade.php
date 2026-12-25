<x-quiz-focus-shell :title="$quiz->title">
    <section class="mx-auto mt-12 max-w-xl rounded-xl bg-white p-8 shadow-xl" role="alert">
        <p class="text-xs font-bold uppercase tracking-wide text-amber-700">Instructor review required</p>
        <h1 class="mt-3 text-2xl font-black text-mk-navy">Your final test has been stopped</h1>
        <p class="mt-4 text-sm leading-6">{{ match ($attempt->integrity_stop_reason) { 'window_focus_lost' => 'The exam window lost focus during the attempt.', 'capture_shortcut' => 'The browser reported a screenshot-related shortcut. This does not establish that an image was captured.', 'new_object_detected' => 'A newly detected object remained in view after the warning.', 'tab_hidden' => 'The exam tab became hidden during the attempt.', 'no_face' => 'Your face was not visible for at least 10 seconds.', 'phone_detected' => 'A possible phone remained visible after the warning.', 'book_detected' => 'A possible book remained visible after the warning.', default => 'More than one face was visible for at least 3 seconds.' } }} This is a suspected exam integrity issue, not a finding that you cheated.</p>
        <p class="mt-3 text-sm leading-6">Your instructor has been notified. Previously saved answers are preserved, and the timer is paused. You cannot answer or submit until your instructor resumes the attempt.</p>
        <x-button :href="route('student.courses.learn', $course)" class="mt-6">Return to course</x-button>
    </section>
</x-quiz-focus-shell>
