<?php

namespace App\Console\Commands\AVG;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Services\DiscordNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Console\Command;
use OwenIt\Auditing\Models\Audit;

#[Signature('avg:cleanup-audits')]
#[Description('Cleanup the old audits')]
class CleanupAudits extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(DiscordNotifier $discordNotifier): int
    {
        $deleteCount = Audit::where('created_at', '<=', Carbon::now()->subMonths(4))->delete();
        if ($deleteCount > 0) {
            $discordNotifier->notify("Deleted {$deleteCount} 4 month old audits.");
        }

        return self::SUCCESS;
    }
}
