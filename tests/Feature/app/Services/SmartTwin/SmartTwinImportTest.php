<?php

namespace Tests\Feature\app\Services\SmartTwin;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\AdviceSource;
use App\Enums\GlassType;
use App\Enums\MappingType;
use App\Enums\SmartTwin\EventType;
use App\Enums\SmartTwin\MappingStatus;
use App\Enums\SmartTwin\MappingTarget;
use App\Helpers\Cooperation\Tool\SmallMeasureHelper;
use App\Jobs\SmartTwin\Out\GetBuildingData;
use App\Models\Building;
use App\Models\BuildingFeature;
use App\Models\BuildingHeating;
use App\Models\BuildingRoofType;
use App\Models\EnergyLabel;
use App\Models\InputSource;
use App\Models\MeasureApplication;
use App\Models\Municipality;
use App\Models\RoofType;
use App\Models\Step;
use App\Models\ToolQuestion;
use App\Models\User;
use App\Models\UserActionPlanAdvice;
use App\Services\ExecutedAdviceService;
use App\Services\MappingService;
use App\Services\SmartTwin\DwellingRows;
use App\Services\SmartTwin\HouseData;
use App\Services\SmartTwin\Mapping\FilledQuestions;
use App\Services\SmartTwin\Mapping\Mappers\ElementValues;
use App\Services\SmartTwin\Mapping\MappingReport;
use App\Services\SmartTwin\SmartTwinLabels;
use App\Services\SmartTwin\SmartTwinService;
use App\Services\ToolQuestionService;
use App\Services\UserActionPlanAdviceService;
use App\Services\Verbeterjehuis\RegulationService;
use App\Services\Verbeterjehuis\Verbeterjehuis;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * A whole import through the real mappers, on a response cut down from the first example dossier:
 * one facade, a pitched and a flat roof, a floor with a crawlspace, and solutions for the floor and
 * both roofs. The facade improves without a solution and the floor has a solution without
 * improving — the two disagreements that dossier really has.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class SmartTwinImportTest extends TestCase
{
    use RefreshDatabase;
    use CouplesSolutions;


    private const FLOOR = 'Insulate Ground Floor|SmartTwin:Ground_Floor_Insulation_PUR_100';
    private const FLAT_ROOF = 'Insulate Flat Roof Outside|SmartTwin:Flat_Roof_Exterior_Insulation_PIR_100';
    private const PITCHED_ROOF = 'Insulate Pitched Roof Inside|SmartTwin:Pitched_Roof_Interior_Insulation_PIR_120';

    private Building $building;
    private InputSource $coach;
    private InputSource $master;

    protected function setUp(): void
    {
        parent::setUp();

        $this->building = User::first()->building;
        // The seeded cooperation stays out of SmartTwin, as the column default has it. Whether
        // SmartTwin plays a part is left to SMARTTWIN_ENABLED, per test.
        User::first()->cooperation->update(['smarttwin_enabled' => true]);
        $this->coach = InputSource::findByShort(InputSource::COACH_SHORT);
        $this->master = InputSource::findByShort(InputSource::MASTER_SHORT);

        $this->couple(self::FLOOR, 'floor-insulation');
        $this->couple(self::FLAT_ROOF, 'roof-insulation-flat-current');
        $this->couple(self::PITCHED_ROOF, 'roof-insulation-pitched-inside');
    }

    private function roof(int $inclination, float $area, float $rcValue, string $id): array
    {
        return ['inclination' => $inclination, 'orientation' => 2, 'windows' => [], 'area' => $area, 'id' => "a-{$id}", 'description' => '',
                'roofs' => [['roofType' => 0, 'insulationInConstruction' => false, 'insulationInterior' => false,
                             'insulationExterior' => true, 'insulationThickness' => 0, 'rcValue' => $rcValue,
                             'area' => $area, 'id' => $id, 'description' => '']]];
    }

    private function section(float $facadeRc, float $pitchedRc, ?float $flatRc): array
    {
        $roofs = [$this->roof(47, 39.75, $pitchedRc, 'pitched')];

        if (! is_null($flatRc)) {
            $roofs[] = $this->roof(1, 30.73, $flatRc, 'flat');
        }

        return ['properties' => [
            'roofAssemblies'   => $roofs,
            'facadeAssemblies' => [[
                'inclination' => 90, 'orientation' => 6, 'windows' => [], 'doors' => [], 'panels' => [], 'area' => 57.21, 'id' => 'fa',
                'description' => '', 'facades' => [['cavityThickness' => null, 'facadeType' => 1, 'insulationThickness' => 0,
                    'insulationInConstruction' => true, 'insulationInterior' => false, 'insulationExterior' => false,
                    'rcValue' => $facadeRc, 'area' => 40.98, 'id' => 'facade', 'description' => '']],
            ]],
            'floorAssemblies' => [[
                'floors' => [['floorType' => 2, 'insulationInConstruction' => false, 'insulationInterior' => false,
                    'insulationExterior' => true, 'rcValue' => 0.52, 'insulationThickness' => 0, 'cavity' => false,
                    'thermoPillows' => 0, 'area' => 58.12, 'id' => 'floor', 'description' => '']],
                'crawlspaces' => [['floorInsulation' => 0, 'floorRbf' => 0, 'floorRbw' => 0, 'heightAboveGroundLevel' => -0.5,
                    'ventilation' => true, 'area' => 0, 'id' => 'crawlspace', 'description' => '']],
                'area' => 58.12, 'id' => 'fl', 'description' => '',
            ]],
        ]];
    }

    private function solution(string $id, float $cost): array
    {
        return ['id' => $id, 'name' => $id, 'details' => [['id' => 'thickness', 'displayName' => 'Dikte', 'value' => 100, 'unit' => 'mm']],
                'adviceSolutionCost' => ['totalCostWithTax' => $cost, 'additionalCosts' => [], 'exceptionalCosts' => [],
                    'primaryCosts' => [['code' => 'X', 'title' => 'X', 'description' => '', 'quantity' => 1, 'unit' => 'pst', 'costWithTax' => $cost]]]];
    }

    private function response(bool $withFlatRoof = true): array
    {
        $solutions = [$this->solution(self::FLOOR, 3613.26), $this->solution(self::PITCHED_ROOF, 3149.77)];
        if ($withFlatRoof) {
            $solutions[] = $this->solution(self::FLAT_ROOF, 8446.54);
        }

        $scenario = $this->section(2.58, 4.79, $withFlatRoof ? 4.22 : null);
        $scenario['solutions'] = $solutions;
        $scenario['totalCostWithTax'] = 15209.57;
        $scenario['energyCostSavingsPerMonth'] = 35;
        // As in the first response with a subsidy (dossier 100271): one scheme, many decimals.
        $scenario['totalSubsidy'] = 6853.749263548063;
        $scenario['subsidies'] = [['name' => 'ISDE', 'amount' => 6853.749263548063]];

        $current = $this->section(1.3, 1.3, $withFlatRoof ? 1.3 : null);
        $current['calculationResult'] = ['energyConsumptionGas' => 1623.6915, 'energyLabel' => 'C'];
        $scenario['calculationResult'] = ['energyConsumptionGas' => 1339.7759, 'energyLabel' => 'B'];

        return [
            'current'   => $current,
            'scenario'  => $scenario,
            'solutions' => [],
        ];
    }

    private function import(array $response): MappingReport
    {
        return app(SmartTwinService::class)->processResults($this->building, $response, EventType::COACH_SCAN_FINISHED);
    }

    private function roofRow(string $shape, InputSource $inputSource): ?BuildingRoofType
    {
        return BuildingRoofType::allInputSources()
            ->where('building_id', $this->building->id)
            ->where('input_source_id', $inputSource->id)
            ->where('roof_type_id', RoofType::findByShort($shape)->id)
            ->first();
    }

    private function answer(string $short, ?InputSource $inputSource = null): mixed
    {
        return $this->building->getAnswer($inputSource ?? $this->master, ToolQuestion::findByShort($short));
    }

    private function advices(): array
    {
        return UserActionPlanAdvice::withoutGlobalScopes()
            ->where('user_id', $this->building->user_id)
            ->where('input_source_id', $this->master->id)
            ->where('user_action_plan_advisable_type', MeasureApplication::class)
            ->get()
            ->mapWithKeys(fn (UserActionPlanAdvice $a) => [MeasureApplication::find($a->user_action_plan_advisable_id)->short => $a])
            ->all();
    }

    /**
     * As in dossier 100211: double and single glass in wooden frames, uninsulated doors. The sleeping
     * rooms get the glass of the living rooms; the page shows it once.
     */
    public function test_windows_and_doors_land_in_the_dossier_and_on_the_house_data_page(): void
    {
        $window = fn (float $area, int $glassType) => ['frameType' => 0, 'frameMaterial' => 0, 'glassType' => $glassType,
            'glassArea' => 0, 'uValue' => 2.9, 'area' => $area, 'id' => uniqid(), 'description' => 'Kozijn'];

        $response = $this->response();
        $response['current']['properties']['facadeAssemblies'][0]['windows'] = [$window(15.48, 4), $window(12.09, 5)];
        $response['current']['properties']['facadeAssemblies'][0]['doors'] = [
            ['insulationInConstruction' => false, 'uValue' => 3.4, 'area' => 10.92, 'id' => 'door', 'description' => 'Deur'],
        ];

        $this->import($response);

        $levels = app(ElementValues::class);
        $this->assertSame($levels->idForOrder('living-rooms-windows', GlassType::DOUBLE->value), (int) $this->answer('current-living-rooms-windows'));
        $this->assertSame($levels->idForOrder('sleeping-rooms-windows', GlassType::DOUBLE->value), (int) $this->answer('current-sleeping-rooms-windows'));
        $this->assertSame($levels->idForOrder('frames', 5), (int) $this->answer('frame-type'));
        $this->assertEquals(27.57, $this->answer('total-window-surface'));
        $this->assertEquals(10.92, $this->answer('total-door-surface'));
        $this->assertSame('not-insulated', $this->answer('door-quality'));

        // The row is the dossier; the lines under it SmartTwin's windows per side, glass type and frame.
        $side = ucfirst(SmartTwinLabels::orientation($response['current']['properties']['facadeAssemblies'][0]['orientation']));
        $parts = HouseData::for($this->building->fresh())->building;
        $this->assertSame(['Hout', 'Dubbelglas', '27,6 m²'], [$parts['windows']['execution'], $parts['windows']['quality'], $parts['windows']['area']]);
        $this->assertSame([
            ['name' => $side, 'execution' => 'Hout', 'quality' => 'Dubbelglas', 'area' => '15,5 m²'],
            ['name' => $side, 'execution' => 'Hout', 'quality' => 'Enkelglas', 'area' => '12,1 m²'],
        ], $parts['windows']['lines']);
        $this->assertSame(['Ongeïsoleerd', '10,9 m²'], [$parts['doors']['quality'], $parts['doors']['area']]);
        $this->assertCount(1, $parts['doors']['lines']);
        $this->assertNotNull($parts['doors']['lines'][0]['name']);
        $this->assertSame('10,9 m²', $parts['doors']['lines'][0]['area']);
        $this->assertArrayNotHasKey('panels', $parts);
    }

    /**
     * As in dossier 100211: a free standing gas stove, a gas hot water device, natural ventilation,
     * and after the advice an outside air heat pump. Plus solar panels and no cooling.
     */
    public function test_the_installations_land_in_the_dossier_and_on_the_house_data_page(): void
    {
        $response = $this->response();
        $response['current']['properties']['heatingSystems'] = [['individualInstallation' => true, 'emitterType' => 0,
            'description' => 'klimaatsysteem verwarming', 'id' => 'hs', 'generators' => [
                ['energyCarrier' => 1, 'generatorType' => 0, 'heatPumpSource' => 0, 'heatPumpSourceSystem' => 0, 'description' => 'gaskachel vrijstaand', 'id' => 'g'],
            ]]];
        $response['current']['properties']['hotWaterSystems'] = [['individualInstallation' => true, 'generatorType' => 9, 'cwClass' => 4,
            'isCombiDevice' => false, 'showerHeatRecoveryPresent' => true, 'storageVesselPresent' => false, 'description' => '', 'id' => 'hw']];
        $response['current']['properties']['ventilationSystems'] = [['systemType' => 'A1', 'hasHeatRecovery' => false, 'description' => 'Natuurlijke toe- en afvoer', 'id' => 'v']];
        $response['current']['properties']['pvSystems'] = [['panelType' => 1, 'numberOfPanels' => 9, 'panelIntegration' => 2, 'surfaceArea' => 14.7015,
            'wattPeakPerM2' => 165, 'inclination' => 0, 'orientation' => 0, 'description' => '', 'id' => 'pv']];
        $response['current']['properties']['coolingSystems'] = [];
        $response['scenario']['properties']['heatingSystems'] = [['individualInstallation' => true, 'emitterType' => 1,
            'description' => '', 'id' => 'hs', 'generators' => [
                ['energyCarrier' => 0, 'generatorType' => 6, 'heatPumpSource' => 4, 'heatPumpSourceSystem' => 0, 'description' => 'Combiwarmtepomp buitenlucht', 'id' => 'g'],
            ]]];

        $this->import($response);

        // A local heater has an option only SmartTwin gives (HD-21).
        $this->assertEquals(['local-heating'], $this->answer('heat-source'));
        $this->assertNull($this->answer('heat-source-other'));
        $this->assertEquals(['hr-boiler'], $this->answer('heat-source-warm-tap-water'));
        $this->assertSame('full-heat-pump-outside-air', $this->answer('new-heat-pump-type'));
        $this->assertSame(app(ElementValues::class)->serviceValueIdForOrder('house-ventilation', 1), (int) $this->answer('ventilation-type'));
        $this->assertSame('yes', $this->answer('has-solar-panels'));
        $this->assertSame(2426, (int) $this->answer('total-installed-power'));
        $this->assertEquals(['none'], $this->answer('cooling-type'));

        $installations = HouseData::for($this->building->fresh())->installations;
        $answers = fn (string $part) => array_column($installations[$part]['properties'], 'answer');

        $this->assertSame('Lokale verwarming', $installations['heating']['summary']);
        $this->assertSame('Gasketel', $installations['hot-water']['summary']);
        $this->assertSame('Natuurlijke ventilatie', $installations['ventilation']['summary']);
        $this->assertSame(['Natuurlijke ventilatie', 'Nee'], $answers('ventilation'));
        $this->assertSame('9 panelen, 2.426 Wp', $installations['pv']['summary']);
        $this->assertContains('horizontaal', $answers('pv'));
        // A line per system, from SmartTwin's description of the dwelling.
        $this->assertSame(['9 panelen, 2.426 Wp, horizontaal, 0°'], $installations['pv']['lines']);
        $this->assertSame('Geen koeling', $installations['cooling']['summary']);
        $this->assertArrayNotHasKey('solar-thermal', $installations);
    }

    public function test_the_roof_lands_per_shape_with_its_decimals(): void
    {
        $this->import($this->response());

        $this->assertEqualsWithDelta(39.75, (float) $this->roofRow('pitched', $this->master)?->roof_surface, 0.001);
        $this->assertEqualsWithDelta(30.73, (float) $this->roofRow('flat', $this->master)?->roof_surface, 0.001);
        $this->assertEqualsCanonicalizing(
            [RoofType::findByShort('pitched')->id, RoofType::findByShort('flat')->id],
            $this->answer('current-roof-types'),
        );
    }

    public function test_each_shape_keeps_its_own_insulation_level(): void
    {
        // Saving the level of the whole roof copies it onto every shape row, so the shapes have to be
        // written after it. Pitched at Rc 1,3 is Matig, flat at 0,2 is Geen, and the whole roof
        // weighs out at 0,82: Slecht.
        $response = $this->response();
        $response['current']['properties']['roofAssemblies'][1]['roofs'][0]['rcValue'] = 0.2;

        $this->import($response);

        $levels = app(ElementValues::class);
        $this->assertSame($levels->idFor('roof-insulation', 4), $this->roofRow('pitched', $this->master)->element_value_id);
        $this->assertSame($levels->idFor('roof-insulation', 2), $this->roofRow('flat', $this->master)->element_value_id);
        $this->assertSame($levels->idFor('roof-insulation', 3), (int) $this->answer('current-roof-insulation'));
    }

    public function test_a_second_scan_without_the_flat_roof_removes_it_here_and_in_master(): void
    {
        $this->import($this->response());
        $this->import($this->response(withFlatRoof: false));

        $this->assertNull($this->roofRow('flat', $this->coach));
        $this->assertNull($this->roofRow('flat', $this->master));
        $this->assertNotNull($this->roofRow('pitched', $this->master));
    }

    public function test_the_package_replaces_the_action_plan_and_starts_in_to_do(): void
    {
        $this->import($this->response());

        $advices = $this->advices();

        $this->assertEqualsCanonicalizing(
            ['floor-insulation', 'roof-insulation-pitched-inside', 'roof-insulation-flat-current'],
            array_keys($advices),
        );

        foreach ($advices as $short => $advice) {
            $this->assertSame(AdviceSource::SMART_TWIN, $advice->source, $short);
            // Rc 1,3 counts as insulated on the roof scale; the package still starts in to-do.
            $this->assertSame(UserActionPlanAdviceService::CATEGORY_TO_DO, $advice->category, $short);
        }
    }

    public function test_each_package_card_asks_verbeterjehuis_what_regulations_it_has(): void
    {
        $municipality = Municipality::factory()->create();
        $this->building->update(['municipality_id' => $municipality->id]);
        MappingService::init()->from($municipality)
            ->sync([['Id' => '1', 'Name' => 'Testgemeente']], MappingType::MUNICIPALITY_VBJEHUIS->value);
        MappingService::init()->from(MeasureApplication::findByShort('floor-insulation'))->sync([['Value' => 'floor']]);
        MappingService::init()->from(MeasureApplication::findByShort('roof-insulation-pitched-inside'))->sync([['Value' => 'roof']]);

        $regulation = fn (string $type, array $tags) => [
            'Type'        => $type,
            'TargetGroup' => 'Woningeigenaar',
            'Tags'        => array_map(fn (string $tag) => ['Value' => $tag], $tags),
        ];
        $this->mock(Verbeterjehuis::class, fn (MockInterface $mock) => $mock->shouldReceive('regulation->search')->andReturn([
            $regulation(RegulationService::LOAN, ['floor', 'roof']),
            $regulation(RegulationService::SUBSIDY, ['floor']),
        ]));

        $this->import($this->response());

        $advices = $this->advices();

        $this->assertTrue($advices['floor-insulation']->subsidy_available);
        $this->assertTrue($advices['floor-insulation']->loan_available);
        $this->assertFalse($advices['roof-insulation-pitched-inside']->subsidy_available);
        $this->assertTrue($advices['roof-insulation-pitched-inside']->loan_available);
    }

    public function test_an_externally_advised_measure_becomes_a_package_card_like_any_other(): void
    {
        // Sun blinds as the catalogue names them, vacuum glass as a coach's advice does.
        $sunBlinds = 'Install Sun Blinds|SmartTwin:Screens';
        $vacuumGlass = 'Replace Glass|SmartTwin:Glass_Vacuum_Glass';
        $this->couple($sunBlinds, 'sun-shading');
        $this->couple($vacuumGlass, 'vacuum-glass-only');

        $response = $this->response();
        $response['scenario']['solutions'][] = $this->solution($sunBlinds, 2150.5);
        $response['scenario']['solutions'][] = $this->solution($vacuumGlass, 6400.25);

        $this->import($response);

        $advices = $this->advices();

        foreach (['sun-shading' => 2150.5, 'vacuum-glass-only' => 6400.25] as $short => $costs) {
            $this->assertArrayHasKey($short, $advices);
            $this->assertSame(AdviceSource::SMART_TWIN, $advices[$short]->source, $short);
            $this->assertSame(UserActionPlanAdviceService::CATEGORY_TO_DO, $advices[$short]->category, $short);
            $this->assertEquals($costs, $advices[$short]->costs['to'], $short);
        }

        // Sun shading works on no element: only the product. The glazing works on the windows.
        $sunShading = $advices['sun-shading']->smartTwinDetails();
        $this->assertSame($sunBlinds, $sunShading->solutions[0]['id']);
        $this->assertSame([], $sunShading->elements);
        $this->assertSame(['windows'], array_keys($advices['vacuum-glass-only']->smartTwinDetails()->elements));
    }

    public function test_lt_radiators_become_a_package_card_by_their_product(): void
    {
        // As a coach's advice names them. Only the product says LT: to the dwelling a radiator is a
        // radiator, here coming in where a gas stove had no emitter.
        $radiators = 'Replace Radiator|SmartTwin:Heat_Release_LT_Radiators';
        $this->couple($radiators, 'low-temperature-radiators');

        $response = $this->response();
        $response['current']['properties']['heatingSystems'] = [['emitterType' => 0, 'generators' => [], 'id' => 'hs']];
        $response['scenario']['properties']['heatingSystems'] = [['emitterType' => 1, 'generators' => [], 'id' => 'hs']];
        $response['scenario']['solutions'][] = $this->solution($radiators, 6093.144244);

        $this->import($response);

        $advices = $this->advices();

        $this->assertArrayHasKey('low-temperature-radiators', $advices);
        $this->assertSame(AdviceSource::SMART_TWIN, $advices['low-temperature-radiators']->source);
        $this->assertSame(UserActionPlanAdviceService::CATEGORY_TO_DO, $advices['low-temperature-radiators']->category);
        $this->assertEquals(6093.144244, $advices['low-temperature-radiators']->costs['to']);

        $details = $advices['low-temperature-radiators']->smartTwinDetails();
        $this->assertSame($radiators, $details->solutions[0]['id']);
        $this->assertSame(['heating', 'hot-water'], array_keys($details->elements));
        $this->assertSame(0, $details->elements['heating']['before']['summary']['emitter_type']);
        $this->assertSame(1, $details->elements['heating']['after']['summary']['emitter_type']);
    }

    public function test_the_insulated_door_becomes_a_package_card_on_the_doors(): void
    {
        // The id is made up, as no response with a door solution has been seen yet.
        $door = 'Replace Door|SmartTwin:Insulated_Door';
        $this->couple($door, 'replace-door-insulated');

        $response = $this->response();
        $response['scenario']['solutions'][] = $this->solution($door, 1850.75);

        $this->import($response);

        $advices = $this->advices();

        $this->assertArrayHasKey('replace-door-insulated', $advices);
        $this->assertSame(AdviceSource::SMART_TWIN, $advices['replace-door-insulated']->source);
        $this->assertSame(UserActionPlanAdviceService::CATEGORY_TO_DO, $advices['replace-door-insulated']->category);
        $this->assertEquals(1850.75, $advices['replace-door-insulated']->costs['to']);
        $this->assertSame(['doors'], array_keys($advices['replace-door-insulated']->smartTwinDetails()->elements));
    }

    public function test_each_package_card_carries_its_smarttwin_details_into_master(): void
    {
        $this->import($this->response());

        $floor = $this->advices()['floor-insulation']->smartTwinDetails();
        $flatRoof = $this->advices()['roof-insulation-flat-current']->smartTwinDetails();

        $this->assertSame(self::FLOOR, $floor->solutions[0]['id']);
        $this->assertSame(['floor', 'crawlspace'], array_keys($floor->elements));
        // The scenario leaves the floor alone, as in the example dossier.
        $this->assertNull($floor->elements['floor']['after']);

        $this->assertSame('flat', $flatRoof->elements['roof']['shape']);
        $this->assertEqualsWithDelta(30.73, $flatRoof->elements['roof']['insulated_area'], 0.001);
    }

    public function test_the_package_is_recorded_with_what_smarttwin_calculated_for_it(): void
    {
        $report = $this->import($this->response());

        // The subsidy is claimed, so the report says where it went instead of listing it as unmapped.
        $subsidyStatuses = collect($report->entries())
            ->filter(fn ($entry) => str_starts_with($entry->leaf->path, 'scenario.subsidies') || 'scenario.totalSubsidy' === $entry->leaf->path)
            ->map(fn ($entry) => $entry->status)
            ->unique()
            ->values()
            ->all();
        $this->assertSame([MappingStatus::SKIPPED], $subsidyStatuses);

        $package = $this->building->smartTwinPackage()->first();

        $this->assertEqualsCanonicalizing(
            array_map(fn (UserActionPlanAdvice $a) => $a->user_action_plan_advisable_id, array_values($this->advices())),
            $package->measure_application_ids,
        );
        $this->assertEqualsWithDelta(283.92, $package->gasSavings(), 0.001);
        $this->assertSame('B', $package->labelAfter());
        $this->assertEqualsWithDelta(15209.57, (float) $package->total_cost_with_tax, 0.001);
        // In cents: decimal(10,2), and the subsidy per scheme the same.
        $this->assertSame('6853.75', $package->fresh()->total_subsidy);
        $this->assertSame([['name' => 'ISDE', 'amount' => 6853.75]], $package->fresh()->subsidies);
        $this->assertTrue($package->isIntactFor($package->measure_application_ids));
        // With SmartTwin's description of the dwelling as it is, for "Gegevens woning bekijken".
        // Equal, not same: MySQL orders the keys of a JSON column itself.
        $this->assertEquals($this->response()['current']['properties'], $package->fresh()->current_properties);
    }

    /**
     * The facade, roof and floor rows of "Gegevens woning bekijken" are the dossier; the lines under
     * them SmartTwin's parts, with their construction, Rc value and surface (H1, H2).
     */
    public function test_the_house_data_page_shows_smarttwins_parts_under_each_row(): void
    {
        $this->import($this->response());

        $parts = HouseData::for($this->building->fresh())->building;

        foreach (['facade', 'roof', 'floor'] as $part) {
            $this->assertNotEmpty($parts[$part]['lines'], $part);
            foreach ($parts[$part]['lines'] as $line) {
                $this->assertNotNull($line['execution'], $part);
                $this->assertMatchesRegularExpression('/^Rc \d+,\d{2} m²K\/W$/', $line['quality'], $part);
                $this->assertMatchesRegularExpression('/ m²$/', $line['area'], $part);
            }
        }

        // The roof by shape and construction; its row adds the shapes up.
        $this->assertSame('Hellend dak, Plat dak', $parts['roof']['execution']);
        $this->assertSame('70,5 m²', $parts['roof']['area']);
        $this->assertStringStartsWith('Hellend dak, ', $parts['roof']['lines'][0]['execution']);
    }

    public function test_a_second_scan_replaces_the_package(): void
    {
        $this->import($this->response());
        $this->import($this->response(withFlatRoof: false));

        $this->assertEqualsCanonicalizing(['floor-insulation', 'roof-insulation-pitched-inside'], array_keys($this->advices()));
    }

    public function test_the_answers_follow_the_properties_whatever_the_solutions_say(): void
    {
        $report = $this->import($this->response());

        // The facade improves without a solution; its surface is written anyway.
        $this->assertEqualsWithDelta(40.98, (float) $this->answer('insulation-wall-surface'), 0.001);
        // The floor has a solution but does not improve; nothing is made up for it.
        $this->assertNull($this->answer('insulation-floor-surface'));
        $this->assertSame('yes', $this->answer('has-crawlspace'));

        $this->assertSame(2, $report->counts()[MappingStatus::SPEC_VIOLATION->value]);
    }

    /**
     * A dwelling with a well insulated cavity wall and pitched roof, for which SmartTwin advises only
     * the floor.
     */
    private function wellInsulatedResponse(float $facadeRc = 3.5): array
    {
        $current = $this->section($facadeRc, 3.5, null);
        $current['calculationResult'] = ['energyConsumptionGas' => 1200.0, 'energyLabel' => 'B'];

        $scenario = $this->section($facadeRc, 3.5, null);
        $scenario['solutions'] = [$this->solution(self::FLOOR, 3613.26)];
        $scenario['calculationResult'] = ['energyConsumptionGas' => 1100.0, 'energyLabel' => 'A'];

        return ['current' => $current, 'scenario' => $scenario, 'solutions' => []];
    }

    /**
     * @return array<string, string> Category by measure short, from master.
     */
    private function columns(): array
    {
        return collect($this->advices())->map(fn (UserActionPlanAdvice $advice) => $advice->category)->sort()->all();
    }

    public function test_what_is_good_and_not_advised_lands_in_order(): void
    {
        $this->import($this->wellInsulatedResponse());

        $this->assertSame([
            'cavity-wall-insulation'         => UserActionPlanAdviceService::CATEGORY_COMPLETE,
            'floor-insulation'               => UserActionPlanAdviceService::CATEGORY_TO_DO,
            'roof-insulation-pitched-inside' => UserActionPlanAdviceService::CATEGORY_COMPLETE,
        ], collect($this->columns())->sortKeys()->all());

        $inOrder = $this->advices()['cavity-wall-insulation'];
        $this->assertSame(AdviceSource::SMART_TWIN, $inOrder->source);
        $this->assertNull($inOrder->costs['to']);
        // Not part of the package SmartTwin calculated.
        $this->assertSame([MeasureApplication::findByShort('floor-insulation')->id], $this->building->smartTwinPackage()->first()->measure_application_ids);
    }

    /**
     * A well insulated dwelling with windows of one glass type, now and after the advice.
     */
    private function glazedResponse(int $glassType): array
    {
        $response = $this->wellInsulatedResponse();
        $windows = [['frameType' => 0, 'frameMaterial' => 0, 'glassType' => $glassType, 'glassArea' => 0,
                     'uValue' => 1.8, 'area' => 12.5, 'id' => 'window', 'description' => 'Kozijn 0']];

        foreach (['current', 'scenario'] as $section) {
            $response[$section]['properties']['facadeAssemblies'][0]['windows'] = $windows;
        }

        return $response;
    }

    /** @return array<int, string> The glass measures in "In orde", from master. */
    private function glassInOrder(): array
    {
        return collect($this->advices())
            ->filter(fn (UserActionPlanAdvice $advice, string $short) => UserActionPlanAdviceService::CATEGORY_COMPLETE === $advice->category
                && 'insulated-glazing' === MeasureApplication::findByShort($short)->step->short)
            ->keys()
            ->values()
            ->all();
    }

    /**
     * Glass from HR is in order, and its card is the measure naming the glass the dwelling has
     * (decision 2026-11-07-smarttwin-glasmapping). SmartTwin's glassType codes.
     */
    public function test_glass_from_hr_lands_in_order_as_what_the_dwelling_has(): void
    {
        $expected = [
            0 => ['hr3p-frames'],        // triple
            1 => ['hrpp-glass-only'],    // HR++
            2 => ['hr-plus-glass-only'], // HR+
            3 => ['hr-glass-only'],      // HR
            4 => [],                     // double
            5 => [],                     // single
            6 => ['vacuum-glass-only'],  // vacuum
        ];

        foreach ($expected as $glassType => $cards) {
            $this->import($this->glazedResponse($glassType));

            $this->assertSame($cards, $this->glassInOrder(), "glassType {$glassType}");
        }

        $this->assertSame('Vacuümglas', MeasureApplication::findByShort('vacuum-glass-only')->getTranslation('measure_name', 'nl'));
    }

    public function test_glass_smart_twin_advises_is_not_in_order(): void
    {
        $vacuumGlass = 'Replace Glass|SmartTwin:Glass_Vacuum_Glass';
        $this->couple($vacuumGlass, 'vacuum-glass-only');

        $response = $this->glazedResponse(1); // HR++
        $response['scenario']['solutions'][] = $this->solution($vacuumGlass, 6400.25);

        $this->import($response);

        $this->assertSame([], $this->glassInOrder());
        $this->assertSame(UserActionPlanAdviceService::CATEGORY_TO_DO, $this->advices()['vacuum-glass-only']->category);
    }

    public function test_a_door_smart_twin_advises_leaves_the_glass_in_order(): void
    {
        $door = 'Replace Door|SmartTwin:Insulated_Door';
        $this->couple($door, 'replace-door-insulated');

        $response = $this->glazedResponse(1); // HR++
        $response['scenario']['solutions'][] = $this->solution($door, 1850.75);

        $this->import($response);

        $this->assertSame(['hrpp-glass-only'], $this->glassInOrder());
    }

    public function test_reasonable_insulation_is_not_in_order(): void
    {
        // Redelijke isolatie: worth improving, so no card, even though SmartTwin does not advise it.
        $this->import($this->wellInsulatedResponse(facadeRc: 2.5));

        $this->assertArrayNotHasKey('cavity-wall-insulation', $this->advices());
    }

    public function test_an_import_without_advice_adds_no_cards_either(): void
    {
        $response = $this->wellInsulatedResponse();
        $response['scenario']['solutions'] = [];

        $this->import($response);

        $this->assertSame([], $this->advices());
    }

    /**
     * A well insulated dwelling with these installations now, and the same after the advice.
     *
     * @param  array<string, array<int, array<string, mixed>>>  $installations  By the response's list.
     */
    private function installedResponse(array $installations, array $extraSolutions = []): array
    {
        $response = $this->wellInsulatedResponse();
        $response['current']['properties'] = [...$response['current']['properties'], ...$installations];
        $response['scenario']['properties'] = [...$response['scenario']['properties'], ...$installations];
        array_push($response['scenario']['solutions'], ...$extraSolutions);

        return $response;
    }

    private function heatingSystem(array ...$generators): array
    {
        return ['individualInstallation' => true, 'emitterType' => 1, 'description' => '', 'id' => uniqid(), 'generators' => array_map(
            fn (array $generator) => ['energyCarrier' => $generator[1], 'generatorType' => $generator[0], 'heatPumpSource' => $generator[2] ?? 0,
                                      'heatPumpSourceSystem' => 0, 'description' => '', 'id' => uniqid()],
            $generators,
        )];
    }

    private function ventilationSystem(string $type, bool $heatRecovery): array
    {
        return ['systemType' => $type, 'hasHeatRecovery' => $heatRecovery, 'description' => '', 'id' => uniqid()];
    }

    /** @return array<int, string> The installation measures in "In orde", from master. */
    private function installationsInOrder(): array
    {
        $building = ['wall-insulation', 'floor-insulation', 'roof-insulation', 'insulated-glazing'];

        return collect($this->advices())
            ->filter(fn (UserActionPlanAdvice $advice, string $short) => UserActionPlanAdviceService::CATEGORY_COMPLETE === $advice->category
                && ! in_array(MeasureApplication::findByShort($short)->step->short, $building, true))
            ->keys()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Dossier 100281 (HD-21): an outside air combi heat pump with an electric backup heater, a shower
     * heat recovery unit, balanced ventilation SmartTwin says has no heat recovery, and six panels.
     * SmartTwin advised crack sealing and an induction hob.
     */
    public function test_installations_smart_twin_does_not_advise_land_in_order_as_in_dossier_100281(): void
    {
        $hob = 'Replace Stove|SmartTwin:Stove_Induction_Stove';
        $this->couple($hob, 'induction-hob');
        $this->answerAsResident('cook-type', 'gas');

        $this->import($this->installedResponse([
            'heatingSystems'     => [$this->heatingSystem([6, 0, 4], [13, 0])],
            'hotWaterSystems'    => [['individualInstallation' => true, 'generatorType' => 15, 'cwClass' => 0, 'isCombiDevice' => true,
                                      'showerHeatRecoveryPresent' => true, 'storageVesselPresent' => false, 'description' => '', 'id' => 'hw']],
            'ventilationSystems' => [$this->ventilationSystem('D2', false)],
            'pvSystems'          => [['panelType' => 1, 'numberOfPanels' => 6, 'panelIntegration' => 2, 'surfaceArea' => 9.801,
                                      'wattPeakPerM2' => 165, 'inclination' => 45, 'orientation' => 4, 'description' => '', 'id' => 'pv']],
        ], [$this->solution($hob, 1086.74)]));

        $this->assertSame(
            ['full-heat-pump-outside-air', 'shower-heat-recovery', 'solar-panels-place-replace'],
            $this->installationsInOrder(),
        );
        $this->assertSame(UserActionPlanAdviceService::CATEGORY_TO_DO, $this->advices()['induction-hob']->category);
        $this->assertSame(AdviceSource::SMART_TWIN, $this->advices()['shower-heat-recovery']->source);
    }

    public function test_heat_generators_in_order_get_the_card_of_what_the_dwelling_has(): void
    {
        $expected = [
            'district heating'               => [[$this->heatingSystem([5, 6])], ['district-heating-connect']],
            'biomass'                        => [[$this->heatingSystem([11, 5])], ['biomass-boiler']],
            // Dossier 100279 (HD-26): a biomass combi boiler, sent as a central device on biomass.
            'biomass combi boiler'           => [[$this->heatingSystem([13, 5])], ['biomass-boiler']],
            'hybrid on outside air'          => [[$this->heatingSystem([6, 0, 4], [5, 1])], ['hybrid-heat-pump-outside-air']],
            // Only SmartTwin gives these heat pumps; they get the nearest card.
            'hybrid on ground heat'          => [[$this->heatingSystem([6, 0, 1], [5, 1])], ['hybrid-heat-pump-outside-air']],
            'full on groundwater'            => [[$this->heatingSystem([6, 0, 2])], ['full-heat-pump-ground-heat']],
            'full on ventilation air'        => [[$this->heatingSystem([6, 0, 5])], ['full-heat-pump-outside-air']],
            'a gas boiler is not in order'   => [[$this->heatingSystem([5, 1])], []],
            'a local heater is not in order' => [[$this->heatingSystem([0, 1])], []],
        ];

        foreach ($expected as $case => [$heating, $cards]) {
            $this->import($this->installedResponse(['heatingSystems' => $heating]));

            $this->assertSame($cards, $this->installationsInOrder(), $case);
        }
    }

    public function test_a_heat_generator_smart_twin_advises_leaves_none_in_order(): void
    {
        $heatPump = 'Install Heat Pump|SmartTwin:Hybrid_Heat_Pump_Outside_Air';
        $this->couple($heatPump, 'hybrid-heat-pump-outside-air');
        $radiators = 'Replace Radiators|SmartTwin:Low_Temperature_Radiators';
        $this->couple($radiators, 'low-temperature-radiators');

        // Radiators work on the emitters: the generator stays in order.
        $this->import($this->installedResponse(['heatingSystems' => [$this->heatingSystem([6, 0, 4])]], [$this->solution($radiators, 4000)]));
        $this->assertSame(['full-heat-pump-outside-air'], $this->installationsInOrder());

        // A heat pump replaces the generator: the heating is not in order.
        $this->import($this->installedResponse(['heatingSystems' => [$this->heatingSystem([6, 0, 4])]], [$this->solution($heatPump, 9000)]));
        $this->assertSame([], $this->installationsInOrder());
        $this->assertSame(UserActionPlanAdviceService::CATEGORY_TO_DO, $this->advices()['hybrid-heat-pump-outside-air']->category);
    }

    public function test_ventilation_in_order(): void
    {
        $expected = [
            'balanced with heat recovery'    => [$this->ventilationSystem('D5c', true), ['ventilation-balanced-wtw']],
            'balanced without'               => [$this->ventilationSystem('D2', false), []],
            'decentral with heat recovery'   => [$this->ventilationSystem('E1', true), ['ventilation-decentral-wtw']],
            'decentral without'              => [$this->ventilationSystem('E1', false), []],
            'mechanical, demand driven'      => [$this->ventilationSystem('C4a', false), ['ventilation-demand-driven']],
            'mechanical, not demand driven'  => [$this->ventilationSystem('C1', false), []],
            'natural'                        => [$this->ventilationSystem('A1', false), []],
        ];

        foreach ($expected as $case => [$system, $cards]) {
            $this->import($this->installedResponse(['ventilationSystems' => [$system]]));

            $this->assertSame($cards, $this->installationsInOrder(), $case);
        }
    }

    public function test_ventilation_smart_twin_advises_is_not_in_order(): void
    {
        $ventilation = 'Install Ventilation|SmartTwin:Balanced_Ventilation_WTW';
        $this->couple($ventilation, 'ventilation-balanced-wtw');

        $this->import($this->installedResponse(['ventilationSystems' => [$this->ventilationSystem('E1', true)]], [$this->solution($ventilation, 5000)]));

        $this->assertSame([], $this->installationsInOrder());
    }

    public function test_solar_panels_and_boiler_are_in_order_unless_advised(): void
    {
        $panels = 'Install PV|SmartTwin:PV_Panels';
        $this->couple($panels, 'solar-panels-place-replace');
        $installations = [
            'pvSystems'    => [['panelType' => 1, 'numberOfPanels' => 1, 'panelIntegration' => 2, 'surfaceArea' => 1.6,
                                'wattPeakPerM2' => 200, 'inclination' => 30, 'orientation' => 5, 'description' => '', 'id' => 'pv']],
            'solarSystems' => [['systemType' => 1, 'description' => '', 'id' => 'sun']],
        ];

        $this->import($this->installedResponse($installations));
        $this->assertSame(['heater-place-replace', 'solar-panels-place-replace'], $this->installationsInOrder());

        $this->import($this->installedResponse($installations, [$this->solution($panels, 5000)]));
        $this->assertSame(['heater-place-replace'], $this->installationsInOrder());
        $this->assertSame(UserActionPlanAdviceService::CATEGORY_TO_DO, $this->advices()['solar-panels-place-replace']->category);
    }

    public function test_electric_cooking_is_in_order_when_the_resident_said_so(): void
    {
        // SmartTwin says nothing about cooking; only an answer of the resident's tells.
        $this->import($this->installedResponse([]));
        $this->assertSame([], $this->installationsInOrder());

        foreach (['electric' => ['induction-hob'], 'induction' => ['induction-hob'], 'gas' => []] as $cookType => $cards) {
            $this->answerAsResident('cook-type', $cookType);
            $this->import($this->installedResponse([]));

            $this->assertSame($cards, $this->installationsInOrder(), $cookType);
        }
    }

    private function answerAsResident(string $short, mixed $value): void
    {
        ToolQuestionService::init()
            ->toolQuestion(ToolQuestion::findByShort($short))
            ->building($this->building)
            ->currentInputSource(InputSource::findByShort(InputSource::RESIDENT_SHORT))
            ->save($value);
    }

    private function masterAnswer(string $short): mixed
    {
        return $this->building->getAnswer($this->master, ToolQuestion::findByShort($short));
    }

    /**
     * What decision 2026-10-15-smarttwin-import-overschrijft-master found: the coach, who never
     * opened the scan, has no rows; the import created them and GetMyValuesTrait copied them to
     * master, emptying everything the resident had filled in that SmartTwin does not write.
     */
    public function test_a_coach_import_keeps_what_the_resident_filled_in(): void
    {
        foreach (DwellingRows::TABLES as $table) {
            DB::table($table)->where('building_id', $this->building->id)->delete();
        }
        $heating = BuildingHeating::first()->id;
        $answers = [
            'build-year' => 1975, 'surface' => 120, 'monument' => 1, 'building-layers' => 2,
            'energy-label' => EnergyLabel::fromName('C')->id,
            // In a row SmartTwin writes as well: the crawlspace and the pitched roof.
            'crawlspace-accessible' => 'yes', 'pitched-roof-heating' => $heating,
        ];
        foreach ($answers as $short => $value) {
            $this->answerAsResident($short, $value);
        }

        $this->import($this->response());

        foreach ($answers as $short => $value) {
            $this->assertEquals($value, $this->masterAnswer($short), $short);
        }
        // And what SmartTwin says is there too.
        $this->assertEquals(40.98, $this->masterAnswer('wall-surface'));
    }

    public function test_a_resident_import_keeps_ep_onlines_label(): void
    {
        // EP-Online writes its label in external and straight into master, not in the resident's row.
        $this->answerAsResident('build-year', 1975);
        BuildingFeature::withoutGlobalScopes()
            ->where('building_id', $this->building->id)
            ->where('input_source_id', $this->master->id)
            ->update(['energy_label_id' => EnergyLabel::fromName('B')->id]);

        app(SmartTwinService::class)->processResults($this->building, $this->response(), EventType::RESIDENT_SCAN_FINISHED);

        $this->assertEquals(EnergyLabel::fromName('B')->id, $this->masterAnswer('energy-label'));
    }

    /**
     * "Gegevens woning bekijken" shows the questions in FilledQuestions; a question a mapper fills
     * that is not there would silently stay off the page.
     */
    public function test_every_question_the_import_fills_is_in_filled_questions(): void
    {
        $report = $this->import($this->response());

        $filled = collect($report->entries())
            ->filter(fn ($entry) => MappingStatus::MAPPED === $entry->status && MappingTarget::TOOL_QUESTION === $entry->kind)
            ->pluck('target')
            ->unique()
            ->values();

        $this->assertNotEmpty($filled);
        $this->assertSame([], $filled->diff([...FilledQuestions::all(), ...FilledQuestions::NOT_SHOWN])->values()->all());
    }

    public function test_building_data_is_fetched_again_after_an_import_with_advice(): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', true);

        $this->import($this->response());

        Bus::assertDispatched(GetBuildingData::class, fn (GetBuildingData $job) => $job->building->is($this->building)
            && $job->inputSource->is($this->coach)
        );
    }

    public function test_an_import_without_advice_fetches_no_building_data(): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', true);
        $response = $this->wellInsulatedResponse();
        $response['scenario']['solutions'] = [];

        $this->import($response);

        Bus::assertNotDispatched(GetBuildingData::class);
    }

    public function test_an_executed_measure_gets_no_second_card(): void
    {
        // "Uitgevoerd" is offered once SmartTwin owns the woonplan.
        config()->set('hoomdossier.services.smarttwin.enabled', true);
        $this->import($this->wellInsulatedResponse());
        app(ExecutedAdviceService::class)->markExecuted($this->advices()['cavity-wall-insulation'], Carbon::parse('2026-10-01'));

        $this->import($this->wellInsulatedResponse());

        $rows = UserActionPlanAdvice::withoutGlobalScopes()
            ->where('user_id', $this->building->user_id)
            ->where('user_action_plan_advisable_id', MeasureApplication::findByShort('cavity-wall-insulation')->id)
            ->get();
        $this->assertCount(3, $rows);
        $this->assertTrue($rows->every(fn (UserActionPlanAdvice $row) => $row->isExecuted()));
    }

    /**
     * @return array<int, string> The shorts of the small measures of an input source.
     */
    private function smallMeasures(InputSource $inputSource): array
    {
        return UserActionPlanAdvice::withoutGlobalScopes()
            ->where('user_id', $this->building->user_id)
            ->where('input_source_id', $inputSource->id)
            ->where('step_id', Step::findByShort('small-measures')->id)
            ->get()
            ->map(fn (UserActionPlanAdvice $a) => MeasureApplication::find($a->user_action_plan_advisable_id)->short)
            ->all();
    }

    /**
     * HD-20: a new resident cannot be calculated before SmartTwin's first advice, as SmartTwin answers
     * the steps that would allow it. What they ticked under "Kleine maatregelen en gedrag" comes with
     * the advice, for resident, coach and master alike.
     */
    public function test_the_small_measures_ticked_before_the_advice_come_with_it(): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', true);
        $this->answerAsResident('apply-led-light', 'want-to');
        $this->answerAsResident('shower-shorter', 'already-do');
        $this->answerAsResident('radiator-foil', 'not-interested');
        $resident = InputSource::findByShort(InputSource::RESIDENT_SHORT);
        $this->assertSame([], $this->smallMeasures($this->master));

        $this->import($this->response());

        $expected = ['save-energy-with-light', 'save-energy-with-warm-tap-water'];
        $this->assertEqualsCanonicalizing($expected, $this->smallMeasures($this->master));
        $this->assertEqualsCanonicalizing($expected, $this->smallMeasures($resident));
        $this->assertEqualsCanonicalizing($expected, $this->smallMeasures($this->coach));
        // Next to the package, not in its place.
        $this->assertArrayHasKey('floor-insulation', $this->advices());
    }

    public function test_a_small_measure_keeps_its_column_through_the_import(): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', true);
        $this->answerAsResident('apply-led-light', 'want-to');
        (new SmallMeasureHelper($this->building->user, InputSource::findByShort(InputSource::RESIDENT_SHORT)))
            ->createValues()->createAdvices();
        $led = fn () => UserActionPlanAdvice::withoutGlobalScopes()
            ->where('user_id', $this->building->user_id)
            ->where('input_source_id', $this->master->id)
            ->where('user_action_plan_advisable_id', MeasureApplication::findByShort('save-energy-with-light')->id)
            ->first();
        $led()->update(['category' => UserActionPlanAdviceService::CATEGORY_LATER]);

        $this->import($this->response());

        $this->assertSame(UserActionPlanAdviceService::CATEGORY_LATER, $led()->category);
    }

    public function test_an_import_without_advice_leaves_the_small_measures_alone(): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', true);
        $this->answerAsResident('apply-led-light', 'want-to');
        $response = $this->wellInsulatedResponse();
        $response['scenario']['solutions'] = [];

        $this->import($response);

        $this->assertSame([], $this->smallMeasures($this->master));
    }
}
