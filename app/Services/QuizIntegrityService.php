<?php
namespace App\Services;
use App\Models\QuizAttempt;
use App\Models\Certificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class QuizIntegrityService {
 public function decide(QuizAttempt $attempt, User $reviewer, string $outcome, int $deduction, string $reason): void {
  DB::transaction(function () use ($attempt, $reviewer, $outcome, $deduction, $reason) {
   $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
   $course = $attempt->quiz->courseContext();
   abort_unless($reviewer->role === User::ROLE_INSTRUCTOR && $course?->instructor_id === $reviewer->id, 403);
   abort_unless($attempt->integrity_policy_accepted && $attempt->camera_monitoring && $attempt->quiz->isFinalTest() && $attempt->submitted_at, 422);
   if (!in_array($outcome, ['clear', 'warning', 'deduction'], true) || trim($reason) === '' || $deduction < 0 || $deduction > 100 || ($outcome === 'deduction' && !$deduction)) {
    throw ValidationException::withMessages(['outcome' => 'Select an outcome, a valid deduction and a written reason.']);
   }
   $deduction = $outcome === 'deduction' ? $deduction : 0;
   if (($deduction || $attempt->integrity_deduction) && Certificate::where('user_id', $attempt->user_id)->where('course_id', $course->id)->where('status', Certificate::STATUS_ISSUED)->exists()) {
    throw ValidationException::withMessages(['outcome' => 'A certificate has been issued. Ask an administrator to resolve the certificate before changing this result.']);
   }
   $raw = $attempt->total_points > 0 ? (int) round($attempt->score / $attempt->total_points * 100) : 0;
   $percentage = max(0, $raw - $deduction);
   $status = $attempt->status === QuizAttempt::STATUS_SUBMITTED ? QuizAttempt::STATUS_SUBMITTED : ($percentage >= $attempt->quiz->passing_score ? QuizAttempt::STATUS_PASSED : QuizAttempt::STATUS_FAILED);
   $attempt->forceFill(['integrity_deduction' => $deduction, 'percentage' => $percentage, 'status' => $status])->save();
   DB::table('quiz_integrity_decisions')->insert(['quiz_attempt_id' => $attempt->id, 'reviewer_id' => $reviewer->id, 'outcome' => $outcome, 'deduction' => $deduction, 'reason' => trim($reason), 'student_response' => $attempt->integrity_response, 'created_at' => now()]);
  });
 }
}
