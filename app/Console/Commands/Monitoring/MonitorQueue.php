<?php

namespace App\Console\Commands\Monitoring;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Helpers\Queue;
use App\Models\QueueLog;
use App\Services\DiscordNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Queue as QueueFacade;

#[Signature('monitoring:monitor-queue')]
#[Description('Creates a queue log for the size of every queue at this moment.')]
class MonitorQueue extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // Log queue size for each available queue.
        foreach (Queue::getQueueNames() as $queueName) {
            $size = QueueFacade::size($queueName);

            $log = QueueLog::create([
                'queue' => $queueName,
                'size' => $size,
            ]);

            $warningSize = config('hoomdossier.queue.warning_size');
            if ($size >= $warningSize) {
                // Previous log
                $prevLog = QueueLog::orderByDesc('created_at')->where('queue', $queueName)
                    ->where('created_at', '!=', $log->created_at)
                    ->first();

                if (! $prevLog instanceof QueueLog || $prevLog->size < $warningSize) {
                    DiscordNotifier::init()
                        ->notify("Queue {$queueName} has reached {$warningSize}!");
                }
            }
        }

        // Remove logs older than 7 days.
        QueueLog::whereIn('queue', Queue::getQueueNames())
            ->where('created_at', '<=', Carbon::now()->subDays(7))
            ->delete();

        return self::SUCCESS;
    }
}
