<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\GtfsImportException;
use App\Services\ZetGtfsImporter;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesZipArchives;
use Tests\TestCase;

class ZetGtfsExtractionTest extends TestCase
{
    use CreatesZipArchives;

    private const REQUIRED_FILES = [
        'routes.txt',
        'trips.txt',
        'stops.txt',
        'stop_times.txt',
        'calendar.txt',
        'calendar_dates.txt',
    ];

    /**
     * @var list<string>
     */
    private array $extractedDirectories = [];

    #[After]
    protected function deleteExtractedDirectories(): void
    {
        foreach ($this->extractedDirectories as $directory) {
            File::deleteDirectory($directory);
        }
    }

    public function test_it_extracts_only_the_required_files_unchanged(): void
    {
        $bomContents = "\xEF\xBB\xBFroute_id,route_short_name\n242,\"242\"\n";
        $archive = $this->createZipFile([
            ...$this->requiredEntries(),
            'routes.txt' => $bomContents,
            'shapes.txt' => 'shape_id',
        ]);

        $directory = $this->extract($archive);

        foreach (self::REQUIRED_FILES as $fileName) {
            $this->assertFileExists("{$directory}/{$fileName}");
        }
        $this->assertFileDoesNotExist("{$directory}/shapes.txt");
        $this->assertSame($bomContents, file_get_contents("{$directory}/routes.txt"));
    }

    public function test_it_extracts_into_a_new_private_directory_each_time(): void
    {
        $archive = $this->createZipFile($this->requiredEntries());

        $first = $this->extract($archive);
        $second = $this->extract($archive);

        $this->assertNotSame($first, $second);
        $this->assertSame('0700', substr(sprintf('%o', fileperms($first)), -4));
    }

    public function test_it_reports_every_missing_required_file(): void
    {
        $entries = $this->requiredEntries();
        unset($entries['stops.txt'], $entries['calendar.txt']);
        $archive = $this->createZipFile($entries);
        $directoriesBefore = $this->countTemporaryDirectories();

        try {
            app(ZetGtfsImporter::class)->extractArchive($archive);
            $this->fail('Expected a GtfsImportException.');
        } catch (GtfsImportException $exception) {
            $this->assertStringContainsString('stops.txt, calendar.txt', $exception->getMessage());
        }

        $this->assertSame($directoriesBefore, $this->countTemporaryDirectories());
    }

    public function test_it_does_not_accept_required_files_inside_a_subfolder(): void
    {
        $archive = $this->createZipFile([
            'gtfs/routes.txt' => 'route_id',
            'gtfs/trips.txt' => 'trip_id',
        ]);

        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('missing required files');

        app(ZetGtfsImporter::class)->extractArchive($archive);
    }

    #[DataProvider('unsafeEntryNames')]
    public function test_it_rejects_an_archive_with_an_unsafe_entry_name(string $unsafeName): void
    {
        $archive = $this->createZipFile([...$this->requiredEntries(), $unsafeName => 'malicious']);
        $directoriesBefore = $this->countTemporaryDirectories();

        try {
            app(ZetGtfsImporter::class)->extractArchive($archive);
            $this->fail('Expected a GtfsImportException.');
        } catch (GtfsImportException $exception) {
            $this->assertStringContainsString('unsafe file path', $exception->getMessage());
        }

        $this->assertFileDoesNotExist(sys_get_temp_dir().'/evil.txt');
        $this->assertSame($directoriesBefore, $this->countTemporaryDirectories());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeEntryNames(): array
    {
        return [
            'parent directory' => ['../evil.txt'],
            'nested parent directory' => ['gtfs/../../evil.txt'],
            'absolute path' => ['/tmp/evil.txt'],
            'windows drive' => ['C:/evil.txt'],
            'backslash separator' => ['..\\evil.txt'],
        ];
    }

    public function test_it_rejects_an_archive_that_unpacks_beyond_the_size_limit(): void
    {
        config(['services.zet_gtfs.max_uncompressed_bytes' => 10]);
        $archive = $this->createZipFile($this->requiredEntries());
        $directoriesBefore = $this->countTemporaryDirectories();

        try {
            app(ZetGtfsImporter::class)->extractArchive($archive);
            $this->fail('Expected a GtfsImportException.');
        } catch (GtfsImportException $exception) {
            $this->assertStringContainsString('larger than the allowed', $exception->getMessage());
        }

        $this->assertSame($directoriesBefore, $this->countTemporaryDirectories());
    }

    private function extract(string $archive): string
    {
        $directory = app(ZetGtfsImporter::class)->extractArchive($archive);
        $this->extractedDirectories[] = $directory;

        return $directory;
    }

    /**
     * @return array<string, string>
     */
    private function requiredEntries(): array
    {
        return array_fill_keys(self::REQUIRED_FILES, "header\nvalue\n");
    }

    private function countTemporaryDirectories(): int
    {
        return count(glob(sys_get_temp_dir().'/zet-gtfs-*', GLOB_ONLYDIR) ?: []);
    }
}
