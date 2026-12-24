<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('quizzes', fn (Blueprint $table) => $table->boolean('camera_monitoring')->default(false));
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->boolean('camera_monitoring')->default(false);
            $table->string('monitoring_review')->default('unreviewed');
            $table->text('monitoring_notes')->nullable();
            $table->foreignId('monitoring_reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('monitoring_reviewed_at')->nullable();
        });
        Schema::create('quiz_monitoring_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained()->cascadeOnDelete();
            $table->uuid('event_key');
            $table->string('type');
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->timestamps();
            $table->unique(['quiz_attempt_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_monitoring_events');
        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('monitoring_reviewer_id');
            $table->dropColumn(['camera_monitoring', 'monitoring_review', 'monitoring_notes', 'monitoring_reviewed_at']);
        });
        Schema::table('quizzes', fn (Blueprint $table) => $table->dropColumn('camera_monitoring'));
    }
};
