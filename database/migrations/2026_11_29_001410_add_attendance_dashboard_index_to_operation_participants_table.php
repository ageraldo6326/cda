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
        Schema::table('operation_participants', function (Blueprint $table) {
            $table->index(['operation_id', 'no_show_at'], 'operation_participants_attendance_state_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('operation_participants', function (Blueprint $table) {
            $table->dropIndex('operation_participants_attendance_state_index');
        });
    }
};
