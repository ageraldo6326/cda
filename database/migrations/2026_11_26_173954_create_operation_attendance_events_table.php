<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('operation_attendance_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_participant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30);
            $table->dateTime('occurred_at');
            $table->foreignId('recorded_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['operation_participant_id', 'occurred_at'], 'operation_attendance_event_history');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operation_attendance_events');
    }
};
