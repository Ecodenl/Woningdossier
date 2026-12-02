<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Support\Facades\Log;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Console\Command;

#[Signature('user:delete {user : User ID or range (e.g. 10-15)}')]
#[Description('Delete one or a range of users')]
class DeleteUser extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Note: the range cannot contain spaces like "1 - 2" as this would
        // result in an error on the command: it would see multiple arguments.
        $userIds = trim($this->argument('user'));

        if (false === stristr($userIds, '-')) {
            $userIds = [(int) $userIds];
        } else {
            list($from, $to) = explode('-', $userIds);
            $userIds = range($from, $to);
        }

        foreach ($userIds as $userId) {
            $user = User::find($userId);
            if ($user instanceof User) {
                Log::warning('Deleting user ' . $user->id);
                UserService::deleteUser($user);
                Log::info('User ' . $user->id . ' was deleted');
                $this->info('User ' . $user->id . ' was deleted');
            }
        }

        return self::SUCCESS;
    }
}
