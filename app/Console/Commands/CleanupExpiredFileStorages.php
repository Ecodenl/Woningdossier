<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\FileStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('file-storages:cleanup-expired')]
#[Description('This will delete all file storages with its files that are considered to be expired.')]
class CleanupExpiredFileStorages extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Fetch 50 file storages that have expired and delete them. This CRON runs every 30 minutes, so
        // eventually only available file storages will remain. This is done on purpose to balance the load.
        $fileStorages = FileStorage::forAllCooperations()->allInputSources()->expired()->limit(50)->get();
        foreach ($fileStorages as $fileStorage) {
            if (Storage::disk('downloads')->exists($fileStorage->filename)) {
                Storage::disk('downloads')->delete($fileStorage->filename);
            }
            $fileStorage->delete();
        }

        return self::SUCCESS;
    }
}
