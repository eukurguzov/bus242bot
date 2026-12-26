<?php

declare(strict_types=1);

namespace App\Services\FantasyFootball;

use App\Services\FantasyFootball\Data\MatchScore;
use InvalidArgumentException;
use Random\Randomizer;

/**
 * Simulates a match score with Poisson-distributed goals.
 *
 * The expected goals of each side scale with the strength ratio of the two teams,
 * and the home side is multiplied by the home-advantage factor. The random source
 * is injected, so a seeded Randomizer gives reproducible scores.
 */
class MatchSimulator
{
    /**
     * Average goals per team in a match between two equally strong teams.
     */
    public const float BASE_GOALS = 1.35;

    /**
     * Multiplier applied to the home side's expected goals unless a call overrides it.
     */
    public const float HOME_ADVANTAGE = 1.2;

    public function __construct(private readonly Randomizer $randomizer) {}

    /**
     * @throws InvalidArgumentException
     */
    public function simulate(int $homeStrength, int $awayStrength, ?float $homeAdvantage = null): MatchScore
    {
        $expectedGoals = $this->expectedGoals($homeStrength, $awayStrength, $homeAdvantage);

        return new MatchScore(
            $this->poisson($expectedGoals['home']),
            $this->poisson($expectedGoals['away']),
        );
    }

    /**
     * Expected goals (the Poisson rates) for both sides.
     *
     * @return array{home: float, away: float}
     *
     * @throws InvalidArgumentException
     */
    public function expectedGoals(int $homeStrength, int $awayStrength, ?float $homeAdvantage = null): array
    {
        if ($homeStrength <= 0 || $awayStrength <= 0) {
            throw new InvalidArgumentException('Team strength must be positive.');
        }

        $homeAdvantage ??= self::HOME_ADVANTAGE;

        if ($homeAdvantage <= 0) {
            throw new InvalidArgumentException('Home advantage must be positive.');
        }

        $strengthRatio = $homeStrength / $awayStrength;

        return [
            'home' => self::BASE_GOALS * $strengthRatio * $homeAdvantage,
            'away' => self::BASE_GOALS / $strengthRatio,
        ];
    }

    /**
     * Knuth's algorithm: multiply uniform random numbers until the product drops below e^-rate.
     */
    private function poisson(float $rate): int
    {
        $limit = exp(-$rate);
        $product = 1.0;
        $goals = -1;

        do {
            $goals++;
            $product *= $this->randomizer->nextFloat();
        } while ($product > $limit);

        return $goals;
    }
}
