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
        Schema::create('operation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_requirement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained()->restrictOnDelete();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->boolean('requires_lodging')->default(false);
            $table->dateTime('no_show_at')->nullable();
            $table->foreignId('no_show_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('registered_by_user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('registered_at');
            $table->timestamps();

            $table->unique(['operation_id', 'guest_id']);
            $table->index(['operation_id', 'group_id']);
            $table->index(['operation_id', 'requires_lodging']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operation_participants');
    }
};
