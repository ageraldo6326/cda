<?php

namespace App\Models;

use Database\Factories\OperationLodgingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OperationLodging extends Model
{
    /** @use HasFactory<OperationLodgingFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['operation_id', 'name', 'address', 'created_by_user_id'];

    /** @return BelongsTo<Operation, $this> */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<OperationLodgingUnit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(OperationLodgingUnit::class)->orderBy('name')->orderBy('id');
    }
}
