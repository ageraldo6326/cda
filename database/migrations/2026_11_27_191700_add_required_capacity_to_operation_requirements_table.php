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
        Schema::table('operation_requirements', function (Blueprint $table) {
            $table->unsignedSmallInteger('required_capacity')->nullable()->after('requester_name');
        });

        DB::table('operation_requirements')
            ->select('id')
            ->orderBy('id')
            ->each(function (object $requirement): void {
                $quotaTotal = (int) DB::table('operation_group_quotas')
                    ->where('operation_requirement_id', $requirement->id)
                    ->sum('required_capacity');

                DB::table('operation_requirements')
                    ->where('id', $requirement->id)
                    ->update(['required_capacity' => max($quotaTotal, 1)]);

                DB::table('operation_group_quotas')
                    ->where('operation_requirement_id', $requirement->id)
                    ->select(['id', 'group_id'])
                    ->orderBy('id')
                    ->each(function (object $quota) use ($requirement): void {
                        $assignedMembers = DB::table('operation_participants')
                            ->where('operation_requirement_id', $requirement->id)
                            ->where('group_id', $quota->group_id)
                            ->count();

                        if ($assignedMembers === 0) {
                            DB::table('operation_group_quotas')->where('id', $quota->id)->delete();

                            return;
                        }

                        DB::table('operation_group_quotas')
                            ->where('id', $quota->id)
                            ->update(['required_capacity' => $assignedMembers]);
                    });
            });

        Schema::table('operation_requirements', function (Blueprint $table) {
            $table->unsignedSmallInteger('required_capacity')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('operation_requirements', function (Blueprint $table) {
            $table->dropColumn('required_capacity');
        });
    }
};
