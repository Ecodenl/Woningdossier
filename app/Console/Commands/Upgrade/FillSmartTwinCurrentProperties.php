<?php

namespace App\Console\Commands\Upgrade;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Enums\SmartTwin\EventType;
use App\Models\Building;
use App\Models\InputSource;
use App\Models\SmartTwinPackage;
use App\Services\SmartTwin\AdviceResultStorage;
use Illuminate\Console\Command;

/**
 * Fills smarttwin_packages.current_properties for packages recorded before the column existed, from
 * the raw response the import stored on disk (AdviceResultStorage). "Gegevens woning bekijken" and
 * the report show the parts of the dwelling from it (HouseData). Every import with advice fills the
 * column itself.
 *
 * deploy:upgrade calls it, so it has to be safe to run at every deploy:
 * - it only looks at packages whose column is empty, and checks that again in the update itself, so
 *   it never overwrites what an import wrote in the meantime;
 * - every package is one update, so a run that is cut off leaves nothing half done, and the next one
 *   picks up the rest;
 * - a package without a usable file is counted and skipped. That is no failure: the file can be gone
 *   for good (stored before 14 October 2026 they expired after 30 days, and a copy of the database
 *   comes without them). Its next import with advice fills the column.
 *
 * Neither the answers nor the woonplan are touched: this does not replay the import.
 */
#[Signature('upgrade:fill-smart-twin-current-properties {--dry-run}')]
#[Description('Fill the empty current_properties of SmartTwin packages from the stored responses.')]
class FillSmartTwinCurrentProperties extends Command
{


    public function handle(AdviceResultStorage $storage): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $filled = 0;
        $missing = [];

        SmartTwinPackage::whereNull('current_properties')->chunkById(50, function ($packages) use ($storage, $dryRun, &$filled, &$missing) {
            foreach ($packages as $package) {
                $properties = $this->propertiesFor($package, $storage);

                if (empty($properties)) {
                    $missing[] = $package->building_id;

                    continue;
                }

                if ($dryRun) {
                    $filled++;

                    continue;
                }

                // Past Eloquent, as this is no change to the package: updated_at stays what it was.
                $filled += SmartTwinPackage::whereKey($package->id)
                    ->whereNull('current_properties')
                    ->toBase()
                    ->update(['current_properties' => json_encode($properties)]);
            }
        });

        if (0 === $filled && empty($missing)) {
            $this->line('Already done.');

            return self::SUCCESS;
        }

        $this->info(($dryRun ? 'DRY-RUN Would fill ' : 'Filled ') . "{$filled} package(s).");

        if (! empty($missing)) {
            $this->warn(count($missing) . ' package(s) without a usable stored response, building(s): ' . implode(', ', $missing));
        }

        return self::SUCCESS;
    }

    /**
     * The dwelling as it is, from the stored response of the flow the package came from.
     *
     * @return null|array<string, mixed>
     */
    private function propertiesFor(SmartTwinPackage $package, AdviceResultStorage $storage): ?array
    {
        $building = Building::find($package->building_id);
        $inputSource = InputSource::find($package->input_source_id);
        $eventType = $inputSource instanceof InputSource ? EventType::tryFromInputSource($inputSource) : null;

        if (! $building instanceof Building || ! $eventType instanceof EventType) {
            return null;
        }

        $properties = $storage->readRaw($building, $eventType)['current']['properties'] ?? null;

        return is_array($properties) ? $properties : null;
    }
}
