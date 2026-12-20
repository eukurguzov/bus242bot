<?php

declare(strict_types=1);

namespace Tests\Concerns;

use PHPUnit\Framework\Attributes\After;
use ZipArchive;

trait CreatesZipArchives
{
    /**
     * @var list<string>
     */
    private array $createdZipFiles = [];

    /**
     * @param  array<string, string>  $entries  file name => contents
     */
    protected function createZipFile(array $entries): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zet-gtfs-test-');
        $this->createdZipFiles[] = $path;

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();

        return $path;
    }

    #[After]
    protected function deleteCreatedZipFiles(): void
    {
        foreach ($this->createdZipFiles as $path) {
            @unlink($path);
        }

        $this->createdZipFiles = [];
    }
}
