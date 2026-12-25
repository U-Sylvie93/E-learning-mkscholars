<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizAttempt extends Model
{
    use HasFactory;

    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_PASSED = 'passed';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'supervision_focus_guard',
        'supervision_new_objects',
        'supervision_strict_visibility',
        'supervision_object_checks',
        'integrity_auto_stop',
        'integrity_policy_accepted',
        'camera_monitoring',
        'quiz_id',
        'user_id',
        'score',
        'total_points',
        'percentage',
        'status',
        'started_at',
        'expires_at',
        'submitted_at',
        'current_question_index',
    ];

    protected function casts(): array
    {
        return [
            'supervision_focus_guard' => 'boolean',
            'supervision_new_objects' => 'boolean',
            'supervision_scene_baseline' => 'array',
            'supervision_strict_visibility' => 'boolean',
            'supervision_object_checks' => 'boolean',
            'supervision_warned_at' => 'datetime',
            'integrity_auto_stop' => 'boolean',
            'integrity_stopped_at' => 'datetime',
            'integrity_policy_accepted' => 'boolean',
            'integrity_deduction' => 'integer',
            'camera_monitoring' => 'boolean',
            'monitoring_reviewed_at' => 'datetime',
            'score' => 'integer',
            'total_points' => 'integer',
            'percentage' => 'integer',
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'current_question_index' => 'integer',
        ];
    }

    public function monitoringEvents(): HasMany
    {
        return $this->hasMany(QuizMonitoringEvent::class)->orderBy('id');
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function answers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class);
    }
}

