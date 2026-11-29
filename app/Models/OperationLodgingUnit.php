<?php

namespace App\Models;

use App\Enums\VillaType;
use Database\Factories\OperationLodgingUnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OperationLodgingUnit extends Model
{
    /** @use HasFactory<OperationLodgingUnitFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['operation_lodging_id', 'name', 'type', 'capacity', 'location'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => VillaType::class,
            'capacity' => 'integer',
        ];
    }

    /** @return BelongsTo<OperationLodging, $this> */
    public function lodging(): BelongsTo
    {
        return $this->belongsTo(OperationLodging::class, 'operation_lodging_id');
    }

    /** @return HasMany<OperationLodgingAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(OperationLodgingAssignment::class)->oldest('id');
    }
}
