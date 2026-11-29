<?php

namespace App\Models;

use App\Enums\OperationRequirementSource;
use Database\Factories\OperationRequirementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OperationRequirement extends Model
{
    /** @use HasFactory<OperationRequirementFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'operation_id',
        'source',
        'requester_name',
        'required_capacity',
        'registered_by_user_id',
        'registered_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source' => OperationRequirementSource::class,
            'required_capacity' => 'integer',
            'registered_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Operation, $this> */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_user_id');
    }

    /** @return HasMany<OperationGroupQuota, $this> */
    public function groupQuotas(): HasMany
    {
        return $this->hasMany(OperationGroupQuota::class)->oldest('id');
    }

    /** @return HasMany<OperationParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(OperationParticipant::class)->oldest('id');
    }
}
