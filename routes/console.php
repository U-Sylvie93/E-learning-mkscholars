<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Configure the Laravel scheduler on the host to enforce this retention period.
Artisan::command('monitoring:prune', function (): void {
    $cutoff = now()->subDays(30);
    \App\Models\QuizMonitoringEvent::where('created_at', '<', $cutoff)->delete();
    \App\Models\QuizAttempt::where('monitoring_reviewed_at', '<', $cutoff)
        ->update(['monitoring_notes' => null, 'monitoring_reviewer_id' => null]);
    $this->info('Monitoring events and review notes older than 30 days removed.');
})->purpose('Remove old final-test monitoring metadata')->daily();
