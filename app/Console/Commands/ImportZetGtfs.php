<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use ZipArchive;

#[Signature('zet:import-gtfs')]
#[Description('Downloads and parses ZET GTFS data for route 242')]
class ImportZetGtfs extends Command
{
    public function handle(): void
    {
        $this->info('Downloading GTFS archive...');

        $url = 'https://www.zet.hr/gtfs/gtfs.zip';
        $zipPath = storage_path('app/gtfs.zip');
        $extractPath = storage_path('app/gtfs');

        $response = Http::withoutVerifying()->get($url);
        if ($response->failed()) {
            $this->error('Failed to download the archive.');
            return;
        }
        file_put_contents($zipPath, $response->body());

        $zip = new ZipArchive;
        if ($zip->open($zipPath) === TRUE) {
            $zip->extractTo($extractPath);
            $zip->close();
            $this->info('Archive successfully extracted.');
        } else {
            $this->error('Failed to extract the archive.');
            return;
        }

        $routeId = $this->findRouteId($extractPath . '/routes.txt', '242');
        if (!$routeId) {
            $this->error('Route 242 not found in the archive.');
            return;
        }
        $this->info("Found route_id for 242: {$routeId}");

        $tripIds = $this->findTripIds($extractPath . '/trips.txt', $routeId);
        $this->info('Found trips count: ' . count($tripIds));

        $this->info('Importing schedule and stops...');
        $this->importStopTimes($extractPath . '/stop_times.txt', $tripIds, $extractPath . '/stops.txt');

        $this->info('Import completed successfully!');
    }

    private function findRouteId($filePath, $shortName)
    {
        if (($handle = fopen($filePath, 'r')) !== FALSE) {
            $header = fgetcsv($handle);
            $routeIdIndex = array_search('route_id', $header);
            $shortNameIndex = array_search('route_short_name', $header);

            while (($data = fgetcsv($handle)) !== FALSE) {
                if ($data[$shortNameIndex] === $shortName) {
                    fclose($handle);
                    return $data[$routeIdIndex];
                }
            }
            fclose($handle);
        }
        return null;
    }

    private function findTripIds($filePath, $routeId)
    {
        $tripIds = [];
        if (($handle = fopen($filePath, 'r')) !== FALSE) {
            $header = fgetcsv($handle);
            $tripIdIndex = array_search('trip_id', $header);
            $routeIdIndex = array_search('route_id', $header);

            while (($data = fgetcsv($handle)) !== FALSE) {
                if ($data[$routeIdIndex] === $routeId) {
                    $tripIds[$data[$tripIdIndex]] = true;
                }
            }
            fclose($handle);
        }
        return $tripIds;
    }

    private function importStopTimes($stopTimesPath, $tripIds, $stopsPath)
    {
        $stops = [];
        if (($handle = fopen($stopsPath, 'r')) !== FALSE) {
            $header = fgetcsv($handle);
            $stopIdIdx = array_search('stop_id', $header);
            $stopNameIdx = array_search('stop_name', $header);

            while (($data = fgetcsv($handle)) !== FALSE) {
                $stops[$data[$stopIdIdx]] = $data[$stopNameIdx];
            }
            fclose($handle);
        }

        if (($handle = fopen($stopTimesPath, 'r')) !== FALSE) {
            $header = fgetcsv($handle);
            $tripIdIdx = array_search('trip_id', $header);
            $stopIdIdx = array_search('stop_id', $header);
            $departureTimeIdx = array_search('departure_time', $header);

            $batch = [];
            DB::table('stop_times')->truncate();
            DB::table('stops')->truncate();

            $importedStops = [];

            while (($data = fgetcsv($handle)) !== FALSE) {
                $tripId = $data[$tripIdIdx];
                if (!isset($tripIds[$tripId])) {
                    continue;
                }

                $stopId = $data[$stopIdIdx];

                if (isset($stops[$stopId]) && !isset($importedStops[$stopId])) {
                    DB::table('stops')->updateOrInsert(
                        ['stop_id' => $stopId],
                        ['name' => $stops[$stopId]]
                    );
                    $importedStops[$stopId] = true;
                }

                $batch[] = [
                    'trip_id' => $tripId,
                    'stop_id' => $stopId,
                    'departure_time' => $data[$departureTimeIdx],
                ];

                if (count($batch) >= 500) {
                    DB::table('stop_times')->insert($batch);
                    $batch = [];
                }
            }

            if (!empty($batch)) {
                DB::table('stop_times')->insert($batch);
            }

            fclose($handle);
        }
    }
}
