<?php

namespace App\Models;

use Database\Factories\OperationAttendanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationAttendance extends Model
{
    /** @use HasFactory<OperationAttendanceFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'operation_participant_id',
        'checked_in_at',
        'checked_in_by_user_id',
        'checked_out_at',
        'checked_out_by_user_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'checked_in_at' => 'immutable_datetime',
            'checked_out_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<OperationParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(OperationParticipant::class, 'operation_participant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by_user_id');
    }
}
