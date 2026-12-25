<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('quiz_attempts', function (Blueprint $t) { $t->boolean('integrity_auto_stop')->default(false); $t->timestamp('integrity_stopped_at')->nullable(); $t->string('integrity_stop_reason')->nullable(); }); }
 public function down(): void { Schema::table('quiz_attempts', fn (Blueprint $t) => $t->dropColumn(['integrity_auto_stop', 'integrity_stopped_at', 'integrity_stop_reason'])); }
};
