<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\GtfsImportException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

class ZetGtfsImporter
{
    private const REQUIRED_FILES = [
        'routes.txt',
        'trips.txt',
        'stops.txt',
        'stop_times.txt',
        'calendar.txt',
        'calendar_dates.txt',
    ];

    private const ROUTE_SHORT_NAME = '242';

    private const INSERT_CHUNK_SIZE = 1000;

    private const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    public function __construct(private GtfsCsvReader $csvReader) {}

    /**
     * Streams the GTFS archive into a temporary file and returns its path.
     * The caller is responsible for deleting the file.
     *
     * @throws GtfsImportException
     */
    public function downloadArchive(): string
    {
        $archivePath = tempnam(sys_get_temp_dir(), 'zet-gtfs-');

        if ($archivePath === false) {
            throw new GtfsImportException('Could not create a temporary file for the GTFS archive.');
        }

        try {
            $response = Http::connectTimeout((int) config('services.zet_gtfs.connect_timeout'))
                ->timeout((int) config('services.zet_gtfs.timeout'))
                ->retry(
                    (int) config('services.zet_gtfs.attempts'),
                    (int) config('services.zet_gtfs.retry_delay_ms'),
                    fn (Throwable $exception): bool => $this->isTemporaryFailure($exception),
                    throw: false,
                )
                ->sink($archivePath)
                ->get((string) config('services.zet_gtfs.url'));
        } catch (ConnectionException $exception) {
            @unlink($archivePath);

            throw new GtfsImportException('Could not connect to the ZET GTFS server: '.$exception->getMessage(), previous: $exception);
        }

        if ($response->failed()) {
            @unlink($archivePath);

            throw new GtfsImportException("The ZET GTFS server responded with HTTP {$response->status()}.");
        }

        return $archivePath;
    }

    /**
     * @throws GtfsImportException
     */
    public function assertValidArchive(string $archivePath): void
    {
        if (! is_file($archivePath) || filesize($archivePath) === 0) {
            throw new GtfsImportException('The downloaded GTFS archive is empty.');
        }

        $zip = new ZipArchive;
        $result = $zip->open($archivePath, ZipArchive::CHECKCONS);

        if ($result !== true) {
            throw new GtfsImportException("The downloaded file is not a valid ZIP archive (error code {$result}).");
        }

        $isEmpty = $zip->numFiles === 0;
        $zip->close();

        if ($isEmpty) {
            throw new GtfsImportException('The GTFS archive contains no files.');
        }
    }

    /**
     * Extracts only the required GTFS files into a new temporary directory and returns its path.
     * The caller is responsible for deleting the directory.
     *
     * @throws GtfsImportException
     */
    public function extractArchive(string $archivePath): string
    {
        $zip = new ZipArchive;

        if ($zip->open($archivePath, ZipArchive::CHECKCONS) !== true) {
            throw new GtfsImportException('The GTFS archive could not be opened for extraction.');
        }

        try {
            $this->assertSafeEntryNames($zip);
            $fileSizes = $this->findRequiredFileSizes($zip);
            $this->assertWithinSizeLimit($fileSizes);

            return $this->extractRequiredFiles($zip, $fileSizes);
        } finally {
            $zip->close();
        }
    }

    private function assertSafeEntryNames(ZipArchive $zip): void
    {
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = $zip->getNameIndex($index);

            if ($name === false || $this->isUnsafeEntryName($name)) {
                throw new GtfsImportException('The GTFS archive contains an unsafe file path and was rejected.');
            }
        }
    }

    private function isUnsafeEntryName(string $name): bool
    {
        return str_contains($name, "\0")
            || str_contains($name, '\\')
            || str_starts_with($name, '/')
            || preg_match('/^[A-Za-z]:/', $name) === 1
            || in_array('..', explode('/', $name), true);
    }

    /**
     * @return array<string, int>
     */
    private function findRequiredFileSizes(ZipArchive $zip): array
    {
        $fileSizes = [];
        $missingFiles = [];

        foreach (self::REQUIRED_FILES as $fileName) {
            $stat = $zip->statName($fileName);

            if ($stat === false) {
                $missingFiles[] = $fileName;

                continue;
            }

            $fileSizes[$fileName] = $stat['size'];
        }

        if ($missingFiles !== []) {
            throw new GtfsImportException('The GTFS archive is missing required files: '.implode(', ', $missingFiles).'.');
        }

        return $fileSizes;
    }

    /**
     * @param  array<string, int>  $fileSizes
     */
    private function assertWithinSizeLimit(array $fileSizes): void
    {
        if (array_sum($fileSizes) > (int) config('services.zet_gtfs.max_uncompressed_bytes')) {
            throw new GtfsImportException('The GTFS archive is larger than the allowed unpacked size.');
        }
    }

    /**
     * @param  array<string, int>  $fileSizes
     */
    private function extractRequiredFiles(ZipArchive $zip, array $fileSizes): string
    {
        $directory = sys_get_temp_dir().'/zet-gtfs-'.Str::uuid();

        if (! mkdir($directory, 0700)) {
            throw new GtfsImportException('Could not create a temporary directory for the GTFS files.');
        }

        try {
            foreach ($fileSizes as $fileName => $expectedSize) {
                $this->extractFile($zip, $fileName, $directory.'/'.$fileName, $expectedSize);
            }
        } catch (GtfsImportException $exception) {
            File::deleteDirectory($directory);

            throw $exception;
        }

        return $directory;
    }

    private function extractFile(ZipArchive $zip, string $fileName, string $targetPath, int $expectedSize): void
    {
        $source = $zip->getStream($fileName);
        $target = fopen($targetPath, 'wb');

        if ($source === false || $target === false) {
            throw new GtfsImportException("Could not extract {$fileName} from the GTFS archive.");
        }

        $writtenBytes = stream_copy_to_stream($source, $target, $expectedSize + 1);

        fclose($source);
        fclose($target);

        if ($writtenBytes !== $expectedSize) {
            throw new GtfsImportException("{$fileName} does not match the size declared in the GTFS archive.");
        }
    }

    /**
     * Replaces the stored timetable with route 242 data from the extracted GTFS files.
     * The database is untouched unless the whole feed validates and inserts successfully.
     *
     * @return array{trips: int, stops: int, stop_times: int, services: int, service_exceptions: int}
     *
     * @throws GtfsImportException
     */
    public function import(string $directory): array
    {
        $routeIds = $this->findRouteIds($directory);
        $trips = $this->readTrips($directory, $routeIds);
        $stopTimes = $this->readStopTimes($directory, $trips);
        $stops = $this->readStops($directory, $stopTimes);
        $serviceIds = array_unique(array_column($trips, 'service_id'));
        $services = $this->readServices($directory, $serviceIds);
        $serviceExceptions = $this->readServiceExceptions($directory, $serviceIds);
        $this->assertTripServicesExist($serviceIds, $services, $serviceExceptions);

        DB::transaction(function () use ($trips, $stops, $stopTimes, $services, $serviceExceptions): void {
            DB::table('stop_times')->delete();
            DB::table('trips')->delete();
            DB::table('stops')->delete();
            DB::table('service_exceptions')->delete();
            DB::table('services')->delete();

            $this->insertInChunks('services', $services);
            $this->insertInChunks('service_exceptions', $serviceExceptions);
            $this->insertInChunks('trips', $trips);
            $this->insertInChunks('stops', $stops);
            $this->insertInChunks('stop_times', $stopTimes);
        });

        return [
            'trips' => count($trips),
            'stops' => count($stops),
            'stop_times' => count($stopTimes),
            'services' => count($services),
            'service_exceptions' => count($serviceExceptions),
        ];
    }

    /**
     * @return array<string, true>
     */
    private function findRouteIds(string $directory): array
    {
        $routeIds = [];

        foreach ($this->csvReader->read("{$directory}/routes.txt", ['route_id', 'route_short_name']) as $route) {
            if ($route['route_short_name'] === self::ROUTE_SHORT_NAME) {
                $routeIds[$route['route_id']] = true;
            }
        }

        if ($routeIds === []) {
            throw new GtfsImportException('Route '.self::ROUTE_SHORT_NAME.' was not found in routes.txt.');
        }

        return $routeIds;
    }

    /**
     * @param  array<string, true>  $routeIds
     * @return array<string, array<string, mixed>>
     */
    private function readTrips(string $directory, array $routeIds): array
    {
        $trips = [];

        foreach ($this->csvReader->read("{$directory}/trips.txt", ['route_id', 'service_id', 'trip_id']) as $trip) {
            if (! isset($routeIds[$trip['route_id']])) {
                continue;
            }

            $trips[$trip['trip_id']] = [
                'trip_id' => $trip['trip_id'],
                'service_id' => $trip['service_id'],
                'trip_headsign' => $this->nullIfEmpty($trip['trip_headsign'] ?? ''),
                'direction_id' => $this->nullIfEmpty($trip['direction_id'] ?? ''),
            ];
        }

        if ($trips === []) {
            throw new GtfsImportException('Route '.self::ROUTE_SHORT_NAME.' has no trips in trips.txt.');
        }

        return $trips;
    }

    /**
     * @param  array<string, array<string, mixed>>  $trips
     * @return list<array<string, mixed>>
     */
    private function readStopTimes(string $directory, array $trips): array
    {
        $stopTimes = [];
        $columns = ['trip_id', 'stop_id', 'stop_sequence', 'arrival_time', 'departure_time'];

        foreach ($this->csvReader->read("{$directory}/stop_times.txt", $columns) as $stopTime) {
            if (! isset($trips[$stopTime['trip_id']])) {
                continue;
            }

            $stopTimes[] = [
                'trip_id' => $stopTime['trip_id'],
                'stop_id' => $stopTime['stop_id'],
                'arrival_time' => $this->parseTime($stopTime['arrival_time']),
                'departure_time' => $this->parseTime($stopTime['departure_time']),
                'stop_sequence' => (int) $stopTime['stop_sequence'],
            ];
        }

        if ($stopTimes === []) {
            throw new GtfsImportException('Route '.self::ROUTE_SHORT_NAME.' has no rows in stop_times.txt.');
        }

        return $stopTimes;
    }

    /**
     * @param  list<array<string, mixed>>  $stopTimes
     * @return array<string, array<string, mixed>>
     */
    private function readStops(string $directory, array $stopTimes): array
    {
        $neededStopIds = array_flip(array_column($stopTimes, 'stop_id'));
        $stops = [];

        foreach ($this->csvReader->read("{$directory}/stops.txt", ['stop_id', 'stop_name']) as $stop) {
            if (! isset($neededStopIds[$stop['stop_id']])) {
                continue;
            }

            $stops[$stop['stop_id']] = [
                'stop_id' => $stop['stop_id'],
                'name' => $stop['stop_name'],
                'stop_lat' => $this->nullIfEmpty($stop['stop_lat'] ?? ''),
                'stop_lon' => $this->nullIfEmpty($stop['stop_lon'] ?? ''),
            ];
        }

        $unknownStopIds = array_diff_key($neededStopIds, $stops);

        if ($unknownStopIds !== []) {
            throw new GtfsImportException('stop_times.txt references stops missing from stops.txt: '.implode(', ', array_slice(array_keys($unknownStopIds), 0, 5)).'.');
        }

        return $stops;
    }

    /**
     * @param  list<string>  $serviceIds
     * @return array<string, array<string, mixed>>
     */
    private function readServices(string $directory, array $serviceIds): array
    {
        $neededServiceIds = array_flip($serviceIds);
        $services = [];
        $columns = ['service_id', ...self::WEEKDAYS, 'start_date', 'end_date'];

        foreach ($this->csvReader->read("{$directory}/calendar.txt", $columns) as $calendar) {
            if (! isset($neededServiceIds[$calendar['service_id']])) {
                continue;
            }

            $service = ['service_id' => $calendar['service_id']];

            foreach (self::WEEKDAYS as $weekday) {
                $service[$weekday] = $calendar[$weekday] === '1';
            }

            $service['start_date'] = $this->parseDate($calendar['start_date']);
            $service['end_date'] = $this->parseDate($calendar['end_date']);
            $services[$calendar['service_id']] = $service;
        }

        return $services;
    }

    /**
     * @param  list<string>  $serviceIds
     * @return list<array<string, mixed>>
     */
    private function readServiceExceptions(string $directory, array $serviceIds): array
    {
        $neededServiceIds = array_flip($serviceIds);
        $exceptions = [];

        foreach ($this->csvReader->read("{$directory}/calendar_dates.txt", ['service_id', 'date', 'exception_type']) as $exception) {
            if (! isset($neededServiceIds[$exception['service_id']])) {
                continue;
            }

            if (! in_array($exception['exception_type'], ['1', '2'], true)) {
                throw new GtfsImportException("calendar_dates.txt has an invalid exception_type: {$exception['exception_type']}.");
            }

            $exceptions[] = [
                'service_id' => $exception['service_id'],
                'date' => $this->parseDate($exception['date']),
                'exception_type' => (int) $exception['exception_type'],
            ];
        }

        return $exceptions;
    }

    /**
     * @param  list<string>  $serviceIds
     * @param  array<string, array<string, mixed>>  $services
     * @param  list<array<string, mixed>>  $serviceExceptions
     */
    private function assertTripServicesExist(array $serviceIds, array $services, array $serviceExceptions): void
    {
        $knownServiceIds = array_merge(array_keys($services), array_column($serviceExceptions, 'service_id'));
        $unknownServiceIds = array_diff($serviceIds, $knownServiceIds);

        if ($unknownServiceIds !== []) {
            throw new GtfsImportException('Trips reference services missing from the calendar: '.implode(', ', array_slice($unknownServiceIds, 0, 5)).'.');
        }
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $rows
     */
    private function insertInChunks(string $table, array $rows): void
    {
        foreach (array_chunk(array_values($rows), self::INSERT_CHUNK_SIZE) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    private function nullIfEmpty(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function parseTime(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{1,2}:[0-5]\d:[0-5]\d$/', $value) !== 1) {
            throw new GtfsImportException("Invalid GTFS time: {$value}.");
        }

        return $value;
    }

    private function parseDate(string $value): string
    {
        $isValid = preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);

        if (! $isValid) {
            throw new GtfsImportException("Invalid GTFS date: {$value}.");
        }

        return "{$parts[1]}-{$parts[2]}-{$parts[3]}";
    }

    private function isTemporaryFailure(Throwable $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }

        return $exception instanceof RequestException
            && ($exception->response->serverError() || $exception->response->status() === 429);
    }
}
