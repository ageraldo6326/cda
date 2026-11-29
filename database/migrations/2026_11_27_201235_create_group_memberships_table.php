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
        Schema::create('group_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->restrictOnDelete();
            $table->foreignId('guest_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['group_id', 'starts_on', 'ends_on'], 'group_memberships_group_period_index');
            $table->index(['guest_id', 'starts_on', 'ends_on'], 'group_memberships_guest_period_index');
        });

        DB::table('guests')
            ->select(['id', 'group_id', 'created_at'])
            ->orderBy('id')
            ->chunkById(200, function ($guests): void {
                $now = now();
                $rows = $guests->map(fn ($guest): array => [
                    'group_id' => $guest->group_id,
                    'guest_id' => $guest->id,
                    'starts_on' => $guest->created_at === null ? '1970-01-01' : substr((string) $guest->created_at, 0, 10),
                    'ends_on' => null,
                    'created_by_user_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                DB::table('group_memberships')->insert($rows);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('group_memberships');
    }
};
