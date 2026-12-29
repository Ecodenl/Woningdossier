<?php

namespace App\Console\Commands\Api\SmartTwin;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\Mapping;
use App\Models\MeasureApplication;
use App\Models\SmartTwinSolution;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Writes the decisions of the coupling screen to a file, so another environment can take them over
 * with api:smarttwin:import-couplings instead of somebody coupling the whole catalogue again.
 *
 * Named on both ends rather than by id: a solution by its SmartTwin id, a measure by its short. The
 * database ids of both differ per environment, so a copy of the mappings table would couple products
 * to whatever measure happens to have that id over there.
 *
 * Only decisions are written. A product nobody has looked at yet has no row in mappings, and leaving
 * it out keeps it an open decision on the other side.
 */
#[Signature('api:smarttwin:export-couplings {path : The file to write the couplings to}')]
#[Description('Export the SmartTwin solution couplings to a file.')]
class ExportCouplings extends Command
{


    public function handle(): int
    {
        $path = (string) $this->argument('path');

        $mappings = Mapping::forType(SmartTwinSolution::mappingType())
            ->where('from_model_type', (new SmartTwinSolution())->getMorphClass())
            ->get();

        $solutions = SmartTwinSolution::whereIn('id', $mappings->pluck('from_model_id'))->get()->keyBy('id');
        $measures = MeasureApplication::whereIn('id', $mappings->pluck('target_model_id')->filter())
            ->get()
            ->keyBy('id');

        $couplings = [];

        foreach ($mappings as $mapping) {
            $solution = $solutions->get($mapping->from_model_id);

            if (! $solution instanceof SmartTwinSolution) {
                $this->warn("Mapping {$mapping->id} points at a solution that does not exist, left out.");
                continue;
            }

            $measure = null;

            if (! is_null($mapping->target_model_id)) {
                $measure = $measures->get($mapping->target_model_id);

                if (! $measure instanceof MeasureApplication) {
                    $this->warn("{$solution->external_id} points at a measure that does not exist, left out.");
                    continue;
                }
            }

            $couplings[$solution->external_id] = [
                'solution' => $solution->external_id,
                'name'     => $solution->name,
                // null is "deliberately not coupled", which is a decision too.
                'measure'  => $measure?->short,
            ];
        }

        ksort($couplings);

        $written = file_put_contents($path, json_encode([
            'exported_at' => Carbon::now()->toIso8601String(),
            'couplings'   => array_values($couplings),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");

        if (false === $written) {
            $this->error("Could not write to {$path}.");

            return self::FAILURE;
        }

        $coupled = count(array_filter($couplings, fn (array $coupling) => ! is_null($coupling['measure'])));

        $this->info(sprintf(
            '%d decision(s) written to %s: %d coupled, %d deliberately not coupled.',
            count($couplings),
            $path,
            $coupled,
            count($couplings) - $coupled,
        ));

        return self::SUCCESS;
    }
}
