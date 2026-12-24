<?php

namespace Database\Seeders;

use App\Models\Season;
use App\Models\Team;
use Illuminate\Database\Seeder;

class LeagueSeeder extends Seeder
{
    /**
     * Seed a draft season with four teams of different strength.
     */
    public function run(): void
    {
        $season = Season::query()->firstOrCreate(['name' => '2026/27']);

        $teams = [
            ['name' => 'Manchester City', 'short_name' => 'MCI', 'base_strength' => 90],
            ['name' => 'Liverpool', 'short_name' => 'LIV', 'base_strength' => 85],
            ['name' => 'Chelsea', 'short_name' => 'CHE', 'base_strength' => 75],
            ['name' => 'Everton', 'short_name' => 'EVE', 'base_strength' => 60],
        ];

        foreach ($teams as $data) {
            $team = Team::query()->firstOrCreate(
                ['short_name' => $data['short_name']],
                ['name' => $data['name']],
            );

            $season->seasonTeams()->firstOrCreate(
                ['team_id' => $team->id],
                ['base_strength' => $data['base_strength']],
            );
        }
    }
}
