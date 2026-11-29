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
        if (! $this->hasMilitaryVerificationColumns()) {
            Schema::table('lodging_request_participants', function (Blueprint $table) {
                $table->dateTime('military_verified_at')->nullable()->after('no_show_by_user_id');
                $table->foreignId('military_verified_by_user_id')
                    ->nullable()
                    ->after('military_verified_at');
            });
        }

        Schema::table('lodging_request_participants', function (Blueprint $table) {
            $table->foreign('military_verified_by_user_id', 'request_participant_military_verifier_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->index('military_verified_at', 'request_participants_military_verified_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lodging_request_participants', function (Blueprint $table) {
            $table->dropIndex('request_participants_military_verified_index');
            $table->dropForeign('request_participant_military_verifier_foreign');
            $table->dropColumn(['military_verified_at', 'military_verified_by_user_id']);
        });
    }

    private function hasMilitaryVerificationColumns(): bool
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return Schema::hasColumn('lodging_request_participants', 'military_verified_at');
        }

        $result = DB::selectOne(
            'select count(*) as aggregate from information_schema.columns where table_schema = ? and table_name = ? and column_name in (?, ?)',
            [
                DB::connection()->getDatabaseName(),
                'lodging_request_participants',
                'military_verified_at',
                'military_verified_by_user_id',
            ],
        );

        return (int) $result->aggregate === 2;
    }
};
