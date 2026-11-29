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
        Schema::create('stays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('guest_id')->constrained()->restrictOnDelete();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->date('planned_arrival_date');
            $table->time('planned_arrival_time')->nullable();
            $table->date('planned_departure_date');
            $table->time('planned_departure_time')->nullable();
            $table->string('status', 20)->default('reserved');
            $table->foreignId('registered_by_user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('registered_at');
            $table->dateTime('checked_in_at')->nullable();
            $table->foreignId('checked_in_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('checked_out_at')->nullable();
            $table->foreignId('checked_out_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('no_show_at')->nullable();
            $table->foreignId('no_show_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->char('request_key', 64)->unique();
            $table->timestamps();

            $table->index(['status', 'planned_arrival_date']);
            $table->index(['guest_id', 'status']);
            $table->index(['planned_departure_date', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stays');
    }
};
