<?php

namespace App\Console\Commands;

use App\Services\ArchiveScanner;
use Illuminate\Console\Command;

class ScanArchive extends Command
{
    protected $signature = 'archive:scan';

    protected $description = 'Scan the photo archive folder and import new images into the database';

    public function handle(ArchiveScanner $scanner): int
    {
        $this->info('Scanning '.config('archive.disk').':'.config('archive.path').' ...');

        $result = $scanner->scan(function (string $path, string $status) {
            match ($status) {
                'added' => $this->line("  <info>+</info> {$path}"),
                'invalid' => $this->warn("  ! {$path} (doesn't match <year>/<month>/<camera>/<film>/<file>)"),
                'failed' => $this->error("  x {$path}"),
            };
        });

        foreach ($result['failed'] as $path => $message) {
            $this->error("Failed {$path}: {$message}");
        }

        $this->newLine();
        $this->info(sprintf(
            'Added %d, already in DB %d, invalid path %d, failed %d.',
            $result['added'],
            $result['skipped'],
            count($result['invalid']),
            count($result['failed']),
        ));

        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
