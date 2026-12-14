<?php

namespace App\Console\Commands\Api\SmartTwin;

use App\Models\Mapping;
use App\Models\MeasureApplication;
use App\Models\SmartTwinSolution;
use App\Services\MappingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Takes over the couplings another environment exported with api:smarttwin:export-couplings.
 *
 * Run it after api:smarttwin:import-solutions: it couples the products this environment's catalogue
 * holds, and creates none. A product only the other environment knows is reported and skipped, so
 * what gets coupled is what SmartTwin actually offers here. A product only this catalogue holds is
 * not in the file, and stays an open decision on the coupling screen.
 *
 * A product already decided on here is kept unless --overwrite is given: the coupling screen may
 * have been used in between, and this should not undo that silently.
 */
class ImportCouplings extends Command
{
    protected $signature = 'api:smarttwin:import-couplings
        {path : The file api:smarttwin:export-couplings wrote}
        {--overwrite : Replace decisions already made here}
        {--dry-run}';

    protected $description = 'Import SmartTwin solution couplings exported from another environment.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $overwrite = (bool) $this->option('overwrite');

        if ($dryRun) {
            $this->info('DRY-RUN mode: no changes will be made.');
        }

        $couplings = $this->read((string) $this->argument('path'));

        if (is_null($couplings)) {
            return self::FAILURE;
        }

        // An empty catalogue is an import that failed or never ran, not a catalogue without the
        // products in the file. Going on would skip every coupling and look like nothing matched.
        if (SmartTwinSolution::doesntExist()) {
            $this->error('The solution catalogue is empty: run api:smarttwin:import-solutions first.');

            return self::FAILURE;
        }

        $solutions = SmartTwinSolution::whereIn('external_id', array_column($couplings, 'solution'))
            ->get()
            ->keyBy('external_id');
        $measures = MeasureApplication::whereIn('short', array_filter(array_column($couplings, 'measure')))
            ->get()
            ->keyBy('short');
        $current = Mapping::forType(SmartTwinSolution::mappingType())
            ->where('from_model_type', (new SmartTwinSolution())->getMorphClass())
            ->pluck('target_model_id', 'from_model_id')
            ->all();

        $notInCatalogue = $unknownMeasure = $kept = $unchanged = $toWrite = [];

        foreach ($couplings as $coupling) {
            $solution = $solutions->get($coupling['solution']);

            if (! $solution instanceof SmartTwinSolution) {
                $notInCatalogue[] = $coupling['solution'];
                continue;
            }

            $measure = null;

            if (! is_null($coupling['measure'])) {
                $measure = $measures->get($coupling['measure']);

                if (! $measure instanceof MeasureApplication) {
                    $unknownMeasure[] = "{$coupling['solution']} → {$coupling['measure']}";
                    continue;
                }
            }

            if (array_key_exists($solution->id, $current)) {
                $currentMeasureId = is_null($current[$solution->id]) ? null : (int) $current[$solution->id];

                if ($currentMeasureId === $measure?->id) {
                    $unchanged[] = $coupling['solution'];
                    continue;
                }

                if (! $overwrite) {
                    $kept[] = $coupling['solution'];
                    continue;
                }
            }

            $toWrite[] = [$solution, $measure];
        }

        $this->report('Not in this catalogue, skipped', $notInCatalogue);
        $this->report('Measure unknown here, skipped', $unknownMeasure);
        $this->report('Decided otherwise here, kept (use --overwrite to replace)', $kept);

        if (! $dryRun) {
            DB::transaction(function () use ($toWrite) {
                foreach ($toWrite as [$solution, $measure]) {
                    // The way the coupling screen writes it: a targetless row is "deliberately not
                    // coupled", see SmartTwinSolutionController::couple().
                    MappingService::init()
                        ->from($solution)
                        ->type(SmartTwinSolution::mappingType())
                        ->sync(is_null($measure) ? [] : [$measure], SmartTwinSolution::mappingType());
                }
            });
        }

        $this->newLine();
        $this->info(sprintf(
            '%d coupling(s) in the file: %d written, %d already the same, %d kept, '
                . '%d not in this catalogue, %d with an unknown measure%s.',
            count($couplings),
            count($toWrite),
            count($unchanged),
            count($kept),
            count($notInCatalogue),
            count($unknownMeasure),
            $dryRun ? ' (nothing written)' : '',
        ));

        // What is left for the screen once this import is in, also on a dry run.
        $newlyDecided = count(array_filter($toWrite, fn (array $pair) => ! array_key_exists($pair[0]->id, $current)));
        $undecided = SmartTwinSolution::count() - count($current) - $newlyDecided;

        if ($undecided > 0) {
            $this->warn("{$undecided} product(s) in this catalogue are still undecided: see the coupling screen.");
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{solution: string, measure: string|null}>|null
     */
    private function read(string $path): ?array
    {
        if (! is_readable($path)) {
            $this->error("Cannot read {$path}.");

            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        if (! is_array($data) || ! is_array($data['couplings'] ?? null)) {
            $this->error("{$path} is not a file api:smarttwin:export-couplings wrote.");

            return null;
        }

        $couplings = [];

        foreach ($data['couplings'] as $index => $coupling) {
            $solution = $coupling['solution'] ?? null;
            $measure = $coupling['measure'] ?? null;

            if (! is_string($solution) || '' === $solution || ! (is_null($measure) || is_string($measure))) {
                $this->error("Entry {$index} in {$path} is not a coupling, nothing was imported.");

                return null;
            }

            $couplings[] = ['solution' => $solution, 'measure' => $measure];
        }

        return $couplings;
    }

    /**
     * @param  array<int, string>  $lines
     */
    private function report(string $heading, array $lines): void
    {
        if (empty($lines)) {
            return;
        }

        $this->newLine();
        $this->line("<comment>{$heading}</comment> (" . count($lines) . ')');

        foreach ($lines as $line) {
            $this->line("   {$line}");
        }
    }
}
