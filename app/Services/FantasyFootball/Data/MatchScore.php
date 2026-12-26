<?php

declare(strict_types=1);

namespace App\Services\FantasyFootball\Data;

final readonly class MatchScore
{
    public function __construct(
        public int $homeGoals,
        public int $awayGoals,
    ) {}
}
