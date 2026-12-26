<?php

use App\Enums\MatchStatus;
use App\Models\FootballMatch;
use App\Models\Season;
use App\Models\SeasonTeam;
use App\Services\FantasyFootball\FixtureGenerator;

it('schedules six rounds of two matches for four teams', function () {
    $rounds = (new FixtureGenerator)->schedule([1, 2, 3, 4]);

    expect($rounds)->toHaveCount(6)
        ->and($rounds)->each->toHaveCount(2);
});

it('has every team play every other team once at home and once away', function () {
    $teamIds = [1, 2, 3, 4];
    $pairings = collect((new FixtureGenerator)->schedule($teamIds))->flatten(1);

    $expected = collect($teamIds)
        ->crossJoin($teamIds)
        ->reject(fn (array $pair): bool => $pair[0] === $pair[1])
        ->map(fn (array $pair): string => $pair[0].'-'.$pair[1])
        ->sort()->values()->all();

    $actual = $pairings
        ->map(fn (array $pairing): string => $pairing['home'].'-'.$pairing['away'])
        ->sort()->values()->all();

    expect($actual)->toBe($expected);
});

it('has every team play exactly once in each round', function () {
    foreach ((new FixtureGenerator)->schedule([1, 2, 3, 4]) as $pairings) {
        $playing = collect($pairings)->flatMap(fn (array $p): array => [$p['home'], $p['away']])->sort()->values()->all();

        expect($playing)->toBe([1, 2, 3, 4]);
    }
});

it('mirrors the first half in the second half with home and away swapped', function () {
    $rounds = (new FixtureGenerator)->schedule([1, 2, 3, 4]);

    foreach (range(0, 2) as $index) {
        $swapped = array_map(fn (array $p): array => ['home' => $p['away'], 'away' => $p['home']], $rounds[$index]);

        expect($rounds[$index + 3])->toBe($swapped);
    }
});

it('rejects an odd or too small number of teams', function (array $teamIds) {
    (new FixtureGenerator)->schedule($teamIds);
})->with([[[1]], [[1, 2, 3]], [[]]])->throws(InvalidArgumentException::class);

it('persists scheduled matches for a season', function () {
    $season = Season::factory()->create();
    SeasonTeam::factory()->count(4)->create(['season_id' => $season->id]);

    $matches = (new FixtureGenerator)->generate($season);

    expect($matches)->toHaveCount(12)
        ->and($season->matches()->count())->toBe(12)
        ->and($season->matches()->distinct()->pluck('round_number')->sort()->values()->all())->toBe([1, 2, 3, 4, 5, 6])
        ->and($season->matches()->where('status', '!=', MatchStatus::Scheduled)->exists())->toBeFalse();
});

it('refuses to generate fixtures twice for the same season', function () {
    $season = Season::factory()->create();
    SeasonTeam::factory()->count(4)->create(['season_id' => $season->id]);
    $generator = new FixtureGenerator;
    $generator->generate($season);

    $generator->generate($season);
})->throws(InvalidArgumentException::class);

it('does not touch matches of other seasons', function () {
    $other = FootballMatch::factory()->create();
    $season = Season::factory()->create();
    SeasonTeam::factory()->count(4)->create(['season_id' => $season->id]);

    (new FixtureGenerator)->generate($season);

    expect(FootballMatch::query()->count())->toBe(13)
        ->and($other->fresh()->season_id)->not->toBe($season->id);
});
