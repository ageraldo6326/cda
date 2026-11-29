<?php

namespace App\Models;

use Database\Factories\OperationGroupQuotaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OperationGroupQuota extends Model
{
    /** @use HasFactory<OperationGroupQuotaFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'operation_requirement_id',
        'group_id',
        'required_capacity',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['required_capacity' => 'integer'];
    }

    /** @return BelongsTo<OperationRequirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(OperationRequirement::class, 'operation_requirement_id');
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }
}
