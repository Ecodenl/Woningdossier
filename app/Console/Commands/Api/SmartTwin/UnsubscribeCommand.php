<?php

namespace App\Console\Commands\Api\SmartTwin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Services\SmartTwin\Api\SmartTwinApi;
use Illuminate\Console\Command;

#[Signature('api:smarttwin:unsubscribe {subscriptionId? : The subscription ID to cancel (defaults to SMARTTWIN_SUBSCRIPTION_ID)}')]
#[Description('Cancel an event subscription with the SmartTwin API.')]
class UnsubscribeCommand extends Command
{


    public function handle(SmartTwinApi $api): int
    {
        $subscriptionId = $this->argument('subscriptionId')
            ?? config('hoomdossier.services.smarttwin.subscription-id');

        if (! $subscriptionId) {
            $this->error('No subscriptionId provided. Pass it as argument or set SMARTTWIN_SUBSCRIPTION_ID in .env.');
            return self::FAILURE;
        }

        $this->info("Unsubscribing from SmartTwin events (ID: {$subscriptionId})...");

        $api->events()->unsubscribe($subscriptionId);

        $this->info('Unsubscribed successfully.');

        return self::SUCCESS;
    }
}
