<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\BuildsGtfsFeed;
use Tests\Concerns\CreatesZipArchives;
use Tests\TestCase;

class ImportZetGtfsCommandTest extends TestCase
{
    use BuildsGtfsFeed;
    use CreatesZipArchives;
    use RefreshDatabase;

    private const ARCHIVE_URL = 'https://zet.test/gtfs-scheduled/latest';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zet_gtfs.url' => self::ARCHIVE_URL,
            'services.zet_gtfs.retry_delay_ms' => 0,
        ]);
    }

    public function test_it_downloads_and_imports_the_feed(): void
    {
        $archive = $this->createZipFile($this->gtfsFeedEntries());
        Http::fake([self::ARCHIVE_URL => Http::response(file_get_contents($archive))]);

        $this->artisan('zet:import-gtfs')
            ->expectsOutputToContain('Import completed.')
            ->assertSuccessful();

        $this->assertSame(2, DB::table('trips')->count());
        $this->assertSame(4, DB::table('stop_times')->count());
    }

    public function test_it_keeps_the_previous_timetable_when_the_download_fails(): void
    {
        $archive = $this->createZipFile($this->gtfsFeedEntries());
        Http::fake([self::ARCHIVE_URL => Http::sequence()
            ->push(file_get_contents($archive))
            ->whenEmpty(Http::response('', 404)),
        ]);
        $this->artisan('zet:import-gtfs')->assertSuccessful();

        $this->artisan('zet:import-gtfs')
            ->expectsOutputToContain('HTTP 404')
            ->assertFailed();

        $this->assertSame(2, DB::table('trips')->count());
    }

    public function test_it_fails_with_a_clear_message_when_the_archive_is_invalid(): void
    {
        Http::fake([self::ARCHIVE_URL => Http::response('<html>maintenance</html>')]);

        $this->artisan('zet:import-gtfs')
            ->expectsOutputToContain('not a valid ZIP archive')
            ->assertFailed();

        $this->assertSame(0, DB::table('trips')->count());
    }

    public function test_it_removes_its_temporary_files(): void
    {
        $archive = $this->createZipFile($this->gtfsFeedEntries());
        Http::fake([self::ARCHIVE_URL => Http::response(file_get_contents($archive))]);
        $before = glob(sys_get_temp_dir().'/zet-gtfs-??????*') ?: [];

        $this->artisan('zet:import-gtfs')->assertSuccessful();

        $this->assertSame(count($before), count(glob(sys_get_temp_dir().'/zet-gtfs-??????*') ?: []));
    }
}
