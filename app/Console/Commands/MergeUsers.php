<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

#[Signature('user:merge {userId1} {userId2}')]
#[Description('Merge two users within the same cooperation. The first user has the \'truth\' whenever in doubt')]
class MergeUsers extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $userId1 = (int) $this->argument('userId1');
        $userId2 = (int) $this->argument('userId2');
        $user1 = User::find($userId1);
        $user2 = User::find($userId2);

        if (! $user1 instanceof User) {
            $this->error('No user with ID ' . $userId1);
            exit;
        }
        if (! $user2 instanceof User) {
            $this->error('No user with ID ' . $userId2);
            exit;
        }
        if ($user1->cooperation_id !== $user2->cooperation_id) {
            $this->error('Users are not part of the same cooperation!');
            exit;
        }

        Log::warning(
            sprintf(
                'Merging users %s %s (%s) and %s %s (%s)',
                $user1->first_name,
                $user1->last_name,
                $user1->id,
                $user2->first_name,
                $user2->last_name,
                $user2->id
            )
        );

        $user = UserService::merge($user1, $user2);

//        Artisan::call('user:delete', ['user' => $userId2]);
        Log::info(sprintf('Users %s and %s were merged', $userId1, $userId2));

        return self::SUCCESS;
    }
}
