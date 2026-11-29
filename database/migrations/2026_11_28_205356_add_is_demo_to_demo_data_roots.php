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
        Schema::table('groups', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false)->after('name')->index();
        });

        Schema::table('military_ranks', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false)->after('name')->index();
        });

        Schema::table('members', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false)->after('user_id')->index();
        });

        Schema::table('operations', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false)->after('created_by_user_id')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('operations', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });

        Schema::table('military_ranks', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });

        Schema::table('groups', function (Blueprint $table) {
            $table->dropColumn('is_demo');
        });
    }
};
