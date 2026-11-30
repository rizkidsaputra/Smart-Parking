<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('parking_areas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('location', 200);
            $table->unsignedInteger('capacity');
        });
        Schema::create('parking_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parking_area_id')->constrained()->cascadeOnDelete();
            $table->string('label', 30);
            $table->boolean('occupied')->default(false);
            $table->unique(['parking_area_id', 'label']);
        });
        Schema::create('parking_fines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('amount');
            $table->string('reason', 250);
            $table->date('issued_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_fines');
        Schema::dropIfExists('parking_slots');
        Schema::dropIfExists('parking_areas');
    }
};
