<?php

namespace App\Console\Commands\Api\Econobis\Out\Hoomdossier;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Jobs\Econobis\Out\SendAppointmentDateToEconobis;
use App\Models\Building;
use App\Services\Econobis\EconobisService;
use App\Services\Econobis\Api\EconobisApi;
use App\Services\Econobis\Payloads\AppointmentDatePayload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('api:econobis:out:hoomdossier:appointment-date {building : The id of the building you would like to process.}')]
#[Description('Send the current appointment date of the building.')]
class AppointmentDate extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        SendAppointmentDateToEconobis::dispatch(
            Building::findOrFail($this->argument('building'))
        );

        return self::SUCCESS;
    }
}
