<?php

use App\Enums\MatchStatus;
use App\Enums\SeasonStatus;
use App\Models\FootballMatch;
use App\Models\Season;
use App\Models\SeasonTeam;
use App\Models\Team;
use Database\Seeders\LeagueSeeder;

it('creates a season in draft status by default', function () {
    $season = Season::query()->create(['name' => '2026/27']);

    expect($season->fresh()->status)->toBe(SeasonStatus::Draft);
});

it('links teams to seasons through season teams', function () {
    $seasonTeam = SeasonTeam::factory()->create(['base_strength' => 80]);

    expect($seasonTeam->season->seasonTeams)->toHaveCount(1)
        ->and($seasonTeam->team->seasonTeams->first()->is($seasonTeam))->toBeTrue()
        ->and($seasonTeam->base_strength)->toBe(80);
});

it('resolves the home and away participants of a match as season teams', function () {
    $match = FootballMatch::factory()->create();

    expect($match->homeTeam)->toBeInstanceOf(SeasonTeam::class)
        ->and($match->awayTeam)->toBeInstanceOf(SeasonTeam::class)
        ->and($match->homeTeam->is($match->awayTeam))->toBeFalse()
        ->and($match->homeTeam->homeMatches->first()->is($match))->toBeTrue()
        ->and($match->awayTeam->awayMatches->first()->is($match))->toBeTrue()
        ->and($match->season->matches->first()->is($match))->toBeTrue()
        ->and($match->status)->toBe(MatchStatus::Scheduled);
});

it('marks a match as played with a score through the factory state', function () {
    $match = FootballMatch::factory()->played(3, 1)->create();

    expect($match->fresh())
        ->status->toBe(MatchStatus::Played)
        ->home_score->toBe(3)
        ->away_score->toBe(1);
});

it('refuses to save a match where a team plays itself', function () {
    $seasonTeam = SeasonTeam::factory()->create();

    expect(fn () => FootballMatch::query()->create([
        'season_id' => $seasonTeam->season_id,
        'round_number' => 1,
        'home_team_id' => $seasonTeam->id,
        'away_team_id' => $seasonTeam->id,
    ]))->toThrow(InvalidArgumentException::class, 'A team cannot play against itself.');

    expect(FootballMatch::query()->count())->toBe(0);
});

it('seeds one draft season with four teams of different strength', function () {
    $this->seed(LeagueSeeder::class);
    $this->seed(LeagueSeeder::class);

    $season = Season::query()->sole();

    expect($season->status)->toBe(SeasonStatus::Draft)
        ->and($season->seasonTeams)->toHaveCount(4)
        ->and($season->seasonTeams->pluck('base_strength')->unique())->toHaveCount(4)
        ->and(Team::query()->count())->toBe(4);
});
