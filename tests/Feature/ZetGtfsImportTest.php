<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\GtfsImportException;
use App\Services\ZetGtfsImporter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\After;
use Tests\Concerns\BuildsGtfsFeed;
use Tests\TestCase;

class ZetGtfsImportTest extends TestCase
{
    use BuildsGtfsFeed;
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $directories = [];

    #[After]
    protected function deleteDirectories(): void
    {
        foreach ($this->directories as $directory) {
            File::deleteDirectory($directory);
        }
    }

    public function test_it_imports_only_route_242_trips_and_the_stops_they_use(): void
    {
        $counts = $this->import($this->gtfsFeedEntries());

        $this->assertSame(['t1', 't2'], DB::table('trips')->orderBy('trip_id')->pluck('trip_id')->all());
        $this->assertSame(['A', 'B'], DB::table('stops')->orderBy('stop_id')->pluck('stop_id')->all());
        $this->assertSame(4, DB::table('stop_times')->count());
        $this->assertSame(
            ['trips' => 2, 'stops' => 2, 'stop_times' => 4, 'services' => 1, 'service_exceptions' => 2],
            $counts,
        );
    }

    public function test_it_preserves_gtfs_times_beyond_24_hours_and_missing_times(): void
    {
        $this->import($this->gtfsFeedEntries());

        $this->assertSame('24:30:00', DB::table('stop_times')->where('trip_id', 't2')->where('stop_sequence', 1)->value('departure_time'));
        $this->assertNull(DB::table('stop_times')->where('trip_id', 't2')->where('stop_sequence', 2)->value('departure_time'));
    }

    public function test_it_stores_missing_optional_values_as_null(): void
    {
        $this->import($this->gtfsFeedEntries());

        $trip = DB::table('trips')->where('trip_id', 't2')->first();
        $stop = DB::table('stops')->where('stop_id', 'B')->first();

        $this->assertNull($trip->trip_headsign);
        $this->assertNull($trip->direction_id);
        $this->assertNull($stop->stop_lat);
        $this->assertSame('Podbrežje okretište', DB::table('stops')->where('stop_id', 'A')->value('name'));
    }

    public function test_it_imports_calendars_and_exceptions_only_for_used_services(): void
    {
        $this->import($this->gtfsFeedEntries());

        $service = DB::table('services')->where('service_id', 'WD')->first();

        $this->assertSame(['WD'], DB::table('services')->pluck('service_id')->all());
        $this->assertEquals(1, $service->monday);
        $this->assertEquals(0, $service->saturday);
        $this->assertSame('2026-11-01', $service->start_date);
        $this->assertEquals(2, DB::table('service_exceptions')->where('service_id', 'WD')->value('exception_type'));
        $this->assertEquals(1, DB::table('service_exceptions')->where('service_id', 'NIGHT')->value('exception_type'));
        $this->assertSame(0, DB::table('service_exceptions')->where('service_id', 'WE')->count());
    }

    public function test_it_can_run_repeatedly_without_duplicating_data(): void
    {
        $this->import($this->gtfsFeedEntries());
        $counts = $this->import($this->gtfsFeedEntries());

        $this->assertSame(2, $counts['trips']);
        $this->assertSame(2, DB::table('trips')->count());
        $this->assertSame(4, DB::table('stop_times')->count());
    }

    public function test_it_fails_when_route_242_is_missing(): void
    {
        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('Route 242 was not found');

        $this->import($this->gtfsFeedEntries(['routes.txt' => "route_id,route_short_name\n\"268\",\"268\"\n"]));
    }

    public function test_it_fails_when_a_trip_uses_an_unknown_service(): void
    {
        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('services missing from the calendar: GHOST');

        $this->import($this->gtfsFeedEntries([
            'trips.txt' => "route_id,service_id,trip_id\n\"242\",\"GHOST\",\"t1\"\n",
            'stop_times.txt' => "trip_id,arrival_time,departure_time,stop_id,stop_sequence\n\"t1\",\"07:00:00\",\"07:00:00\",\"A\",1\n",
        ]));
    }

    public function test_it_fails_when_stop_times_reference_an_unknown_stop(): void
    {
        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('missing from stops.txt: Z');

        $this->import($this->gtfsFeedEntries([
            'stop_times.txt' => "trip_id,arrival_time,departure_time,stop_id,stop_sequence\n\"t1\",\"07:00:00\",\"07:00:00\",\"Z\",1\n",
        ]));
    }

    public function test_it_rejects_malformed_times_and_dates(): void
    {
        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('Invalid GTFS time: 7am');

        $this->import($this->gtfsFeedEntries([
            'stop_times.txt' => "trip_id,arrival_time,departure_time,stop_id,stop_sequence\n\"t1\",\"7am\",\"7am\",\"A\",1\n",
        ]));
    }

    public function test_a_failed_validation_keeps_the_previous_timetable(): void
    {
        $this->import($this->gtfsFeedEntries());

        try {
            $this->import($this->gtfsFeedEntries(['routes.txt' => "route_id,route_short_name\n\"268\",\"268\"\n"]));
            $this->fail('Expected a GtfsImportException.');
        } catch (GtfsImportException) {
            $this->assertSame(2, DB::table('trips')->count());
            $this->assertSame(4, DB::table('stop_times')->count());
        }
    }

    public function test_a_database_failure_during_insert_rolls_back_to_the_previous_timetable(): void
    {
        $this->import($this->gtfsFeedEntries());

        $duplicateSequence = "trip_id,arrival_time,departure_time,stop_id,stop_sequence\n"
            ."\"t1\",\"07:00:00\",\"07:00:00\",\"A\",1\n"
            ."\"t1\",\"07:05:00\",\"07:05:00\",\"B\",1\n";

        try {
            $this->import($this->gtfsFeedEntries(['stop_times.txt' => $duplicateSequence]));
            $this->fail('Expected a QueryException.');
        } catch (QueryException) {
            $this->assertSame(['t1', 't2'], DB::table('trips')->orderBy('trip_id')->pluck('trip_id')->all());
            $this->assertSame(4, DB::table('stop_times')->count());
        }
    }

    /**
     * @param  array<string, string>  $files  file name => contents
     * @return array{trips: int, stops: int, stop_times: int, services: int, service_exceptions: int}
     */
    private function import(array $files): array
    {
        $directory = sys_get_temp_dir().'/zet-gtfs-test-feed-'.uniqid();
        mkdir($directory);
        $this->directories[] = $directory;

        foreach ($files as $name => $contents) {
            file_put_contents("{$directory}/{$name}", $contents);
        }

        return app(ZetGtfsImporter::class)->import($directory);
    }
}
