<?php

namespace App\Services;

use App\Models\Quiz;
use App\Models\QuizAnswer;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuizAttemptService
{
    public function publishedQuestions(Quiz $quiz): Collection
    {
        return $quiz->questions()
            ->where('status', QuizQuestion::STATUS_PUBLISHED)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with(['options' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])
            ->get();
    }

    public function completedAttemptCount(User $user, Quiz $quiz): int
    {
        return QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->whereIn('status', [
                QuizAttempt::STATUS_PASSED,
                QuizAttempt::STATUS_FAILED,
                QuizAttempt::STATUS_SUBMITTED,
            ])
            ->count();
    }

    public function activeAttempt(User $user, Quiz $quiz): ?QuizAttempt
    {
        $attempt = QuizAttempt::query()
            ->where('quiz_id', $quiz->id)
            ->where('user_id', $user->id)
            ->where('status', QuizAttempt::STATUS_IN_PROGRESS)
            ->latest('started_at')
            ->first();

        if ($attempt && $this->isExpired($attempt)) {
            $this->submit($attempt, $quiz);

            return null;
        }

        return $attempt;
    }

    public function startOrResume(User $user, Quiz $quiz): QuizAttempt
    {
        $questions = $this->publishedQuestions($quiz);

        if ($quiz->status !== Quiz::STATUS_PUBLISHED) {
            abort(404);
        }

        if ($questions->isEmpty()) {
            throw ValidationException::withMessages([
                'quiz' => 'This quiz does not have published questions yet.',
            ]);
        }

        if ($questions->contains(fn (QuizQuestion $question): bool => $question->requiresOptions() && $question->options->isEmpty())) {
            throw ValidationException::withMessages([
                'quiz' => 'This quiz is missing answer options. Please contact your instructor.',
            ]);
        }

        if ($activeAttempt = $this->activeAttempt($user, $quiz)) {
            return $activeAttempt;
        }

        if ($quiz->max_attempts !== null && $this->completedAttemptCount($user, $quiz) >= $quiz->max_attempts) {
            throw ValidationException::withMessages([
                'quiz' => 'You have reached the maximum number of attempts for this quiz.',
            ]);
        }

        return QuizAttempt::create([
            'supervision_focus_guard' => $quiz->isFinalTest() && $quiz->camera_monitoring,
            'supervision_new_objects' => $quiz->isFinalTest() && $quiz->camera_monitoring,
            'supervision_strict_visibility' => $quiz->isFinalTest() && $quiz->camera_monitoring,
            'supervision_object_checks' => $quiz->isFinalTest() && $quiz->camera_monitoring,
            'integrity_auto_stop' => $quiz->isFinalTest() && $quiz->camera_monitoring,
            'integrity_policy_accepted' => $quiz->isFinalTest() && $quiz->camera_monitoring,
            'camera_monitoring' => $quiz->isFinalTest() && $quiz->camera_monitoring,
            'quiz_id' => $quiz->id,
            'user_id' => $user->id,
            'score' => 0,
            'total_points' => (int) $questions->sum('points'),
            'percentage' => 0,
            'status' => QuizAttempt::STATUS_IN_PROGRESS,
            'started_at' => now(),
            'expires_at' => $quiz->time_limit_minutes ? now()->addMinutes($quiz->time_limit_minutes) : null,
            'current_question_index' => 0,
        ]);
    }

    public function saveAnswer(QuizAttempt $attempt, Quiz $quiz, int $questionIndex, int|array|null $optionIds = null, ?string $answerText = null): QuizAnswer
    {
        $result = DB::transaction(function () use ($attempt, $quiz, $questionIndex, $optionIds, $answerText): ?QuizAnswer {
            $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            abort_if($attempt->integrity_stopped_at, 423, 'This test is stopped pending instructor review.');
            if ($attempt->status !== QuizAttempt::STATUS_IN_PROGRESS || $attempt->submitted_at) {
                throw ValidationException::withMessages([
                    'quiz' => 'This quiz attempt has already been submitted.',
                ]);
            }

            if ($this->isExpired($attempt)) {
                $this->submit($attempt, $quiz);

                return null;
            }

            $questions = $this->publishedQuestions($quiz)->values();
            $question = $questions->get($questionIndex);

            if (! $question) {
                throw ValidationException::withMessages([
                    'quiz' => 'The requested quiz question is not available.',
                ]);
            }

            if ($question->acceptsTextAnswer()) {
                $answerText = trim((string) $answerText);

                if ($answerText === '') {
                    throw ValidationException::withMessages([
                        'answer_text' => 'Please enter an answer.',
                    ]);
                }

                $answer = QuizAnswer::updateOrCreate(
                    [
                        'quiz_attempt_id' => $attempt->id,
                        'quiz_question_id' => $question->id,
                    ],
                    [
                        'quiz_option_id' => null,
                        'selected_option_ids' => null,
                        'answer_text' => $answerText,
                        'is_correct' => false,
                        'points_awarded' => 0,
                    ],
                );

                $attempt->forceFill([
                    'current_question_index' => min($questionIndex + 1, max($questions->count() - 1, 0)),
                ])->save();

                return $answer;
            }

            $selectedOptionIds = collect(is_array($optionIds) ? $optionIds : [$optionIds])
                ->map(fn ($optionId): int => (int) $optionId)
                ->filter(fn (int $optionId): bool => $optionId > 0)
                ->unique()
                ->values();

            if ($selectedOptionIds->isEmpty()) {
                $key = $question->acceptsMultipleOptions() ? 'option_ids' : 'option_id';
                $messages = [$key => 'Please select an answer.'];

                if ($key === 'option_ids') {
                    $messages['option_id'] = 'Please select an answer.';
                }

                throw ValidationException::withMessages($messages);
            }

            if (! $question->acceptsMultipleOptions() && $selectedOptionIds->count() !== 1) {
                throw ValidationException::withMessages([
                    'option_id' => 'Please select one answer.',
                ]);
            }

            $availableOptionIds = $question->options->pluck('id')->map(fn ($id): int => (int) $id);

            if ($selectedOptionIds->diff($availableOptionIds)->isNotEmpty()) {
                $key = $question->acceptsMultipleOptions() ? 'option_ids' : 'option_id';
                $messages = [$key => 'The selected answer does not belong to this question.'];

                if ($key === 'option_ids') {
                    $messages['option_id'] = 'The selected answer does not belong to this question.';
                }

                throw ValidationException::withMessages($messages);
            }

            $correctOptionIds = $question->options
                ->where('is_correct', true)
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->sort()
                ->values();
            $sortedSelectedOptionIds = $selectedOptionIds->sort()->values();
            $isCorrect = $question->acceptsMultipleOptions()
                ? $sortedSelectedOptionIds->all() === $correctOptionIds->all()
                : (bool) $question->options->firstWhere('id', $selectedOptionIds->first())?->is_correct;

            $answer = QuizAnswer::updateOrCreate(
                [
                    'quiz_attempt_id' => $attempt->id,
                    'quiz_question_id' => $question->id,
                ],
                [
                    'quiz_option_id' => $selectedOptionIds->first(),
                    'selected_option_ids' => $sortedSelectedOptionIds->all(),
                    'answer_text' => null,
                    'is_correct' => $isCorrect,
                    'points_awarded' => $isCorrect ? (int) $question->points : 0,
                ],
            );

            $attempt->forceFill([
                'current_question_index' => min($questionIndex + 1, max($questions->count() - 1, 0)),
            ])->save();

            return $answer;
        });
        if ($result === null) {
            throw ValidationException::withMessages(['quiz' => 'Time has expired for this attempt. Your saved answers were submitted.']);
        }
        return $result;
    }

    public function submit(QuizAttempt $attempt, Quiz $quiz): QuizAttempt
    {
        if ($attempt->submitted_at || $attempt->status !== QuizAttempt::STATUS_IN_PROGRESS) {
            return $attempt;
        }

        return DB::transaction(function () use ($attempt, $quiz): QuizAttempt {
            $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            abort_if($attempt->integrity_stopped_at, 423, 'This test is stopped pending instructor review.');
            if ($attempt->submitted_at || $attempt->status !== QuizAttempt::STATUS_IN_PROGRESS) return $attempt;
            $questions = $this->publishedQuestions($quiz);
            foreach ($questions->filter(fn (QuizQuestion $question): bool => $question->acceptsTextAnswer()) as $question) {
                QuizAnswer::firstOrCreate([
                    'quiz_attempt_id' => $attempt->id,
                    'quiz_question_id' => $question->id,
                ], ['is_correct' => false, 'points_awarded' => 0]);
            }
            $totalPoints = (int) $questions->sum('points');
            $score = (int) QuizAnswer::query()
                ->where('quiz_attempt_id', $attempt->id)
                ->whereIn('quiz_question_id', $questions->pluck('id'))
                ->sum('points_awarded');
            $percentage = $totalPoints > 0 ? (int) round(($score / $totalPoints) * 100) : 0;

            $attempt->update([
                'score' => $score,
                'total_points' => $totalPoints,
                'percentage' => $percentage,
                'status' => $questions->contains(fn (QuizQuestion $question): bool => $question->acceptsTextAnswer()) || $totalPoints === 0
                    ? QuizAttempt::STATUS_SUBMITTED
                    : ($percentage >= $quiz->passing_score
                    ? QuizAttempt::STATUS_PASSED
                    : QuizAttempt::STATUS_FAILED),
                'submitted_at' => now(),
            ]);

            return $attempt->refresh();
        });
    }

    public function gradeAnswer(QuizAttempt $attempt, QuizAnswer $answer, User $instructor, int $points, ?string $feedback = null): QuizAttempt
    {
        return DB::transaction(function () use ($attempt, $answer, $instructor, $points, $feedback): QuizAttempt {
            $attempt = QuizAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            $question = $answer->question;
            abort_unless($instructor->role === User::ROLE_INSTRUCTOR && $attempt->quiz->courseContext()?->instructor_id === $instructor->id, 403);
            abort_unless($attempt->submitted_at && $answer->quiz_attempt_id === $attempt->id && $question?->quiz_id === $attempt->quiz_id && $question->acceptsTextAnswer(), 422);
            if ($points < 0 || $points > $question->points) {
                throw ValidationException::withMessages(['points' => 'Marks must be between 0 and '.$question->points.'.']);
            }
            $answer->update([
                'points_awarded' => $points,
                'is_correct' => $points === $question->points,
                'feedback' => $feedback,
                'graded_by' => $instructor->id,
                'graded_at' => now(),
            ]);
            $questions = $this->publishedQuestions($attempt->quiz);
            foreach ($questions->filter(fn (QuizQuestion $question): bool => $question->acceptsTextAnswer()) as $writtenQuestion) {
                QuizAnswer::firstOrCreate([
                    'quiz_attempt_id' => $attempt->id,
                    'quiz_question_id' => $writtenQuestion->id,
                ], ['is_correct' => false, 'points_awarded' => 0]);
            }
            $totalPoints = (int) $questions->sum('points');
            $score = (int) $attempt->answers()->whereIn('quiz_question_id', $questions->pluck('id'))->sum('points_awarded');
            $pending = $attempt->answers()->whereIn('quiz_question_id', $questions->filter(fn (QuizQuestion $question): bool => $question->acceptsTextAnswer())->pluck('id'))->whereNull('graded_at')->exists();
            $percentage = max(0, ($totalPoints > 0 ? (int) round($score / $totalPoints * 100) : 0) - $attempt->integrity_deduction);
            $attempt->update([
                'score' => $score,
                'total_points' => $totalPoints,
                'percentage' => $percentage,
                'status' => $pending ? QuizAttempt::STATUS_SUBMITTED : ($percentage >= $attempt->quiz->passing_score ? QuizAttempt::STATUS_PASSED : QuizAttempt::STATUS_FAILED),
            ]);

            return $attempt->refresh();
        });
    }

    public function isExpired(QuizAttempt $attempt): bool
    {
        return !$attempt->integrity_stopped_at && $attempt->expires_at !== null && now()->greaterThanOrEqualTo($attempt->expires_at);
    }

    public function secondsRemaining(QuizAttempt $attempt): ?int
    {
        if (! $attempt->expires_at) {
            return null;
        }

        return max(0, now()->diffInSeconds($attempt->expires_at, false));
    }
}
