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
        Schema::create('operation_group_quotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operation_requirement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('required_capacity');
            $table->timestamps();

            $table->unique(['operation_requirement_id', 'group_id'], 'operation_group_quota_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operation_group_quotas');
    }
};
