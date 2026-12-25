<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('quiz_attempts', function (Blueprint $t) { $t->boolean('supervision_new_objects')->default(false); $t->json('supervision_scene_baseline')->nullable(); }); }
 public function down(): void { Schema::table('quiz_attempts', fn (Blueprint $t) => $t->dropColumn(['supervision_new_objects', 'supervision_scene_baseline'])); }
};
