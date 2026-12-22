<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Inserts a season with two teams enrolled and returns the season_teams ids.
 *
 * @return array{season: int, home: int, away: int}
 */
function createSeasonWithTwoTeams(string $seasonName, string $homeShortName, string $awayShortName): array
{
    $seasonId = DB::table('seasons')->insertGetId(['name' => $seasonName]);

    $enroll = function (string $shortName) use ($seasonId): int {
        $teamId = DB::table('teams')->insertGetId(['name' => $shortName.' FC', 'short_name' => $shortName]);

        return DB::table('season_teams')->insertGetId([
            'season_id' => $seasonId,
            'team_id' => $teamId,
            'base_strength' => 50,
        ]);
    };

    return [
        'season' => $seasonId,
        'home' => $enroll($homeShortName),
        'away' => $enroll($awayShortName),
    ];
}

it('inserts a match whose participants both belong to the match season', function () {
    $season = createSeasonWithTwoTeams('2026/27', 'AAA', 'BBB');

    DB::table('matches')->insert([
        'season_id' => $season['season'],
        'round_number' => 1,
        'home_team_id' => $season['home'],
        'away_team_id' => $season['away'],
    ]);

    $match = DB::table('matches')->where('season_id', $season['season'])->first();

    expect($match)
        ->status->toBe('scheduled')
        ->home_score->toBeNull()
        ->away_score->toBeNull();
});

it('rejects a match with a participant enrolled in another season', function (string $foreignSide) {
    $season = createSeasonWithTwoTeams('2026/27', 'AAA', 'BBB');
    $otherSeason = createSeasonWithTwoTeams('2027/28', 'CCC', 'DDD');

    $participants = [
        'home_team_id' => $season['home'],
        'away_team_id' => $season['away'],
    ];
    $participants[$foreignSide] = $otherSeason['home'];

    expect(fn() => DB::table('matches')->insert([
        'season_id'    => $season['season'],
        'round_number' => 1,
        ...$participants,
    ]))
        ->toThrow(QueryException::class, 'foreign key constraint fails')
        ->and(DB::table('matches')->count())->toBe(0)
    ;
})->with([
    'home participant' => 'home_team_id',
    'away participant' => 'away_team_id',
]);

it('deletes the matches of a season together with the season', function () {
    $season = createSeasonWithTwoTeams('2026/27', 'AAA', 'BBB');
    $untouched = createSeasonWithTwoTeams('2027/28', 'CCC', 'DDD');

    foreach ([$season, $untouched] as $seasonData) {
        DB::table('matches')->insert([
            'season_id' => $seasonData['season'],
            'round_number' => 1,
            'home_team_id' => $seasonData['home'],
            'away_team_id' => $seasonData['away'],
        ]);
    }

    DB::table('seasons')->where('id', $season['season'])->delete();

    expect(DB::table('matches')->pluck('season_id')->all())->toBe([$untouched['season']])
        ->and(DB::table('season_teams')->where('season_id', $season['season'])->exists())->toBeFalse();
});
