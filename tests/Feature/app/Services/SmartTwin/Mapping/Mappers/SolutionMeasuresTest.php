<?php

namespace Tests\Feature\app\Services\SmartTwin\Mapping\Mappers;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\MappingType;
use App\Models\MeasureApplication;
use App\Models\SmartTwinSolution;
use App\Services\MappingService;
use App\Services\SmartTwin\Mapping\Mappers\SolutionMeasures;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Which measure a SmartTwin solution is, out of the mappings table.
 *
 * The one translation in this mapping that is not in code: SmartTwin's catalogue grows without
 * their API changing, so a new product has to be couplable without a deploy.
 *
 * A coupling hangs off the imported product, so every case here imports first — which is what the
 * coupling screen can only offer for products the import has seen.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class SolutionMeasuresTest extends TestCase
{
    use RefreshDatabase;


    private const SOLUTION_ID = 'Insulate Facade Cavity|SmartTwin:Cavity_Insulation_EPS_Pearls';

    private SolutionMeasures $measures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->measures = app(SolutionMeasures::class);
    }

    /** A product as api:smarttwin:import-solutions would have imported it. */
    private function import(string $solutionId): SmartTwinSolution
    {
        return SmartTwinSolution::firstOrCreate(
            ['external_id' => $solutionId],
            ['name' => $solutionId, 'kind' => SmartTwinSolution::kindOf($solutionId), 'last_seen_at' => now()],
        );
    }

    private function couple(string $solutionId, string $measureShort): void
    {
        MappingService::init()
            ->from($this->import($solutionId))
            ->type(MappingType::SMARTTWIN_SOLUTION_MEASURE_APPLICATION->value)
            ->sync(
                [MeasureApplication::findByShort($measureShort)],
                MappingType::SMARTTWIN_SOLUTION_MEASURE_APPLICATION->value,
            );
    }

    public function test_a_coupled_solution_resolves_to_its_measure(): void
    {
        $this->couple(self::SOLUTION_ID, 'cavity-wall-insulation');

        $this->assertSame('cavity-wall-insulation', $this->measures->shortFor(self::SOLUTION_ID));
    }

    public function test_an_uncoupled_solution_resolves_to_nothing(): void
    {
        $this->import('Install Heat Pump|SmartTwin:Nog_Niet_Gekoppeld');

        $this->assertNull($this->measures->shortFor('Install Heat Pump|SmartTwin:Nog_Niet_Gekoppeld'));
    }

    public function test_a_solution_the_catalogue_does_not_hold_resolves_to_nothing(): void
    {
        // A product SmartTwin advises before anybody imported it. Same outcome as an uncoupled one:
        // no measure reaches the woonplan and the mapping reports the id.
        $this->assertNull($this->measures->shortFor('Install Heat Pump|SmartTwin:Nooit_Geimporteerd'));
    }

    public function test_the_id_has_to_match_exactly(): void
    {
        // The id carries a product variant, and two variants of the same measure are different
        // couplings. A near miss is a miss.
        $this->couple(self::SOLUTION_ID, 'cavity-wall-insulation');
        $this->import('Insulate Facade Cavity|SmartTwin:Cavity_Insulation_Wool');

        $this->assertNull($this->measures->shortFor('Insulate Facade Cavity|SmartTwin:Cavity_Insulation_Wool'));
    }

    public function test_couplings_of_another_kind_are_left_out_of_it(): void
    {
        // The mappings table also holds municipality and measure category couplings; a solution id
        // may only ever resolve through its own type.
        MappingService::init()
            ->from($this->import(self::SOLUTION_ID))
            ->sync(
                [MeasureApplication::findByShort('cavity-wall-insulation')],
                MappingType::MEASURE_APPLICATION_MEASURE_CATEGORY->value,
            );

        $this->assertNull($this->measures->shortFor(self::SOLUTION_ID));
    }

    public function test_a_coupling_can_be_pointed_at_another_measure(): void
    {
        // What changing a coupling in the admin comes down to.
        $this->couple(self::SOLUTION_ID, 'cavity-wall-insulation');
        $this->couple(self::SOLUTION_ID, 'facade-wall-insulation');

        $this->assertSame('facade-wall-insulation', $this->measures->shortFor(self::SOLUTION_ID));
    }

    public function test_a_coupling_is_for_one_product_only(): void
    {
        // One solution, one measure. Grouping products by the kind in their id is something the
        // coupling screen offers; making the lookup read that format would tie it to a grammar
        // SmartTwin has never documented.
        $this->couple(self::SOLUTION_ID, 'cavity-wall-insulation');
        $this->import('Insulate Facade Cavity');
        $this->import('Insulate Facade Cavity|SmartTwin:Cavity_Insulation_Mineral_Wool');

        $this->assertNull($this->measures->shortFor('Insulate Facade Cavity'));
        $this->assertNull($this->measures->shortFor('Insulate Facade Cavity|SmartTwin:Cavity_Insulation_Mineral_Wool'));
    }

    public function test_several_products_can_lead_to_the_same_measure(): void
    {
        // Which is how a kind gets covered: a row per product, all pointing at one measure.
        $this->couple(self::SOLUTION_ID, 'cavity-wall-insulation');
        $this->couple('Insulate Facade Cavity|SmartTwin:Cavity_Insulation_Mineral_Wool', 'cavity-wall-insulation');

        $this->assertSame('cavity-wall-insulation', $this->measures->shortFor(self::SOLUTION_ID));
        $this->assertSame(
            'cavity-wall-insulation',
            $this->measures->shortFor('Insulate Facade Cavity|SmartTwin:Cavity_Insulation_Mineral_Wool'),
        );
    }

    public function test_an_empty_id_resolves_to_nothing(): void
    {
        $this->assertNull($this->measures->shortFor(''));
    }
}
