<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\Building;
use Illuminate\Console\Command;

#[Signature('legacy:private-message-cleanup-deleted-buildings')]
#[Description('Remove private messages for buildings that have already been deleted')]
class LegacyPrivateMessageCleanup extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $buildings = Building::withTrashed()->whereNotNull('deleted_at')->get();
        $this->line('Got ' . $buildings->count() . ' buildings that have been deleted');
        foreach ($buildings as $building) {
            $privateMessages = $building->privateMessages;
            if ($privateMessages->count() > 0) {
                $this->line('There is/are ' . $privateMessages->count() . ' private message(s) for building ' . $building->id);
                foreach ($privateMessages as $privateMessage) {
                    $this->info('Deleting private message ' . $privateMessage->id . ' for building ' . $building->id);
                    $privateMessage->delete();
                }
            }
        }

        return self::SUCCESS;
    }
}
