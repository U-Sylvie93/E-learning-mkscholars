<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuizMonitoringEvent extends Model
{
    protected $fillable = ['event_key', 'type', 'duration_seconds'];
}
