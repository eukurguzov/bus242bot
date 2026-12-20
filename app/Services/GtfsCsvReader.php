<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\GtfsImportException;
use Generator;
use SplFileObject;

class GtfsCsvReader
{
    /**
     * Yields each CSV row as a column => value array, one row at a time.
     *
     * @param  list<string>  $requiredColumns
     * @return Generator<int, array<string, string>>
     *
     * @throws GtfsImportException
     */
    public function read(string $path, array $requiredColumns): Generator
    {
        if (! is_readable($path)) {
            throw new GtfsImportException('Cannot read GTFS file: '.basename($path));
        }

        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::READ_AHEAD | SplFileObject::SKIP_EMPTY | SplFileObject::DROP_NEW_LINE);
        $file->setCsvControl(',', '"', '');

        $header = null;

        foreach ($file as $row) {
            if ($header === null) {
                $header = $this->parseHeader($row, $requiredColumns, basename($path));

                continue;
            }

            if (count($row) !== count($header)) {
                throw new GtfsImportException(sprintf(
                    '%s line %d has %d fields, expected %d.',
                    basename($path),
                    $file->key() + 1,
                    count($row),
                    count($header),
                ));
            }

            yield array_combine($header, $row);
        }

        if ($header === null) {
            throw new GtfsImportException(basename($path).' is empty.');
        }
    }

    /**
     * @param  array<int, string|null>  $row
     * @param  list<string>  $requiredColumns
     * @return list<string>
     */
    private function parseHeader(array $row, array $requiredColumns, string $fileName): array
    {
        $header = array_map(fn (?string $column): string => trim((string) $column), $row);
        $header[0] = ltrim($header[0], "\xEF\xBB\xBF");

        $missingColumns = array_diff($requiredColumns, $header);

        if ($missingColumns !== []) {
            throw new GtfsImportException("{$fileName} is missing required columns: ".implode(', ', $missingColumns).'.');
        }

        return $header;
    }
}
