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
        Schema::create('operation_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('source', 20);
            $table->string('requester_name');
            $table->foreignId('registered_by_user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('registered_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operation_requirements');
    }
};
