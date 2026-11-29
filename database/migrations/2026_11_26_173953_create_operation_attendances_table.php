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
        Schema::create('operation_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_participant_id')->constrained()->cascadeOnDelete();
            $table->dateTime('checked_in_at');
            $table->foreignId('checked_in_by_user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('checked_out_at')->nullable();
            $table->foreignId('checked_out_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['operation_participant_id', 'checked_out_at'], 'operation_attendance_open_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operation_attendances');
    }
};
