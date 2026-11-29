<?php

namespace App\Models;

use App\Enums\OperationAttendanceEventType;
use Database\Factories\OperationAttendanceEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationAttendanceEvent extends Model
{
    /** @use HasFactory<OperationAttendanceEventFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'operation_participant_id',
        'type',
        'occurred_at',
        'recorded_by_user_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => OperationAttendanceEventType::class,
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<OperationParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(OperationParticipant::class, 'operation_participant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
