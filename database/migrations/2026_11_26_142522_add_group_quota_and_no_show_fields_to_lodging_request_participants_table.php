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
        Schema::table('lodging_request_participants', function (Blueprint $table) {
            $table->foreignId('lodging_request_group_quota_id')
                ->nullable()
                ->after('lodging_request_id');
            $table->foreign('lodging_request_group_quota_id', 'request_participant_group_quota_foreign')
                ->references('id')
                ->on('lodging_request_group_quotas')
                ->restrictOnDelete();
            $table->dateTime('no_show_at')->nullable()->after('registered_at');
            $table->foreignId('no_show_by_user_id')
                ->nullable()
                ->after('no_show_at')
                ->constrained('users')
                ->restrictOnDelete();
            $table->index(['lodging_request_id', 'no_show_at'], 'request_participants_no_show_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lodging_request_participants', function (Blueprint $table) {
            $table->dropIndex('request_participants_no_show_index');
            $table->dropConstrainedForeignId('no_show_by_user_id');
            $table->dropForeign('request_participant_group_quota_foreign');
            $table->dropColumn(['lodging_request_group_quota_id', 'no_show_at']);
        });
    }
};
