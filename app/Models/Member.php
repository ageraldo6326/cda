<?php

namespace App\Models;

use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Member extends Model
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'full_name',
        'identification_number',
        'phone',
        'military_rank_id',
        'group_id',
        'user_id',
        'is_demo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_demo' => 'boolean'];
    }

    public static function normalizeIdentification(string $identificationNumber): string
    {
        return Str::of($identificationNumber)
            ->replace([' ', '-'], '')
            ->trim()
            ->toString();
    }

    public function setIdentificationNumberAttribute(string $identificationNumber): void
    {
        $this->attributes['identification_number'] = self::normalizeIdentification($identificationNumber);
    }

    /** @return BelongsTo<MilitaryRank, $this> */
    public function militaryRank(): BelongsTo
    {
        return $this->belongsTo(MilitaryRank::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<OperationParticipant, $this> */
    public function operationParticipants(): HasMany
    {
        return $this->hasMany(OperationParticipant::class);
    }

    /** @return HasMany<GroupMembership, $this> */
    public function groupMemberships(): HasMany
    {
        return $this->hasMany(GroupMembership::class)->latest('starts_on')->latest('id');
    }
}
