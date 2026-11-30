<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('student');
            $t->string('nim')->nullable()->unique();
            $t->string('uid')->nullable()->unique();
            $t->string('plate')->nullable()->unique();
            $t->string('vehicle')->nullable();
            $t->boolean('enabled')->default(true);
        });
        Schema::create('parking_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('capacity')->default(500);
            $t->timestamp('last_seen_at')->nullable();
        });
        Schema::create('gate_transactions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('user_id')->constrained();
            $t->string('direction');
            $t->string('state')->default('pending');
            $t->timestamp('expires_at');
            $t->timestamps();
        });
        Schema::create('parking_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('plate');
            $t->string('uid');
            $t->timestamp('entered_at');
            $t->timestamp('exited_at')->nullable();
            $t->uuid('entry_transaction')->unique();
            $t->uuid('exit_transaction')->nullable()->unique();
        });
        Schema::create('parking_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('parking_session_id')->constrained();
            $t->date('night');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->unique(['parking_session_id', 'night']);
        });
        DB::table('parking_settings')->insert(['id' => 1, 'capacity' => 500]);
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_notices');
        Schema::dropIfExists('parking_sessions');
        Schema::dropIfExists('gate_transactions');
        Schema::dropIfExists('parking_settings');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'nim', 'uid', 'plate', 'vehicle', 'enabled']));
    }
};
