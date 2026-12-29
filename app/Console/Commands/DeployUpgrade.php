<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Console\Commands\Upgrade\AddSmartTwinGlazingOptions;
use App\Console\Commands\Upgrade\AddSmartTwinInstallationOptions;
use App\Console\Commands\Upgrade\ExtendInsulationScales;
use App\Console\Commands\Upgrade\FillSmartTwinCurrentProperties;
use App\Console\Commands\Upgrade\RemoveInsulationCentimeters;
use Illuminate\Console\Command;

/**
 * Everything the SmartTwin release changes once in the data of an existing database, in one command.
 *
 * In a deploy script, after the migrations and before deploy:run, whose ToolQuestionsTableSeeder
 * links the options added here to their questions:
 *
 *     php artisan migrate --force
 *     php artisan deploy:upgrade
 *     php artisan deploy:run
 *
 * Safe at every deploy: each command does nothing once its work is done. It stops at the first that
 * fails and exits non-zero, so the deploy does not go on to seed on a half upgraded database.
 *
 * Temporary: once every environment has run it, this command can go, with the commands it calls and
 * their tests. deploy:run does not depend on it.
 */
#[Signature('deploy:upgrade {--dry-run}')]
#[Description('Run the one-off data upgrades of the SmartTwin release, before deploy:run.')]
class DeployUpgrade extends Command
{


    /** In order: the scales first, as the other commands build on the options they end up with. */
    private const COMMANDS = [
        ExtendInsulationScales::class,
        RemoveInsulationCentimeters::class,
        AddSmartTwinGlazingOptions::class,
        AddSmartTwinInstallationOptions::class,
        FillSmartTwinCurrentProperties::class,
    ];

    public function handle(): int
    {
        $arguments = $this->option('dry-run') ? ['--dry-run' => true] : [];

        foreach (self::COMMANDS as $command) {
            $this->line('<comment>' . class_basename($command) . '</comment>');

            if (self::SUCCESS !== $this->call($command, $arguments)) {
                $this->error(class_basename($command) . ' failed, the upgrades after it did not run.');

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
