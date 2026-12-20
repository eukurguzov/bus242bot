<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\BusDepartureService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Calendar used below: 2026-12-21 is a Monday, 2026-12-25 a Friday (holiday),
 * 2026-12-26 a Saturday and 2026-12-27 a Sunday.
 */
class BusDepartureServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedTimetable();
    }

    public function test_it_returns_weekday_departures_in_chronological_order(): void
    {
        $departures = $this->nextDepartures('A', '2026-12-21 06:00');

        $this->assertSame(['07:00', '08:00', '00:30'], $this->formatted($departures));
        $this->assertSame('Gl.kolodvor', $departures->first()['headsign']);
    }

    public function test_it_returns_only_weekend_services_on_a_saturday(): void
    {
        $departures = $this->nextDepartures('A', '2026-12-26 06:00');

        $this->assertSame(['09:00'], $this->formatted($departures));
    }

    public function test_it_returns_nothing_when_no_departures_remain_today(): void
    {
        $departures = $this->nextDepartures('A', '2026-12-26 10:00');

        $this->assertTrue($departures->isEmpty());
    }

    public function test_it_includes_a_departure_at_the_current_minute_but_not_an_earlier_one(): void
    {
        $departures = $this->nextDepartures('A', '2026-12-21 07:00:30');

        $this->assertSame(['07:00', '08:00', '00:30'], $this->formatted($departures));
        $this->assertSame(['08:00', '00:30'], $this->formatted($this->nextDepartures('A', '2026-12-21 07:01')));
    }

    public function test_a_removed_exception_cancels_a_regular_service_on_that_date(): void
    {
        DB::table('service_exceptions')->insert(['service_id' => 'WD', 'date' => '2026-12-28', 'exception_type' => 2]);

        $departures = $this->nextDepartures('A', '2026-12-28 06:00');

        $this->assertTrue($departures->isEmpty());
    }

    public function test_an_added_exception_runs_a_holiday_service_and_cancels_the_weekday_one(): void
    {
        $departures = $this->nextDepartures('A', '2026-12-25 06:00');

        $this->assertSame(['10:00'], $this->formatted($departures));
    }

    public function test_an_added_exception_runs_a_service_outside_its_regular_weekdays(): void
    {
        DB::table('service_exceptions')->insert(['service_id' => 'WE', 'date' => '2026-12-23', 'exception_type' => 1]);

        $departures = $this->nextDepartures('A', '2026-12-23 06:00');

        $this->assertSame(['07:00', '08:00', '09:00', '00:30'], $this->formatted($departures));
    }

    public function test_times_beyond_24_hours_belong_to_the_previous_service_day(): void
    {
        $departures = $this->nextDepartures('A', '2026-12-22 00:10');

        $first = $departures->first();
        $this->assertSame('2026-12-22 00:30', $first['departs_at']->format('Y-m-d H:i'));
        $this->assertSame('t_night', $first['trip_id']);
    }

    public function test_it_uses_the_local_zagreb_date_for_a_utc_input(): void
    {
        $departures = $this->nextDepartures('A', '2026-12-20 23:30', 'UTC');

        $this->assertSame(['07:00', '08:00', '00:30'], $this->formatted($departures));
    }

    public function test_it_returns_nothing_outside_the_calendar_date_range(): void
    {
        $departures = $this->nextDepartures('A', '2028-01-03 06:00');

        $this->assertTrue($departures->isEmpty());
    }

    public function test_it_respects_the_limit(): void
    {
        $departures = app(BusDepartureService::class)
            ->getNextDepartures('A', CarbonImmutable::parse('2026-12-21 06:00', 'Europe/Zagreb'), 2);

        $this->assertSame(['07:00', '08:00'], $this->formatted($departures));
    }

    public function test_it_only_returns_departures_from_the_requested_stop(): void
    {
        $departures = $this->nextDepartures('B', '2026-12-21 06:00');

        $this->assertSame(['07:05', '08:05', '00:35'], $this->formatted($departures));
    }

    public function test_it_ignores_stop_times_without_a_departure_time(): void
    {
        DB::table('stop_times')->where('trip_id', 't_wd2')->where('stop_id', 'A')->update(['departure_time' => null]);

        $departures = $this->nextDepartures('A', '2026-12-21 06:00');

        $this->assertSame(['07:00', '00:30'], $this->formatted($departures));
    }

    /**
     * @return Collection<int, array{trip_id: string, headsign: string|null, departs_at: CarbonImmutable}>
     */
    private function nextDepartures(string $stopId, string $localTime, string $timezone = 'Europe/Zagreb'): Collection
    {
        return app(BusDepartureService::class)
            ->getNextDepartures($stopId, CarbonImmutable::parse($localTime, $timezone));
    }

    /**
     * @param  Collection<int, array{trip_id: string, headsign: string|null, departs_at: CarbonImmutable}>  $departures
     * @return list<string>
     */
    private function formatted(Collection $departures): array
    {
        return $departures->map(fn (array $departure): string => $departure['departs_at']->format('H:i'))->all();
    }

    private function seedTimetable(): void
    {
        DB::table('services')->insert([
            ['service_id' => 'WD', 'monday' => 1, 'tuesday' => 1, 'wednesday' => 1, 'thursday' => 1, 'friday' => 1, 'saturday' => 0, 'sunday' => 0, 'start_date' => '2026-11-01', 'end_date' => '2027-12-31'],
            ['service_id' => 'WE', 'monday' => 0, 'tuesday' => 0, 'wednesday' => 0, 'thursday' => 0, 'friday' => 0, 'saturday' => 1, 'sunday' => 1, 'start_date' => '2026-11-01', 'end_date' => '2027-12-31'],
        ]);

        DB::table('service_exceptions')->insert([
            ['service_id' => 'WD', 'date' => '2026-12-25', 'exception_type' => 2],
            ['service_id' => 'HOL', 'date' => '2026-12-25', 'exception_type' => 1],
        ]);

        DB::table('trips')->insert([
            ['trip_id' => 't_wd1', 'service_id' => 'WD', 'trip_headsign' => 'Gl.kolodvor', 'direction_id' => 1],
            ['trip_id' => 't_wd2', 'service_id' => 'WD', 'trip_headsign' => 'Gl.kolodvor', 'direction_id' => 1],
            ['trip_id' => 't_night', 'service_id' => 'WD', 'trip_headsign' => 'Gl.kolodvor', 'direction_id' => 1],
            ['trip_id' => 't_we', 'service_id' => 'WE', 'trip_headsign' => 'Gl.kolodvor', 'direction_id' => 1],
            ['trip_id' => 't_hol', 'service_id' => 'HOL', 'trip_headsign' => 'Gl.kolodvor', 'direction_id' => 1],
        ]);

        DB::table('stops')->insert([
            ['stop_id' => 'A', 'name' => 'Podbrežje okretište', 'stop_lat' => null, 'stop_lon' => null],
            ['stop_id' => 'B', 'name' => 'Podbrežje', 'stop_lat' => null, 'stop_lon' => null],
        ]);

        $times = [
            't_wd1' => ['07:00:00', '07:05:00'],
            't_wd2' => ['08:00:00', '08:05:00'],
            't_night' => ['24:30:00', '24:35:00'],
            't_we' => ['09:00:00', '09:05:00'],
            't_hol' => ['10:00:00', '10:05:00'],
        ];

        foreach ($times as $tripId => [$timeAtA, $timeAtB]) {
            DB::table('stop_times')->insert([
                ['trip_id' => $tripId, 'stop_id' => 'A', 'arrival_time' => $timeAtA, 'departure_time' => $timeAtA, 'stop_sequence' => 1],
                ['trip_id' => $tripId, 'stop_id' => 'B', 'arrival_time' => $timeAtB, 'departure_time' => $timeAtB, 'stop_sequence' => 2],
            ]);
        }
    }
}
