<?php

namespace App\Console\Commands\Api\Econobis\Out\Hoomdossier;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\Building;
use App\Services\Econobis\EconobisService;
use App\Services\Econobis\Api\EconobisApi;
use App\Services\Econobis\Payloads\AppointmentDatePayload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('api:econobis:out:hoomdossier:all {building : The id of the building you would like to process.}')]
#[Description('Run all out commands.')]
class All extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $commands = [
            AppointmentDate::class,
            BuildingStatus::class,
            Delete::class,
            Gebruik::class,
            PdfReport::class,
            ScanStatus::class
        ];
        foreach ($commands as $command) {
            $this->call($command, ['building' => $this->argument('building')]);
            $this->info("Processed {$command}");
        }

        return self::SUCCESS;
    }
}
