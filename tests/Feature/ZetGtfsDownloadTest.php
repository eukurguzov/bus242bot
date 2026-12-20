<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\GtfsImportException;
use App\Services\ZetGtfsImporter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesZipArchives;
use Tests\TestCase;

class ZetGtfsDownloadTest extends TestCase
{
    use CreatesZipArchives;

    private const ARCHIVE_URL = 'https://zet.test/gtfs-scheduled/latest';

    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.zet_gtfs.url' => self::ARCHIVE_URL,
            'services.zet_gtfs.attempts' => 3,
            'services.zet_gtfs.retry_delay_ms' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    public function test_it_downloads_the_archive_from_the_configured_url(): void
    {
        Http::fake([self::ARCHIVE_URL => Http::response($this->makeZipContents())]);

        $path = $this->downloadAndTrack();

        $this->assertFileExists($path);
        Http::assertSent(fn (Request $request): bool => $request->url() === self::ARCHIVE_URL);
        app(ZetGtfsImporter::class)->assertValidArchive($path);
    }

    public function test_it_retries_a_temporary_server_error(): void
    {
        Http::fake([
            self::ARCHIVE_URL => Http::sequence()
                ->push('', 503)
                ->push($this->makeZipContents(), 200),
        ]);

        $path = $this->downloadAndTrack();

        $this->assertFileExists($path);
        Http::assertSentCount(2);
        app(ZetGtfsImporter::class)->assertValidArchive($path);
    }

    public function test_it_gives_up_after_the_configured_number_of_attempts(): void
    {
        Http::fake([self::ARCHIVE_URL => Http::response('', 503)]);
        $filesBefore = $this->countLeftoverTemporaryFiles();

        try {
            app(ZetGtfsImporter::class)->downloadArchive();
            $this->fail('Expected a GtfsImportException.');
        } catch (GtfsImportException $exception) {
            $this->assertStringContainsString('HTTP 503', $exception->getMessage());
        }

        Http::assertSentCount(3);
        $this->assertSame($filesBefore, $this->countLeftoverTemporaryFiles());
    }

    public function test_it_does_not_retry_a_permanent_client_error(): void
    {
        Http::fake([self::ARCHIVE_URL => Http::response('', 404)]);
        $filesBefore = $this->countLeftoverTemporaryFiles();

        try {
            app(ZetGtfsImporter::class)->downloadArchive();
            $this->fail('Expected a GtfsImportException.');
        } catch (GtfsImportException $exception) {
            $this->assertStringContainsString('HTTP 404', $exception->getMessage());
        }

        Http::assertSentCount(1);
        $this->assertSame($filesBefore, $this->countLeftoverTemporaryFiles());
    }

    public function test_it_reports_a_connection_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
        $filesBefore = $this->countLeftoverTemporaryFiles();

        try {
            app(ZetGtfsImporter::class)->downloadArchive();
            $this->fail('Expected a GtfsImportException.');
        } catch (GtfsImportException $exception) {
            $this->assertStringContainsString('Could not connect', $exception->getMessage());
        }

        $this->assertSame($filesBefore, $this->countLeftoverTemporaryFiles());
    }

    public function test_it_rejects_a_file_that_is_not_a_zip_archive(): void
    {
        $path = $this->makeTemporaryFile('<html>Service unavailable</html>');

        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('not a valid ZIP archive');

        app(ZetGtfsImporter::class)->assertValidArchive($path);
    }

    public function test_it_rejects_an_empty_file(): void
    {
        $path = $this->makeTemporaryFile('');

        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('empty');

        app(ZetGtfsImporter::class)->assertValidArchive($path);
    }

    private function downloadAndTrack(): string
    {
        $path = app(ZetGtfsImporter::class)->downloadArchive();
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function makeTemporaryFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zet-gtfs-test-');
        file_put_contents($path, $contents);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function makeZipContents(): string
    {
        $path = $this->createZipFile(['routes.txt' => "route_id,route_short_name\n242,242\n"]);

        return (string) file_get_contents($path);
    }

    private function countLeftoverTemporaryFiles(): int
    {
        return count(glob(sys_get_temp_dir().'/zet-gtfs-??????*') ?: []);
    }
}
