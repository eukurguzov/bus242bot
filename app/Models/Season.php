<?php

namespace App\Models;

use App\Enums\SeasonStatus;
use Database\Factories\SeasonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'status'])]
class Season extends Model
{
    /** @use HasFactory<SeasonFactory> */
    use HasFactory;

    /**
     * The attributes that should be set when a season is created without them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => SeasonStatus::Draft,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SeasonStatus::class,
        ];
    }

    /**
     * @return HasMany<SeasonTeam, $this>
     */
    public function seasonTeams(): HasMany
    {
        return $this->hasMany(SeasonTeam::class);
    }

    /**
     * @return HasMany<FootballMatch, $this>
     */
    public function matches(): HasMany
    {
        return $this->hasMany(FootballMatch::class);
    }
}
