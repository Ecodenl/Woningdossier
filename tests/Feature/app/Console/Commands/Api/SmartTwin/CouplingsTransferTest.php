<?php

namespace Tests\Feature\app\Console\Commands\Api\SmartTwin;

use App\Models\Mapping;
use App\Models\MeasureApplication;
use App\Models\SmartTwinSolution;
use App\Services\MappingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Taking the decisions of the coupling screen from one environment to another. Named by SmartTwin id
 * and measure short, never by database id, and coupling only what the catalogue here holds.
 */
final class CouplingsTransferTest extends TestCase
{
    use RefreshDatabase;

    /**
     * This file sorts before ImportSolutionsTest, so it is the first test class to run and decides
     * whether the one migration of the process seeds. See ImportSolutionsTest.
     */
    public $seed = true;
    public $seeder = DatabaseSeeder::class;

    private const CAVITY = 'Insulate Facade Cavity|SmartTwin:Cavity_Insulation_EPS_Pearls';
    private const FACADE = 'Insulate Facade Exterior|SmartTwin:Facade_Insulation_EPS_100';
    private const SUN_BLINDS = 'Install Sun Blinds|SmartTwin:Screens';
    private const PANELS = 'Install PV|SmartTwin:Panels_400Wp';

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();

        $this->path = tempnam(sys_get_temp_dir(), 'couplings');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);

        parent::tearDown();
    }

    private function catalogue(string ...$externalIds): void
    {
        foreach ($externalIds as $externalId) {
            SmartTwinSolution::create([
                'external_id'  => $externalId,
                'name'         => $externalId,
                'kind'         => SmartTwinSolution::kindOf($externalId),
                'last_seen_at' => now(),
            ]);
        }
    }

    private function decide(string $externalId, ?string $measureShort): void
    {
        MappingService::init()
            ->from(SmartTwinSolution::firstWhere('external_id', $externalId))
            ->type(SmartTwinSolution::mappingType())
            ->sync(
                is_null($measureShort) ? [] : [MeasureApplication::findByShort($measureShort)],
                SmartTwinSolution::mappingType(),
            );
    }

    /** What a product is decided as: a measure short, 'none' for not coupled, or null for undecided. */
    private function decision(string $externalId): ?string
    {
        $solution = SmartTwinSolution::firstWhere('external_id', $externalId);
        $mapping = Mapping::forType(SmartTwinSolution::mappingType())
            ->where('from_model_type', $solution->getMorphClass())
            ->where('from_model_id', $solution->id)
            ->first();

        if (! $mapping instanceof Mapping) {
            return null;
        }

        return is_null($mapping->target_model_id) ? 'none' : MeasureApplication::find($mapping->target_model_id)->short;
    }

    /** Wipes the catalogue and its couplings, as on an environment that never coupled anything. */
    private function otherEnvironment(): void
    {
        Mapping::forType(SmartTwinSolution::mappingType())->delete();
        SmartTwinSolution::query()->delete();
    }

    private function file(array $couplings): void
    {
        file_put_contents($this->path, json_encode(['couplings' => $couplings]));
    }

    public function test_the_decisions_come_over_by_name_and_not_by_id(): void
    {
        $this->catalogue(self::CAVITY, self::SUN_BLINDS, self::FACADE);
        $this->decide(self::CAVITY, 'cavity-wall-insulation');
        $this->decide(self::SUN_BLINDS, null);

        $this->artisan('api:smarttwin:export-couplings', ['path' => $this->path])->assertSuccessful();

        // Another order, so every product gets another id than it had.
        $this->otherEnvironment();
        $this->catalogue(self::FACADE, self::SUN_BLINDS, self::CAVITY);

        $this->artisan('api:smarttwin:import-couplings', ['path' => $this->path])->assertSuccessful();

        $this->assertSame('cavity-wall-insulation', $this->decision(self::CAVITY));
        $this->assertSame('none', $this->decision(self::SUN_BLINDS));
        // Nobody had looked at it, so it is still an open decision here.
        $this->assertNull($this->decision(self::FACADE));
    }

    public function test_a_product_this_catalogue_does_not_hold_is_skipped_and_not_created(): void
    {
        $this->catalogue(self::CAVITY);
        $this->file([
            ['solution' => self::CAVITY, 'measure' => 'cavity-wall-insulation'],
            ['solution' => self::PANELS, 'measure' => null],
        ]);

        $this->artisan('api:smarttwin:import-couplings', ['path' => $this->path])
            ->expectsOutputToContain(self::PANELS)
            ->assertSuccessful();

        $this->assertSame('cavity-wall-insulation', $this->decision(self::CAVITY));
        $this->assertFalse(SmartTwinSolution::where('external_id', self::PANELS)->exists());
    }

    public function test_it_refuses_to_run_on_an_empty_catalogue(): void
    {
        $this->file([['solution' => self::CAVITY, 'measure' => 'cavity-wall-insulation']]);

        $this->artisan('api:smarttwin:import-couplings', ['path' => $this->path])
            ->expectsOutputToContain('api:smarttwin:import-solutions')
            ->assertFailed();

        $this->assertSame(0, Mapping::forType(SmartTwinSolution::mappingType())->count());
    }

    public function test_a_decision_made_here_is_kept_unless_overwritten(): void
    {
        $this->catalogue(self::CAVITY);
        $this->decide(self::CAVITY, 'facade-wall-insulation');
        $this->file([['solution' => self::CAVITY, 'measure' => 'cavity-wall-insulation']]);

        $this->artisan('api:smarttwin:import-couplings', ['path' => $this->path])->assertSuccessful();
        $this->assertSame('facade-wall-insulation', $this->decision(self::CAVITY));

        $this->artisan('api:smarttwin:import-couplings', ['path' => $this->path, '--overwrite' => true])->assertSuccessful();
        $this->assertSame('cavity-wall-insulation', $this->decision(self::CAVITY));
        $this->assertSame(1, Mapping::forType(SmartTwinSolution::mappingType())->count());
    }

    public function test_a_dry_run_writes_nothing(): void
    {
        $this->catalogue(self::CAVITY);
        $this->file([['solution' => self::CAVITY, 'measure' => 'cavity-wall-insulation']]);

        $this->artisan('api:smarttwin:import-couplings', ['path' => $this->path, '--dry-run' => true])->assertSuccessful();

        $this->assertNull($this->decision(self::CAVITY));
    }

    public function test_a_measure_unknown_here_is_skipped(): void
    {
        $this->catalogue(self::CAVITY);
        $this->file([['solution' => self::CAVITY, 'measure' => 'measure-that-does-not-exist']]);

        $this->artisan('api:smarttwin:import-couplings', ['path' => $this->path])
            ->expectsOutputToContain('measure-that-does-not-exist')
            ->assertSuccessful();

        $this->assertNull($this->decision(self::CAVITY));
    }

    public function test_a_file_that_is_not_an_export_imports_nothing(): void
    {
        $this->catalogue(self::CAVITY);
        $this->file([
            ['solution' => self::CAVITY, 'measure' => 'cavity-wall-insulation'],
            ['measure' => 'facade-wall-insulation'],
        ]);

        $this->artisan('api:smarttwin:import-couplings', ['path' => $this->path])->assertFailed();

        $this->assertNull($this->decision(self::CAVITY));
    }
}
