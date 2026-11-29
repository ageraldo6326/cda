<?php

namespace App\Models;

use Database\Factories\OperationParticipantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OperationParticipant extends Model
{
    /** @use HasFactory<OperationParticipantFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'operation_id',
        'operation_requirement_id',
        'member_id',
        'group_id',
        'requires_lodging',
        'no_show_at',
        'no_show_by_user_id',
        'registered_by_user_id',
        'registered_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'requires_lodging' => 'boolean',
            'no_show_at' => 'immutable_datetime',
            'registered_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Operation, $this> */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /** @return BelongsTo<OperationRequirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(OperationRequirement::class, 'operation_requirement_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function noShowBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'no_show_by_user_id');
    }

    /** @return HasMany<OperationAttendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(OperationAttendance::class)->oldest('checked_in_at');
    }

    /** @return HasOne<OperationAttendance, $this> */
    public function openAttendance(): HasOne
    {
        return $this->hasOne(OperationAttendance::class)->whereNull('checked_out_at');
    }

    /** @return HasMany<OperationAttendanceEvent, $this> */
    public function attendanceEvents(): HasMany
    {
        return $this->hasMany(OperationAttendanceEvent::class)->oldest('occurred_at');
    }

    /** @return HasOne<OperationLodgingAssignment, $this> */
    public function lodgingAssignment(): HasOne
    {
        return $this->hasOne(OperationLodgingAssignment::class);
    }
}
