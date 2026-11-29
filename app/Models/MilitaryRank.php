<?php

namespace App\Models;

use Database\Factories\MilitaryRankFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MilitaryRank extends Model
{
    /** @use HasFactory<MilitaryRankFactory> */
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
}
