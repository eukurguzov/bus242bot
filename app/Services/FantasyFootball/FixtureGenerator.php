<?php

declare(strict_types=1);

namespace App\Services\FantasyFootball;

use App\Enums\MatchStatus;
use App\Models\FootballMatch;
use App\Models\Season;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Builds a double round-robin schedule with the circle method.
 */
class FixtureGenerator
{
    /**
     * Creates the scheduled matches of a season from its season teams.
     *
     * @return list<FootballMatch>
     *
     * @throws InvalidArgumentException
     */
    public function generate(Season $season): array
    {
        if ($season->matches()->exists()) {
            throw new InvalidArgumentException('The season already has fixtures.');
        }

        $seasonTeamIds = $season->seasonTeams()->orderBy('id')->pluck('id')->all();
        $rounds = $this->schedule($seasonTeamIds);

        return DB::transaction(function () use ($season, $rounds): array {
            $matches = [];

            foreach ($rounds as $roundIndex => $pairings) {
                foreach ($pairings as $pairing) {
                    $matches[] = FootballMatch::query()->create([
                        'season_id' => $season->id,
                        'round_number' => $roundIndex + 1,
                        'home_team_id' => $pairing['home'],
                        'away_team_id' => $pairing['away'],
                        'status' => MatchStatus::Scheduled,
                    ]);
                }
            }

            return $matches;
        });
    }

    /**
     * Returns the rounds of a double round-robin as home/away pairings of the given ids.
     * The second half repeats the first with home and away swapped.
     *
     * @param  list<int>  $teamIds
     * @return list<list<array{home: int, away: int}>>
     *
     * @throws InvalidArgumentException
     */
    public function schedule(array $teamIds): array
    {
        $teamCount = count($teamIds);

        if ($teamCount < 2 || $teamCount % 2 !== 0) {
            throw new InvalidArgumentException('Fixtures need an even number of at least two teams.');
        }

        if (count(array_unique($teamIds)) !== $teamCount) {
            throw new InvalidArgumentException('Team ids must be unique.');
        }

        $firstHalf = $this->singleRoundRobin(array_values($teamIds));

        $secondHalf = array_map(
            fn (array $pairings): array => array_map(
                fn (array $pairing): array => ['home' => $pairing['away'], 'away' => $pairing['home']],
                $pairings,
            ),
            $firstHalf,
        );

        return [...$firstHalf, ...$secondHalf];
    }

    /**
     * The first team stays fixed while the others rotate one step per round.
     * Home and away alternate so no team gets long home or away streaks.
     *
     * @param  list<int>  $teamIds
     * @return list<list<array{home: int, away: int}>>
     */
    private function singleRoundRobin(array $teamIds): array
    {
        $teamCount = count($teamIds);
        $fixedTeam = $teamIds[0];
        $rotating = array_slice($teamIds, 1);
        $rounds = [];

        for ($round = 0; $round < $teamCount - 1; $round++) {
            $lineup = [$fixedTeam, ...$rotating];
            $pairings = [];

            for ($slot = 0; $slot < $teamCount / 2; $slot++) {
                $first = $lineup[$slot];
                $second = $lineup[$teamCount - 1 - $slot];
                $firstIsHome = ($round + $slot) % 2 === 0;

                $pairings[] = $firstIsHome
                    ? ['home' => $first, 'away' => $second]
                    : ['home' => $second, 'away' => $first];
            }

            $rounds[] = $pairings;
            array_unshift($rotating, array_pop($rotating));
        }

        return $rounds;
    }
}
