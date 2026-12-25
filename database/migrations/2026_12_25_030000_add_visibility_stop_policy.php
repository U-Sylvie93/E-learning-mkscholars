<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('quiz_attempts', fn (Blueprint $t) => $t->boolean('supervision_strict_visibility')->default(false)); }
 public function down(): void { Schema::table('quiz_attempts', fn (Blueprint $t) => $t->dropColumn('supervision_strict_visibility')); }
};
