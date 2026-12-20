<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exceptions\GtfsImportException;
use App\Services\GtfsCsvReader;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\TestCase;

class GtfsCsvReaderTest extends TestCase
{
    /**
     * @var list<string>
     */
    private array $files = [];

    #[After]
    protected function deleteFiles(): void
    {
        array_map('unlink', $this->files);
    }

    public function test_it_yields_rows_keyed_by_column_name(): void
    {
        $path = $this->makeCsv("route_id,route_short_name\n242,242\n268,268\n");

        $rows = iterator_to_array((new GtfsCsvReader)->read($path, ['route_id']), false);

        $this->assertSame([
            ['route_id' => '242', 'route_short_name' => '242'],
            ['route_id' => '268', 'route_short_name' => '268'],
        ], $rows);
    }

    public function test_it_strips_the_utf8_bom_from_the_first_column(): void
    {
        $path = $this->makeCsv("\xEF\xBB\xBFroute_id,route_short_name\n242,242\n");

        $rows = iterator_to_array((new GtfsCsvReader)->read($path, ['route_id']), false);

        $this->assertSame('242', $rows[0]['route_id']);
    }

    public function test_it_handles_quoted_fields_with_commas_quotes_and_utf8(): void
    {
        $path = $this->makeCsv("stop_id,stop_name\n\"110_62\",\"Glavni kolodvor, \"\"peron\"\" Črnomerec\"\n");

        $rows = iterator_to_array((new GtfsCsvReader)->read($path, ['stop_id', 'stop_name']), false);

        $this->assertSame('110_62', $rows[0]['stop_id']);
        $this->assertSame('Glavni kolodvor, "peron" Črnomerec', $rows[0]['stop_name']);
    }

    public function test_it_keeps_empty_values_and_skips_blank_lines(): void
    {
        $path = $this->makeCsv("trip_id,trip_headsign,direction_id\n\"a\",,0\n\n\"b\",,1\n");

        $rows = iterator_to_array((new GtfsCsvReader)->read($path, ['trip_id']), false);

        $this->assertCount(2, $rows);
        $this->assertSame('', $rows[0]['trip_headsign']);
    }

    public function test_it_reads_windows_line_endings(): void
    {
        $path = $this->makeCsv("route_id,route_short_name\r\n242,242\r\n");

        $rows = iterator_to_array((new GtfsCsvReader)->read($path, ['route_id']), false);

        $this->assertSame('242', $rows[0]['route_short_name']);
    }

    public function test_it_rejects_a_file_with_missing_required_columns(): void
    {
        $path = $this->makeCsv("route_id\n242\n");

        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('missing required columns: route_short_name');

        iterator_to_array((new GtfsCsvReader)->read($path, ['route_id', 'route_short_name']));
    }

    public function test_it_rejects_a_row_with_the_wrong_number_of_fields(): void
    {
        $path = $this->makeCsv("route_id,route_short_name\n242,242\n268\n");

        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('line 3 has 1 fields, expected 2');

        iterator_to_array((new GtfsCsvReader)->read($path, ['route_id']));
    }

    public function test_it_rejects_an_empty_file(): void
    {
        $path = $this->makeCsv('');

        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('is empty');

        iterator_to_array((new GtfsCsvReader)->read($path, ['route_id']));
    }

    public function test_it_rejects_a_missing_file(): void
    {
        $this->expectException(GtfsImportException::class);
        $this->expectExceptionMessage('Cannot read GTFS file: nope.txt');

        iterator_to_array((new GtfsCsvReader)->read('/nonexistent/nope.txt', ['route_id']));
    }

    private function makeCsv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zet-gtfs-csv-');
        file_put_contents($path, $contents);
        $this->files[] = $path;

        return $path;
    }
}
