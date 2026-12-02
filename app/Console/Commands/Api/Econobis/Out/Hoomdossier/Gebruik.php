<?php

namespace App\Console\Commands\Api\Econobis\Out\Hoomdossier;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Jobs\Econobis\Out\SendBuildingFilledInAnswersToEconobis;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Console\Command;

#[Signature('api:econobis:out:hoomdossier:gebruik')]
#[Description('Send the "gebruik" (filled in answers) to Econobis, will take all users that have changed their tool in the last 12 hours.')]
class Gebruik extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $relevantLastChangedDate = Carbon::now()->subHours(24);

        // we don't have to use any policy, because we do this in the query itself.
        User::where('tool_last_changed_at', '>=', $relevantLastChangedDate)
            ->econobisContacts()
            ->where('allow_access', 1)
            ->chunkById(50, function ($users) {
                foreach ($users as $user) {
                    SendBuildingFilledInAnswersToEconobis::dispatch($user->building);
                }
            });

        return self::SUCCESS;
    }
}
