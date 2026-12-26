<?php

use App\Services\FantasyFootball\MatchSimulator;
use Random\Engine\Mt19937;
use Random\Randomizer;

function seededSimulator(int $seed): MatchSimulator
{
    return new MatchSimulator(new Randomizer(new Mt19937($seed)));
}

function averageGoals(MatchSimulator $simulator, int $homeStrength, int $awayStrength, float $homeAdvantage, int $matches = 3000): array
{
    $home = 0;
    $away = 0;

    for ($i = 0; $i < $matches; $i++) {
        $score = $simulator->simulate($homeStrength, $awayStrength, $homeAdvantage);
        $home += $score->homeGoals;
        $away += $score->awayGoals;
    }

    return ['home' => $home / $matches, 'away' => $away / $matches];
}

it('returns the same scores for the same seed', function () {
    $first = seededSimulator(42);
    $second = seededSimulator(42);

    foreach (range(1, 20) as $ignored) {
        expect($first->simulate(70, 60, 1.2))->toEqual($second->simulate(70, 60, 1.2));
    }
});

it('returns non-negative whole goals', function () {
    $simulator = seededSimulator(1);

    foreach (range(1, 200) as $ignored) {
        $score = $simulator->simulate(50, 90, 1.2);

        expect($score->homeGoals)->toBeInt()->toBeGreaterThanOrEqual(0)
            ->and($score->awayGoals)->toBeInt()->toBeGreaterThanOrEqual(0);
    }
});

it('gives equal teams equal expected goals without home advantage', function () {
    $expected = seededSimulator(1)->expectedGoals(70, 70, 1.0);

    expect($expected['home'])->toEqualWithDelta(MatchSimulator::BASE_GOALS, 1e-9)
        ->and($expected['away'])->toEqualWithDelta(MatchSimulator::BASE_GOALS, 1e-9);
});

it('expects more goals from the stronger team', function () {
    $expected = seededSimulator(1)->expectedGoals(90, 45, 1.0);

    expect($expected['home'])->toBeGreaterThan($expected['away']);
});

it('raises the expected home goals with the home advantage', function () {
    $simulator = seededSimulator(1);

    expect($simulator->expectedGoals(70, 70, 1.3)['home'])
        ->toBeGreaterThan($simulator->expectedGoals(70, 70, 1.0)['home'])
        ->and($simulator->expectedGoals(70, 70, 1.3)['away'])
        ->toEqualWithDelta($simulator->expectedGoals(70, 70, 1.0)['away'], 1e-9);
});

it('produces average goals close to the expected rates', function () {
    $simulator = seededSimulator(7);
    $expected = $simulator->expectedGoals(80, 60, 1.2);

    $average = averageGoals($simulator, 80, 60, 1.2);

    expect($average['home'])->toEqualWithDelta($expected['home'], 0.15)
        ->and($average['away'])->toEqualWithDelta($expected['away'], 0.15);
});

it('rejects non-positive strengths and home advantage', function (int $home, int $away, float $advantage) {
    seededSimulator(1)->simulate($home, $away, $advantage);
})->with([
    'zero home strength' => [0, 60, 1.2],
    'negative away strength' => [60, -5, 1.2],
    'zero home advantage' => [60, 60, 0.0],
])->throws(InvalidArgumentException::class);

it('uses the default home advantage unless it is overridden', function () {
    $simulator = seededSimulator(1);

    expect($simulator->expectedGoals(70, 70)['home'])
        ->toEqualWithDelta(MatchSimulator::BASE_GOALS * MatchSimulator::HOME_ADVANTAGE, 1e-9)
        ->and($simulator->expectedGoals(70, 70, 1.5)['home'])
        ->toEqualWithDelta(MatchSimulator::BASE_GOALS * 1.5, 1e-9);
});
