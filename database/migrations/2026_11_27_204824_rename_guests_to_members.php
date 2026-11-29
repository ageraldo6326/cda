<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::rename('guests', 'members');

        Schema::table('stays', function (Blueprint $table) {
            $table->renameColumn('guest_id', 'member_id');
        });

        Schema::table('lodging_request_participants', function (Blueprint $table) {
            $table->renameColumn('guest_id', 'member_id');
        });

        Schema::table('operation_participants', function (Blueprint $table) {
            $table->renameColumn('guest_id', 'member_id');
        });

        Schema::table('group_memberships', function (Blueprint $table) {
            $table->renameColumn('guest_id', 'member_id');
        });

        DB::table('users')
            ->where('role', 'guest')
            ->update(['role' => 'member']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('users')
            ->where('role', 'member')
            ->update(['role' => 'guest']);

        Schema::table('group_memberships', function (Blueprint $table) {
            $table->renameColumn('member_id', 'guest_id');
        });

        Schema::table('operation_participants', function (Blueprint $table) {
            $table->renameColumn('member_id', 'guest_id');
        });

        Schema::table('lodging_request_participants', function (Blueprint $table) {
            $table->renameColumn('member_id', 'guest_id');
        });

        Schema::table('stays', function (Blueprint $table) {
            $table->renameColumn('member_id', 'guest_id');
        });

        Schema::rename('members', 'guests');
    }
};
