<?php

namespace App\Console\Commands\AVG;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Support\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('avg:cleanup-password-resets')]
#[Description('Cleanup the old password resets')]
class CleanupPasswordResets extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Expire is in minutes.
        $expires = config('auth.passwords.users.expire');

        $hasExpired = Carbon::now()->subMinutes($expires);

        DB::table('password_reset_tokens')->where('created_at', '<', $hasExpired)->delete();

        return self::SUCCESS;
    }
}
