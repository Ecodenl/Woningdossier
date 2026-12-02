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
        $commands = [
            SeedCommand::class => [
                ['--class' => 'ToolQuestionTypesTableSeeder', '--force' => true],
                ['--class' => 'ToolLabelsTableSeeder', '--force' => true],
                ['--class' => 'ToolQuestionsTableSeeder', '--force' => true],
                ['--class' => 'SubSteppablesTableSeeder', '--force' => true],
                ['--class' => 'MeasureApplicationsTableSeeder', '--force' => true],
                ['--class' => 'InputSourcesTableSeeder', '--force' => true],
            ],
        ];

        foreach ($commands as $command => $variants) {
            // Ignore the error since it only triggers if the $commands currently hold no non-variant based commands.
            /** @phpstan-ignore empty.variable */
            if (empty($variants)) {
                $this->call($command);
            }

            foreach ($variants as $arguments) {
                $this->call($command, $arguments);
            }
        }

        return self::SUCCESS;
    }
}
