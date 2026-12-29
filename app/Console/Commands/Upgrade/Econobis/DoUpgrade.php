<?php

namespace App\Console\Commands\Upgrade\Econobis;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Console\Seeds\SeedCommand;
use Illuminate\Support\Arr;

#[Signature('upgrade:econobis:do')]
#[Description('Run all commands for the Econobis upgrade.')]
class DoUpgrade extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $commands = [
            SeedCommand::class => [
                ['--class' => 'ToolQuestionsTableSeeder', '--force' => true],
                ['--class' => 'RelatedModelSeeder', '--force' => true],
                ['--class' => 'IntegrationsTableSeeder', '--force' => true],
            ],
        ];

        foreach ($commands as $command => $variants) {
            if (! is_array(Arr::first($variants))) {
                $variants = [$variants];
            }

            foreach ($variants as $params) {
                $this->info("Running command: {$command}");
                $this->call($command, $params);
            }
        }
    }
}
