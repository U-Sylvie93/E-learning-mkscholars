<?php
namespace App\Services;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class ExamSupervisionService {
 public function record(QuizAttempt $attempt, array $data): bool {
  return DB::transaction(function () use ($attempt, $data) {
   $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
   abort_unless($attempt->status === QuizAttempt::STATUS_IN_PROGRESS && !$attempt->submitted_at, 409);
   if ($attempt->integrity_stopped_at) return true;
   if ($data['type'] === 'object_baseline') {
    abort_unless($attempt->supervision_new_objects && isset($data['baseline_labels']) && is_array($data['baseline_labels']), 422);
    if ($attempt->supervision_scene_baseline === null) {
     $attempt->forceFill(['supervision_scene_baseline' => array_values(array_unique(array_diff($data['baseline_labels'], ['person', 'cell phone', 'book'])))])->save();
    }
    return false;
   }
   if (str_starts_with($data['type'], 'warning_')) {
    $minimum = ['warning_no_face' => 2, 'warning_multiple_faces' => 1, 'warning_phone' => 3, 'warning_book' => 3, 'warning_object' => 3][$data['type']] ?? null;
    abort_unless($minimum !== null && $data['duration_seconds'] >= $minimum, 422);
    if ($data['type'] === 'warning_object') abort_unless($attempt->supervision_new_objects, 422);
    if (in_array($data['type'], ['warning_phone', 'warning_book'], true)) abort_unless($attempt->supervision_object_checks, 422);
    if (!$attempt->supervision_warned_at) {
     $attempt->forceFill(['supervision_warned_at' => now()])->save();
     $attempt->monitoringEvents()->firstOrCreate(['event_key' => $data['event_key']], $data);
    }
    return false;
   }
   $event = $attempt->monitoringEvents()->firstOrCreate(['event_key' => $data['event_key']], $data);
   $sustained = ($attempt->supervision_focus_guard && in_array($data['type'], ['window_focus_lost', 'capture_shortcut'], true)) || ($attempt->supervision_new_objects && $data['type'] === 'new_object_detected' && $data['duration_seconds'] >= 8) || ($attempt->supervision_strict_visibility && $data['type'] === 'tab_hidden') || ($data['type'] === 'no_face' && $data['duration_seconds'] >= 10) || ($data['type'] === 'multiple_faces' && $data['duration_seconds'] >= 3) || ($attempt->supervision_object_checks && in_array($data['type'], ['phone_detected', 'book_detected'], true) && $data['duration_seconds'] >= 8);
   if ($event->wasRecentlyCreated && $sustained && $attempt->integrity_auto_stop && (!$attempt->expires_at || $attempt->expires_at->isFuture())) {
    $attempt->forceFill(['integrity_stopped_at' => now(), 'integrity_stop_reason' => $data['type'], 'monitoring_review' => 'follow_up_needed'])->save();
    $course = $attempt->quiz->courseContext();
    if ($course?->instructor_id) {
     app(AppNotificationService::class)->createForUser($course->instructor_id, [
      'title' => 'Final test stopped · attempt '.$attempt->id.' · event '.$event->id,
      'message' => ($attempt->user?->name ?? 'A student').' had a final-test attempt stopped after '.(match ($data['type']) { 'window_focus_lost' => 'the exam window lost focus', 'capture_shortcut' => 'the browser reported a screenshot-related shortcut (capture is not confirmed)', 'new_object_detected' => 'a newly detected object remained in view', 'tab_hidden' => 'the exam tab became hidden', 'no_face' => 'sustained face absence', 'phone_detected' => 'a possible phone remained visible', 'book_detected' => 'a possible book remained visible', default => 'multiple faces were detected' }).'. Suspected integrity issue; review required. No misconduct finding or automatic grade penalty has been made.',
      'type' => 'warning', 'category' => 'quiz', 'action_url' => route('instructor.courses.quiz-attempts', $course),
     ]);
    }
    return true;
   }
   return false;
  });
 }
 public function resume(QuizAttempt $attempt, User $instructor): void {
  DB::transaction(function () use ($attempt, $instructor) {
   $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
   abort_unless($instructor->role === User::ROLE_INSTRUCTOR && $attempt->quiz->courseContext()?->instructor_id === $instructor->id, 403);
   abort_unless($attempt->integrity_stopped_at && !$attempt->submitted_at && $attempt->status === QuizAttempt::STATUS_IN_PROGRESS, 422);
   $expires = $attempt->expires_at?->copy()->addSeconds((int) $attempt->integrity_stopped_at->diffInSeconds(now()));
   $attempt->forceFill(['integrity_stopped_at' => null, 'integrity_stop_reason' => null, 'expires_at' => $expires])->save();
   $attempt->monitoringEvents()->create(['event_key' => (string) Str::uuid(), 'type' => 'instructor_resumed', 'duration_seconds' => 0]);
  });
 }
}
