<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('quiz_attempts', function (Blueprint $t) { $t->boolean('integrity_policy_accepted')->default(false); $t->unsignedTinyInteger('integrity_deduction')->default(0); $t->text('integrity_response')->nullable(); });
  Schema::create('quiz_integrity_decisions', function (Blueprint $t) {
   $t->id(); $t->foreignId('quiz_attempt_id')->constrained()->cascadeOnDelete(); $t->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
   $t->string('outcome'); $t->unsignedTinyInteger('deduction'); $t->text('reason'); $t->text('student_response')->nullable(); $t->timestamp('created_at');
  });
 }
 public function down(): void { Schema::dropIfExists('quiz_integrity_decisions'); Schema::table('quiz_attempts', fn (Blueprint $t) => $t->dropColumn(['integrity_policy_accepted', 'integrity_deduction', 'integrity_response'])); }
};
