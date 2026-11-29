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
        Schema::create('lodging_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lodging_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('required_capacity');
            $table->date('planned_arrival_date');
            $table->time('planned_arrival_time')->nullable();
            $table->date('planned_departure_date');
            $table->time('planned_departure_time')->nullable();
            $table->string('event_reference')->nullable();
            $table->foreignId('registered_by_user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('registered_at');
            $table->char('request_key', 64)->unique();
            $table->timestamps();

            $table->index(['lodging_id', 'planned_arrival_date'], 'lodging_requests_arrival_index');
            $table->index(['lodging_id', 'planned_departure_date'], 'lodging_requests_departure_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lodging_requests');
    }
};
