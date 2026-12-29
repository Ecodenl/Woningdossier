<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Console\Seeds\SeedCommand;

#[Signature('deploy:run')]
#[Description("\n    This command contains code that should be ran during deployment. \n    It also MUST contain atomic code to prevent problems in case this command isn't cleared for a new deployment.")]
class RunDeploy extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // In order: the questions take their options from the tables filled before them.
        $commands = [
            [SeedCommand::class, ['--class' => 'ToolQuestionTypesTableSeeder', '--force' => true]],
            [SeedCommand::class, ['--class' => 'ToolLabelsTableSeeder', '--force' => true]],
            // The energy-label question takes its options from this table.
            [SeedCommand::class, ['--class' => 'EnergyLabelsTableSeeder', '--force' => true]],
            [SeedCommand::class, ['--class' => 'ToolQuestionsTableSeeder', '--force' => true]],
            [SeedCommand::class, ['--class' => 'SubSteppablesTableSeeder', '--force' => true]],
            [SeedCommand::class, ['--class' => 'MeasureApplicationsTableSeeder', '--force' => true]],
            [SeedCommand::class, ['--class' => 'InputSourcesTableSeeder', '--force' => true]],
            // New file types, such as the ones SmartTwin stores its responses under, only reach an
            // existing database this way. Needs the "report" category, which every database has.
            [SeedCommand::class, ['--class' => 'FileTypesTableSeeder', '--force' => true]],
        ];

        foreach ($commands as [$command, $arguments]) {
            $this->call($command, $arguments);
        }

        return self::SUCCESS;
    }
}
