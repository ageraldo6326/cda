<?php

namespace App\Models;

use Database\Factories\OperationLodgingAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationLodgingAssignment extends Model
{
    /** @use HasFactory<OperationLodgingAssignmentFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['operation_lodging_unit_id', 'operation_participant_id', 'created_by_user_id'];

    /** @return BelongsTo<OperationLodgingUnit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(OperationLodgingUnit::class, 'operation_lodging_unit_id');
    }

    /** @return BelongsTo<OperationParticipant, $this> */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(OperationParticipant::class, 'operation_participant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
