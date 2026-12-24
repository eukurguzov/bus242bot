<?php

namespace App\Models;

use App\Enums\MatchStatus;
use Database\Factories\FootballMatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

/**
 * The class cannot be named Match because `match` is a reserved keyword in PHP 8.
 */
#[Table('matches')]
#[Fillable(['season_id', 'round_number', 'home_team_id', 'away_team_id', 'home_score', 'away_score', 'status'])]
class FootballMatch extends Model
{
    /** @use HasFactory<FootballMatchFactory> */
    use HasFactory;

    /**
     * The attributes that should be set when a match is created without them.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => MatchStatus::Scheduled,
    ];

    /**
     * A team cannot play itself. The database cannot express this rule
     * (see docs/adr/0001), so it is enforced here.
     */
    protected static function booted(): void
    {
        static::saving(function (FootballMatch $match): void {
            if ((int) $match->home_team_id === (int) $match->away_team_id) {
                throw new InvalidArgumentException('A team cannot play against itself.');
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MatchStatus::class,
            'round_number' => 'integer',
            'home_score' => 'integer',
            'away_score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Season, $this>
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /**
     * @return BelongsTo<SeasonTeam, $this>
     */
    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(SeasonTeam::class, 'home_team_id');
    }

    /**
     * @return BelongsTo<SeasonTeam, $this>
     */
    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(SeasonTeam::class, 'away_team_id');
    }
}
