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
        Schema::create('lodging_request_group_quotas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lodging_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('required_capacity');
            $table->timestamps();

            $table->unique(['lodging_request_id', 'group_id'], 'lodging_request_group_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lodging_request_group_quotas');
    }
};
