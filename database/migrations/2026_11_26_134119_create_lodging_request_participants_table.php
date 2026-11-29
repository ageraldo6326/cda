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
        Schema::create('lodging_request_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lodging_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('guest_id')->constrained()->restrictOnDelete();
            $table->foreignId('registered_by_user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('registered_at');
            $table->timestamps();

            $table->unique(['lodging_request_id', 'guest_id'], 'lodging_request_guest_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lodging_request_participants');
    }
};
