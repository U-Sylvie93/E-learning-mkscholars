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
   $event = $attempt->monitoringEvents()->firstOrCreate(['event_key' => $data['event_key']], $data);
   $sustained = ($data['type'] === 'no_face' && $data['duration_seconds'] >= 10) || ($data['type'] === 'multiple_faces' && $data['duration_seconds'] >= 3);
   if ($event->wasRecentlyCreated && $sustained && $attempt->integrity_auto_stop && (!$attempt->expires_at || $attempt->expires_at->isFuture())) {
    $attempt->forceFill(['integrity_stopped_at' => now(), 'integrity_stop_reason' => $data['type'], 'monitoring_review' => 'follow_up_needed'])->save();
    $course = $attempt->quiz->courseContext();
    if ($course?->instructor_id) {
     app(AppNotificationService::class)->createForUser($course->instructor_id, [
      'title' => 'Final test stopped · attempt '.$attempt->id.' · event '.$event->id,
      'message' => ($attempt->user?->name ?? 'A student').' had a final-test attempt stopped after '.($data['type'] === 'no_face' ? 'sustained face absence' : 'multiple faces were detected').'. Suspected integrity issue; review required. No misconduct finding or automatic grade penalty has been made.',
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
