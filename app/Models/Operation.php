<?php

namespace App\Models;

use Database\Factories\OperationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Operation extends Model
{
    /** @use HasFactory<OperationFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'reason',
        'location',
        'planned_start_at',
        'planned_end_at',
        'cancelled_at',
        'cancelled_by_user_id',
        'cancellation_reason',
        'created_by_user_id',
        'is_demo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'planned_start_at' => 'immutable_datetime',
            'planned_end_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'is_demo' => 'boolean',
        ];
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** @param Builder<Operation> $query */
    public function scopeLatestScheduled(Builder $query): Builder
    {
        return $query
            ->orderByDesc('planned_start_at')
            ->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    /** @return HasOne<OperationRequirement, $this> */
    public function requirement(): HasOne
    {
        return $this->hasOne(OperationRequirement::class);
    }

    /** @return HasMany<OperationParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(OperationParticipant::class)->oldest('id');
    }

    /** @return HasOne<OperationLodging, $this> */
    public function lodging(): HasOne
    {
        return $this->hasOne(OperationLodging::class);
    }
}
