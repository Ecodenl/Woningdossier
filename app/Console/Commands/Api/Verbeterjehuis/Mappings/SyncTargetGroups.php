<?php

namespace App\Console\Commands\Api\Verbeterjehuis\Mappings;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Helpers\Wrapper;
use App\Models\ToolQuestion;
use App\Services\DiscordNotifier;
use App\Services\MappingService;
use App\Services\Verbeterjehuis\RegulationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('api:verbeterjehuis:mapping:sync-target-groups')]
#[Description('This command will map our ToolQuestionCustomValues to the correct target groups.')]
class SyncTargetGroups extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(MappingService $mappingService): int
    {
        Wrapper::wrapCall(function () use ($mappingService) {
            $map = [
                'bought' => 'Woningeigenaar',
                'rented' => 'Huurder',
                'rented-private' => 'Particuliere woningverhuurder'
            ];

            $targetGroups = collect(
                RegulationService::init()->getFilters()['TargetGroups']
            )->keyBy('Value');

            foreach ($map as $from => $target) {
                if (! $targetGroups->has($target)) {
                    DiscordNotifier::init()->notify("Sync target groups for {$target} not found!");
                    Log::info('Target groups:');
                    Log::info($targetGroups);
                    continue;
                }

                $mappingService->from(
                    ToolQuestion::findByShort('building-contract-type')
                        ->toolQuestionCustomValues()
                        ->where('short', $from)
                        ->first()
                )->sync([$targetGroups[$target]]);
            }

            $this->info("Measures mapped to building-contract-type question custom values.");
            Log::debug("Measures mapped to building-contract-type question custom values.");
        }, function () {
            $this->error('Something is going on with VerbeterJeHuis!');
        });

        return self::SUCCESS;
    }
}
