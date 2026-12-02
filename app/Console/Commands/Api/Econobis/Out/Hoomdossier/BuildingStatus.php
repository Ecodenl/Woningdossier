<?php

namespace App\Console\Commands\Api\Econobis\Out\Hoomdossier;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Jobs\Econobis\Out\SendBuildingStatusToEconobis;
use App\Models\Building;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('api:econobis:out:hoomdossier:status {building : The id of the building you would like to process.}')]
#[Description('Send the current status of the building.')]
class BuildingStatus extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        Log::debug(__CLASS__);
        SendBuildingStatusToEconobis::dispatch(
            Building::findOrFail($this->argument('building'))
        );

        return self::SUCCESS;
    }
}
