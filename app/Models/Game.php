<?php

namespace App\Models;

use App\Enums\MatchStatus;
use Carbon\CarbonImmutable;
use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A persistent game room listed in the lobby while active.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property bool $is_active
 * @property int $turn_seconds
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'slug', 'is_active', 'turn_seconds'])]
class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'turn_seconds' => 'integer',
        ];
    }

    /** @return HasMany<GameMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(GameMatch::class);
    }

    /**
     * The match that is not finished yet (waiting or in progress), if any.
     *
     * @return HasOne<GameMatch, $this>
     */
    public function openMatch(): HasOne
    {
        return $this->hasOne(GameMatch::class)->where('status', '!=', MatchStatus::Finished->value);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Only active games resolve from URLs; inactive ones are 404. */
    public function resolveRouteBinding($value, $field = null): ?self
    {
        return self::query()->active()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
