# ADR 0001: Composite foreign keys enforce same-season match participants

- Status: Accepted
- Date: 2026-12-22

## Context

A `matches` row stores `season_id` plus `home_team_id` and `away_team_id`, which point to `season_teams`. With single-column foreign keys, nothing stops a match in season A from referencing a `season_teams` row enrolled in season B. The database would accept it, and only application code would prevent it.

## Decision

- `season_teams` gets `UNIQUE (season_id, id)`. It is logically redundant with the primary key, but MySQL 8.4 requires a unique key as the target of a foreign key (`restrict_fk_on_non_standard_key`).
- `matches` references it twice:
  - `(season_id, home_team_id)` → `season_teams (season_id, id)`
  - `(season_id, away_team_id)` → `season_teams (season_id, id)`
- `matches.season_id` keeps its own foreign key to `seasons`.
- All three foreign keys on `matches` cascade on delete. `RESTRICT` could block a season delete depending on cascade order, and `SET NULL` is impossible because `season_id` is NOT NULL.
- Indexes: the unique `(season_id, home_team_id, away_team_id)` backs the home key and rejects duplicate fixtures. `(season_id, away_team_id)` backs the away key. `(season_id, round_number)` serves round lookups.
- Laravel's `foreignId()->constrained()` is single-column only, so the composite keys use `$table->foreign([...])->references([...])->on(...)`.
- Tests run against MySQL (`laravel_testing`), not SQLite, using Pest and `RefreshDatabase`. See `tests/Feature/Football/SeasonIntegrityTest.php`.

## Consequences

- Positive: a participant from another season is rejected by the database. This is proven by a test that runs against MySQL.
- Cost: one extra unique index on `season_teams`, and slightly more verbose migrations.
- Application code is unchanged, apart from factories and seeders needing a consistent `season_id`.

## Not enforced by the database

- A team playing itself (`home_team_id = away_team_id`). A `CHECK` is likely not usable here: MySQL forbids CHECK constraints on columns used in foreign key referential actions such as `ON DELETE CASCADE`. This is unverified against 8.4. For now it is an application validation rule (not yet implemented).
- A team playing twice in one round.
- Allowed `status` values, score consistency and the range of `round_number`.

## Alternatives considered

- Single-column foreign keys with application-level checks: simpler, but the invariant can be violated by any code path or manual write.
- Dropping `matches.season_id` and deriving it through `season_teams`: this still cannot guarantee that both participants share a season without a composite key.
