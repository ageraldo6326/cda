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
        Schema::create('operation_lodgings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('address')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('operation_lodging_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_lodging_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 20);
            $table->unsignedSmallInteger('capacity');
            $table->text('location')->nullable();
            $table->timestamps();

            $table->unique(['operation_lodging_id', 'name'], 'operation_lodging_unit_name_unique');
        });

        Schema::create('operation_lodging_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_lodging_unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('operation_participant_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operation_lodging_assignments');
        Schema::dropIfExists('operation_lodging_units');
        Schema::dropIfExists('operation_lodgings');
    }
};
