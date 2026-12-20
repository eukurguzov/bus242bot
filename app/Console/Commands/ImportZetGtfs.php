<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Exceptions\GtfsImportException;
use App\Services\ZetGtfsImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

#[Signature('zet:import-gtfs')]
#[Description('Downloads the ZET GTFS archive and imports the timetable of route 242')]
class ImportZetGtfs extends Command
{
    public function handle(ZetGtfsImporter $importer): int
    {
        $archivePath = null;
        $directory = null;

        try {
            $this->info('Downloading the GTFS archive...');
            $archivePath = $importer->downloadArchive();
            $importer->assertValidArchive($archivePath);

            $this->info('Extracting the required files...');
            $directory = $importer->extractArchive($archivePath);

            $this->info('Importing route 242...');
            $counts = $importer->import($directory);
        } catch (GtfsImportException $exception) {
            Log::error('ZET GTFS import failed.', ['message' => $exception->getMessage()]);
            $this->error($exception->getMessage());
            $this->line('The previous timetable was left unchanged.');

            return self::FAILURE;
        } finally {
            if ($archivePath !== null) {
                @unlink($archivePath);
            }

            if ($directory !== null) {
                File::deleteDirectory($directory);
            }
        }

        Log::info('ZET GTFS import finished.', $counts);
        $this->table(['Table', 'Rows'], collect($counts)->map(fn (int $rows, string $table): array => [$table, $rows])->values()->all());
        $this->info('Import completed.');

        return self::SUCCESS;
    }
}
