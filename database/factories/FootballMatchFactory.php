<?php

namespace Database\Factories;

use App\Enums\MatchStatus;
use App\Models\FootballMatch;
use App\Models\Season;
use App\Models\SeasonTeam;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FootballMatch>
 */
class FootballMatchFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * Both participants are enrolled in the match's own season, which the
     * composite foreign keys require.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'season_id' => Season::factory(),
            'round_number' => 1,
            'home_team_id' => fn (array $attributes) => SeasonTeam::factory()->create(['season_id' => $attributes['season_id']])->id,
            'away_team_id' => fn (array $attributes) => SeasonTeam::factory()->create(['season_id' => $attributes['season_id']])->id,
            'home_score' => null,
            'away_score' => null,
            'status' => MatchStatus::Scheduled,
        ];
    }

    /**
     * Indicate that the match has been played with the given score.
     */
    public function played(int $homeScore, int $awayScore): static
    {
        return $this->state(fn () => [
            'home_score' => $homeScore,
            'away_score' => $awayScore,
            'status' => MatchStatus::Played,
        ]);
    }
}
