<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('quiz_attempts', function (Blueprint $t) { $t->boolean('supervision_object_checks')->default(false); $t->timestamp('supervision_warned_at')->nullable(); }); }
 public function down(): void { Schema::table('quiz_attempts', fn (Blueprint $t) => $t->dropColumn(['supervision_object_checks', 'supervision_warned_at'])); }
};
