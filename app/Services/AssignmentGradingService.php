<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\AssignmentSubmission;
use App\Notifications\AssignmentGradedEmail;

class AssignmentGradingService
{
    public function __construct(
        private AppNotificationService $notifications,
        private EmailNotificationService $email,
    ) {}

    public function notifyIfNewlyGraded(AssignmentSubmission $submission): void
    {
        if (! $submission->wasChanged('status') || $submission->status !== AssignmentSubmission::STATUS_GRADED) {
            return;
        }

        $assignment = $submission->assignment;
        $url = $assignment ? route('student.assignments.show', $assignment) : null;

        $this->notifications->createForUser($submission->user_id, [
            'title' => 'Assignment graded',
            'message' => 'Your submission for '.($assignment?->title ?? 'an assignment').' has been graded.',
            'type' => AppNotification::TYPE_SUCCESS,
            'category' => AppNotification::CATEGORY_ASSIGNMENT,
            'action_url' => $url,
            'created_by' => auth()->id(),
        ]);

        if ($submission->user) {
            $this->email->sendToUser(
                $submission->user,
                new AssignmentGradedEmail($submission->user->name, $assignment?->title ?? 'your assignment', $url),
            );
        }
    }
}
