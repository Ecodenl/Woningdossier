<?php

namespace App\Console\Commands\LegacyCleanup;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\ExampleBuildingContent;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

#[Signature('legacy-cleanup:example-building-content')]
#[Description('Command to remove old keys from the existing example building content')]
class DeleteExampleBuildingContentKeys extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): void
    {

        $keysToRemove = [
            'heater.-.user_energy_habits',
            'solar-panels.-.building_pv_panels.total_installed_power',
        ];

        foreach (ExampleBuildingContent::cursor() as $exampleBuildingContent) {
            $content = $exampleBuildingContent->content;
            // forget the keys we need to remove
            foreach ($keysToRemove as $keyToRemove) {
                Arr::forget($content, $keyToRemove);
            }

            $exampleBuildingContent->update(compact('content'));
        }
    }
}
