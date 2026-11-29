<?php

namespace App\Models;

use Database\Factories\GroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Group extends Model
{
    /** @use HasFactory<GroupFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = ['name', 'is_demo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_demo' => 'boolean'];
    }

    /** @return HasMany<Member, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    /** @return HasMany<GroupMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(GroupMembership::class)->latest('starts_on')->latest('id');
    }

    /** @return HasMany<OperationGroupQuota, $this> */
    public function operationGroupQuotas(): HasMany
    {
        return $this->hasMany(OperationGroupQuota::class);
    }

    /** @return HasMany<OperationParticipant, $this> */
    public function operationParticipants(): HasMany
    {
        return $this->hasMany(OperationParticipant::class);
    }
}
