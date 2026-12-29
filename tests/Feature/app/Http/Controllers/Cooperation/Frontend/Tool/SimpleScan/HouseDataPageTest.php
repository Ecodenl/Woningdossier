<?php

namespace Tests\Feature\app\Http\Controllers\Cooperation\Frontend\Tool\SimpleScan;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\AdviceSource;
use App\Helpers\HoomdossierSession;
use App\Helpers\RoleHelper;
use App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan\CalculationsTable;
use App\Models\Building;
use App\Models\Cooperation;
use App\Models\EnergyLabel;
use App\Models\InputSource;
use App\Models\MeasureApplication;
use App\Models\Role;
use App\Models\Scan;
use App\Models\SmartTwinPackage;
use App\Models\ToolQuestion;
use App\Models\User;
use App\Models\UserActionPlanAdvice;
use App\Services\ExecutedAdviceService;
use App\Services\SmartTwin\HouseData;
use App\Services\SmartTwin\SmartTwinLabels;
use App\Services\SmartTwin\WoonplanLock;
use App\Services\ToolQuestionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Gegevens woning bekijken": the dwelling as it is now, from the dossier SmartTwin's import filled,
 * once the woonplan is SmartTwin's; and "Uitleg berekeningen" saying the calculation is SmartTwin's
 * from then on (decision 2026-10-15-smarttwin-gegevens-woning-pagina).
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class HouseDataPageTest extends TestCase
{
    use RefreshDatabase;


    private Cooperation $cooperation;
    private Building $building;
    private Scan $scan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config()->set('hoomdossier.services.smarttwin.enabled', true);
        config()->set('hoomdossier.skip_woonplan_guard', false);

        $this->cooperation = Cooperation::factory()->create();
        $this->scan = Scan::findByShort(Scan::QUICK);
        $this->cooperation->scans()->syncWithoutDetaching([$this->scan->id]);

        $resident = User::factory()->withAccount()->asResident()
            ->create(['cooperation_id' => $this->cooperation->id, 'allow_access' => true]);
        $this->building = Building::factory()->create(['user_id' => $resident->id]);

        $this->actingAs($resident->account);
        HoomdossierSession::setCooperation($this->cooperation);
        URL::defaults(['cooperation' => $this->cooperation->slug]);
        View::share('cooperation', $this->cooperation);
        HoomdossierSession::setHoomdossierSessions(
            $this->building,
            InputSource::resident(),
            InputSource::resident(),
            Role::findByName(RoleHelper::ROLE_RESIDENT),
        );
    }

    private function answer(string $short, mixed $value, ?InputSource $inputSource = null): void
    {
        ToolQuestionService::init()
            ->toolQuestion(ToolQuestion::findByShort($short))
            ->building($this->building)
            ->currentInputSource($inputSource ?? InputSource::coach())
            ->save($value);
    }

    /**
     * The woonplan SmartTwin's import leaves: a card for cavity wall insulation for everyone, and the
     * package with SmartTwin's calculation and description of the dwelling as it is.
     *
     * @param  array<string, mixed>       $currentResult
     * @param  null|array<string, mixed>  $currentProperties
     */
    private function switchToSmartTwin(array $currentResult = ['energyLabel' => 'C'], ?array $currentProperties = null): UserActionPlanAdvice
    {
        $measure = MeasureApplication::findByShort('cavity-wall-insulation');
        $rows = [];

        foreach ([InputSource::resident(), InputSource::coach(), InputSource::master()] as $inputSource) {
            $rows[$inputSource->short] = UserActionPlanAdvice::withoutEvents(fn () => UserActionPlanAdvice::withoutGlobalScopes()->forceCreate([
                'user_id'                         => $this->building->user_id,
                'input_source_id'                 => $inputSource->id,
                'user_action_plan_advisable_type' => MeasureApplication::class,
                'user_action_plan_advisable_id'   => $measure->id,
                'step_id'                         => $measure->step_id,
                'costs'                           => ['from' => null, 'to' => 1000],
                'category'                        => 'to-do',
                'visible'                         => true,
                'source'                          => AdviceSource::SMART_TWIN->value,
            ]));
        }

        SmartTwinPackage::create([
            'building_id'             => $this->building->id,
            'input_source_id'         => InputSource::coach()->id,
            'measure_application_ids' => [$measure->id],
            'current_result'          => $currentResult,
            'current_properties'      => $currentProperties,
            'scenario_result'         => ['energyLabel' => 'A+++'],
            'imported_at'             => Carbon::parse('2026-10-14 10:00'),
        ]);

        return $rows[InputSource::MASTER_SHORT];
    }

    /**
     * SmartTwin describes the dwelling differently from now on.
     *
     * @param  array<string, mixed>  $currentProperties
     */
    private function describe(array $currentProperties): void
    {
        SmartTwinPackage::where('building_id', $this->building->id)->first()->update(['current_properties' => $currentProperties]);
        $this->building->unsetRelation('smartTwinPackage');
    }

    private function page(): TestResponse
    {
        return $this->get(route('cooperation.frontend.tool.simple-scan.my-plan.house-data', ['cooperation' => $this->cooperation, 'scan' => $this->scan]));
    }

    private function woonplan(): TestResponse
    {
        return $this->get(route('cooperation.frontend.tool.simple-scan.my-plan.index', ['cooperation' => $this->cooperation, 'scan' => $this->scan]));
    }

    public function test_the_page_shows_the_dwelling_as_smart_twin_left_it(): void
    {
        $this->switchToSmartTwin();
        $this->answer('build-year', 1975);
        $this->answer('wall-surface', 80);
        $this->answer('energy-label', EnergyLabel::fromName('D')->id);

        $this->page()
            ->assertOk()
            ->assertSee(__('cooperation/frontend/tool.my-plan.house-data.title'))
            ->assertSeeInOrder([
                __('cooperation/frontend/tool.my-plan.house-data.characteristics'),
                __('cooperation/frontend/tool.my-plan.house-data.energy'),
                __('cooperation/frontend/tool.my-plan.house-data.building'),
            ])
            ->assertSee('1975')
            ->assertSee(__('cooperation/frontend/tool.my-plan.house-data.parts.facade'))
            ->assertSee('80,0 m²')
            // Officially D; SmartTwin calculates C for the dwelling as it is. Not the label after the package.
            ->assertSee('icon-label-d', false)
            ->assertSee('icon-label-c', false)
            ->assertDontSee('A+++')
            // Once, at the top, in the default text colour.
            ->assertSee('<p class="text-sm text-blue">' . __('cooperation/frontend/tool.my-plan.house-data.according-to', ['date' => '14 oktober 2026']), false)
            ->assertDontSee('text-blue-500', false);
    }

    public function test_the_address_is_among_the_characteristics(): void
    {
        $this->switchToSmartTwin();

        $address = HouseData::for($this->building)->address;

        $this->assertSame($this->building->getAddress(), $address);
        $this->page()->assertSee($address);
    }

    public function test_energy_shows_smart_twins_calculation_of_the_dwelling_as_it_is(): void
    {
        $this->switchToSmartTwin([
            'energyLabel'                  => 'C',
            'energyCostPerMonth'           => 333,
            'energyConsumptionGas'         => 2619.4,
            'energyConsumptionElectricity' => 3295,
            'totalElectricityProduction'   => 3865,
            'energyConsumptionWarmth'      => 0,
            'totalCo2Emission'             => 5454.2,
            'heatDemand'                   => 156,
            'heatingStandard'              => 66,
        ]);

        $this->assertSame([
            'costs'            => '€ 333 per maand',
            'gas'              => '2.619 m³ per jaar',
            'electricity'      => '3.295 kWh per jaar',
            'production'       => '3.865 kWh per jaar',
            'co2'              => '5.454 kg per jaar',
            'heat-demand'      => '156 kWh/m² per jaar',
            'heating-standard' => '66 kWh/m² per jaar',
        ], HouseData::for($this->building)->energy);

        $this->page()
            ->assertSee(__('cooperation/frontend/tool.my-plan.house-data.energy-labels.costs'))
            ->assertSee('€ 333 per maand')
            ->assertDontSee(__('cooperation/frontend/tool.my-plan.house-data.energy-labels.warmth'));
    }

    public function test_the_warmth_shows_only_with_a_heat_network(): void
    {
        $this->switchToSmartTwin(['energyLabel' => 'C', 'energyConsumptionWarmth' => 21.6]);

        $this->assertSame(['warmth' => '22 GJ per jaar'], HouseData::for($this->building)->energy);
    }

    public function test_the_number_of_residents_shows_under_the_characteristics_where_given(): void
    {
        $this->switchToSmartTwin();
        $this->assertNull(HouseData::for($this->building)->residents);

        $this->answer('resident-count', 3, InputSource::resident());

        // As the question offers it, like the dossier's summaries show it.
        $this->assertSame('Drie', HouseData::for($this->building)->residents);
        $this->page()->assertSeeInOrder([
            __('home.dashboard.building.energy-label.official'),
            __('cooperation/frontend/tool.my-plan.house-data.residents'),
            'id="house-data-energy"',
            __('home.dashboard.building.energy-label.estimated'),
        ], false);
    }

    public function test_the_rest_of_usage_is_not_shown(): void
    {
        $this->switchToSmartTwin();
        // Left from before SmartTwin; it calculates with its own prices and its own usage (H3).
        $this->answer('gas-price-euro', '1.45', InputSource::resident());
        $this->answer('electricity-price-euro', '0.32', InputSource::resident());
        $this->answer('amount-gas', 1800, InputSource::resident());

        $this->page()
            ->assertDontSee(ToolQuestion::findByShort('gas-price-euro')->name)
            ->assertDontSee(ToolQuestion::findByShort('electricity-price-euro')->name)
            ->assertDontSee(ToolQuestion::findByShort('amount-gas')->name);
    }

    public function test_a_measure_carried_out_shows_at_its_part(): void
    {
        $advice = $this->switchToSmartTwin();
        $this->answer('wall-surface', 80);
        app(ExecutedAdviceService::class)->markExecuted($advice, Carbon::parse('2026-09-01'), 'Spouw gevuld door Isobouw');

        $data = HouseData::for($this->building);

        $this->assertSame('Spouw gevuld door Isobouw', $data->building['facade']['executed'][0]['description']);
        $this->assertSame('2026-09-01', $data->building['facade']['executed'][0]['date']->toDateString());
        $this->assertArrayNotHasKey('roof', $data->building);
        $this->page()
            ->assertSee(__('cooperation/frontend/tool.my-plan.house-data.executed-badge'))
            ->assertSee('Spouw gevuld door Isobouw');
    }

    public function test_a_part_with_only_a_measure_carried_out_still_shows(): void
    {
        $advice = $this->switchToSmartTwin();
        app(ExecutedAdviceService::class)->markExecuted($advice, Carbon::parse('2026-09-01'), null);

        $facade = HouseData::for($this->building)->building['facade'];

        $this->assertSame([null, null, null, []], [$facade['execution'], $facade['quality'], $facade['area'], $facade['lines']]);
        $this->assertCount(1, $facade['executed']);
    }

    public function test_only_the_questions_smart_twin_fills_make_up_the_state(): void
    {
        $this->switchToSmartTwin();
        // Left from before SmartTwin, in a question it does not fill: SmartTwin says nothing about
        // crack sealing (decision 2026-11-07-smarttwin-installaties-mapping, I1).
        $this->answer('crack-sealing-type', ToolQuestion::findByShort('crack-sealing-type')->getQuestionValues()->first()['value'], InputSource::resident());
        $this->answer('wall-surface', 80);

        $this->assertArrayNotHasKey('ventilation', HouseData::for($this->building)->installations);
        $this->page()->assertDontSee(ToolQuestion::findByShort('crack-sealing-type')->name);
    }

    public function test_the_lines_under_a_row_are_smart_twins_last_description(): void
    {
        $facade = fn (int $type, float $rcValue, float $area, string $id) => ['facadeType' => $type, 'rcValue' => $rcValue, 'area' => $area, 'id' => $id];
        $window = fn (int $glassType, int $frameType, float $area, string $id) => ['glassType' => $glassType, 'frameType' => $frameType, 'frameMaterial' => 0, 'uValue' => 2.9, 'area' => $area, 'id' => $id];

        $this->switchToSmartTwin(currentProperties: [
            'facadeAssemblies' => [[
                'inclination' => 90,
                'orientation' => 5,
                'facades'     => [$facade(1, 0.35, 25.8, 'f1'), $facade(0, 0.35, 20.0, 'f2')],
                'windows'     => [$window(1, 0, 12.6, 'w1'), $window(4, 1, 4.8, 'w2')],
                'doors'       => [],
                'panels'      => [],
            ]],
            'pvSystems' => [
                ['numberOfPanels' => 3, 'surfaceArea' => 5, 'wattPeakPerM2' => 150, 'orientation' => 5, 'inclination' => 30, 'id' => 'pv1'],
                ['numberOfPanels' => 6, 'surfaceArea' => 10, 'wattPeakPerM2' => 150, 'orientation' => 7, 'inclination' => 30, 'id' => 'pv2'],
            ],
            'solarSystems' => [
                ['systemType' => 1, 'collectorType' => 1, 'collectorArea' => 3.5, 'numberOfCollectors' => 2, 'orientation' => 5, 'inclination' => 30, 'isPVT' => false, 'id' => 'st'],
            ],
        ]);
        $this->answer('wall-surface', 45.8);

        $data = HouseData::for($this->building);
        $south = SmartTwinLabels::orientation(5);

        // The construction covering the most surface, and a line per construction and Rc value.
        $this->assertSame('Spouwmuur', $data->building['facade']['execution']);
        $this->assertSame('45,8 m²', $data->building['facade']['area']);
        $this->assertSame([
            ['name' => ucfirst($south), 'execution' => 'Spouwmuur', 'quality' => 'Rc 0,35 m²K/W', 'area' => '25,8 m²'],
            ['name' => ucfirst($south), 'execution' => 'Steensmuur', 'quality' => 'Rc 0,35 m²K/W', 'area' => '20,0 m²'],
        ], $data->building['facade']['lines']);
        // The windows per glass type and frame, as the dossier's options name them.
        $this->assertSame([
            ['name' => ucfirst($south), 'execution' => SmartTwinLabels::frameType(0), 'quality' => SmartTwinLabels::glassType(1), 'area' => '12,6 m²'],
            ['name' => ucfirst($south), 'execution' => SmartTwinLabels::frameType(1), 'quality' => SmartTwinLabels::glassType(4), 'area' => '4,8 m²'],
        ], $data->building['windows']['lines']);
        // A line per solar panel system.
        $this->assertSame([
            "3 panelen, 750 Wp, {$south}, 30°",
            '6 panelen, 1.500 Wp, ' . SmartTwinLabels::orientation(7) . ', 30°',
        ], $data->installations['pv']['lines']);
        // The solar boiler only SmartTwin knows about.
        $this->assertSame("3,5 m², {$south}, 30°", $data->installations['solar-thermal']['summary']);

        $this->page()
            ->assertSee('Steensmuur')
            ->assertSee(__('cooperation/frontend/tool.my-plan.house-data.parts.solar-thermal'))
            ->assertSee(__('cooperation/frontend/tool.my-plan.house-data.toggle'));
    }

    /**
     * As in dossier 100211 and 100271: alike parts on other sides stay apart, the parts per room of
     * one side come together, and every door and floor is a line of its own.
     */
    public function test_the_parts_show_per_side_and_the_doors_and_floors_one_by_one(): void
    {
        $facade = fn (float $area, string $id) => ['facadeType' => 0, 'rcValue' => 0.69, 'area' => $area, 'id' => $id];
        $door = fn (float $area, string $id) => ['insulationInConstruction' => false, 'uValue' => 3.4, 'area' => $area, 'id' => $id];
        $roof = fn (float $area, string $id) => ['roofType' => 0, 'rcValue' => 0.72, 'area' => $area, 'id' => $id];
        $floor = fn (float $area, string $id) => ['floorType' => 1, 'rcValue' => 0.65, 'area' => $area, 'id' => $id];

        $this->switchToSmartTwin(currentProperties: [
            'facadeAssemblies' => [
                ['orientation' => 1, 'facades' => [$facade(10, 'a'), $facade(9, 'b')], 'doors' => [$door(2.3, 'd1')]],
                ['orientation' => 5, 'facades' => [$facade(25, 'c')], 'doors' => [$door(2.3, 'd2'), $door(3.2, 'd3')]],
            ],
            'roofAssemblies' => [
                ['orientation' => 1, 'inclination' => 25, 'roofs' => [$roof(26.6, 'r1')]],
                ['orientation' => 5, 'inclination' => 25, 'roofs' => [$roof(10.4, 'r2')]],
                ['orientation' => 4, 'inclination' => 8, 'roofs' => [$roof(18.7, 'r3')]],
            ],
            'floorAssemblies' => [['floors' => [$floor(30, 'f1'), $floor(20, 'f2')]]],
        ]);

        $building = HouseData::for($this->building)->building;
        $north = ucfirst(SmartTwinLabels::orientation(1));
        $south = ucfirst(SmartTwinLabels::orientation(5));
        $lines = fn (string $part) => array_map(fn (array $line) => [$line['name'], $line['area']], $building[$part]['lines']);

        $this->assertSame([[$south, '25,0 m²'], [$north, '19,0 m²']], $lines('facade'));
        $this->assertSame([[$north, '2,3 m²'], [$south, '2,3 m²'], [$south, '3,2 m²']], $lines('doors'));
        $this->assertSame([[$north, '26,6 m²'], [null, '18,7 m²'], [$south, '10,4 m²']], $lines('roof'));
        $this->assertSame([[null, '30,0 m²'], [null, '20,0 m²']], $lines('floor'));
    }

    public function test_the_windows_show_per_side_and_not_for_a_flat_roof(): void
    {
        $window = fn (int $glassType, float $area, string $id) => ['glassType' => $glassType, 'frameType' => 0, 'area' => $area, 'id' => $id];

        $this->switchToSmartTwin(currentProperties: [
            'facadeAssemblies' => [
                ['orientation' => 1, 'inclination' => 90, 'windows' => [$window(5, 2, 'a'), $window(5, 4, 'b')]],
                ['orientation' => 5, 'inclination' => 90, 'windows' => [$window(5, 5, 'c'), $window(4, 3, 'd')]],
            ],
            'roofAssemblies' => [
                ['orientation' => 4, 'inclination' => 5, 'windows' => [$window(4, 1, 'e')]],
            ],
        ]);

        $north = ucfirst(SmartTwinLabels::orientation(1));
        $south = ucfirst(SmartTwinLabels::orientation(5));

        $this->assertSame(
            [[$north, 'Enkelglas', '6,0 m²'], [$south, 'Enkelglas', '5,0 m²'], [$south, 'Dubbelglas', '3,0 m²'], [null, 'Dubbelglas', '1,0 m²']],
            array_map(fn (array $line) => [$line['name'], $line['quality'], $line['area']], HouseData::for($this->building)->building['windows']['lines']),
        );
    }

    /** As in a dossier imported before 7 November 2026, when the import did not fill these yet. */
    public function test_what_the_dossier_does_not_hold_of_the_openings_comes_from_smart_twins_parts(): void
    {
        $door = fn (bool $insulated, float $area) => ['insulationInConstruction' => $insulated, 'area' => $area];
        $window = fn (int $glassType, int $frameType, float $area) => ['glassType' => $glassType, 'frameType' => $frameType, 'area' => $area];
        $row = fn (string $part) => array_values(array_intersect_key(
            HouseData::for($this->building)->building[$part],
            array_flip(['execution', 'quality', 'area']),
        ));
        $facade = fn (array $parts) => ['facadeAssemblies' => [array_merge(['orientation' => 1, 'inclination' => 90], $parts)]];

        $this->switchToSmartTwin(currentProperties: $facade([
            'doors'   => [$door(false, 2.3), $door(true, 2.3), $door(false, 3.16), $door(false, 3.16)],
            'windows' => [$window(4, 1, 10), $window(5, 0, 4)],
            'panels'  => [['insulationPresent' => 0, 'frameType' => 0, 'area' => 2.2]],
        ]));

        $this->assertSame(['4 deuren', 'Ongeïsoleerd', '10,9 m²'], $row('doors'));
        $this->assertSame([SmartTwinLabels::frameType(1), 'Dubbelglas', '14,0 m²'], $row('windows'));
        $this->assertSame([SmartTwinLabels::panelFrameType(0), 'Geïsoleerd', '2,2 m²'], $row('panels'));

        // On a tie the worst, as the import has it. And one door is one door.
        $this->describe($facade(['doors' => [$door(true, 2), $door(false, 2)]]));
        $this->assertSame(['2 deuren', 'Ongeïsoleerd', '4,0 m²'], $row('doors'));
        $this->describe($facade(['doors' => [$door(true, 2)]]));
        $this->assertSame(['1 deur', 'Geïsoleerd', '2,0 m²'], $row('doors'));

        // What the dossier does hold stays as it is.
        $this->answer('door-quality', 'not-insulated');
        $this->answer('total-door-surface', 7.5);
        $this->assertSame(['1 deur', 'Ongeïsoleerd', '7,5 m²'], $row('doors'));
    }

    public function test_hot_water_shows_what_smart_twin_says_of_the_device(): void
    {
        $device = ['generatorType' => 9, 'cwClass' => 4, 'isCombiDevice' => false, 'storageVesselPresent' => true, 'showerHeatRecoveryPresent' => true];
        $this->switchToSmartTwin(currentProperties: ['hotWaterSystems' => [$device]]);

        $this->assertSame([
            ['label' => 'CW-klasse', 'answer' => 'CW4'],
            ['label' => 'Combitoestel', 'answer' => 'Nee'],
            ['label' => 'Voorraadvat', 'answer' => 'Ja'],
        ], HouseData::for($this->building)->installations['hot-water']['properties']);

        // A second device, of which SmartTwin does not know the class: numbered, and no class.
        $this->describe(['hotWaterSystems' => [$device, array_merge($device, ['cwClass' => 7])]]);

        $this->assertSame(
            ['CW-klasse (1)', 'Combitoestel (1)', 'Voorraadvat (1)', 'Combitoestel (2)', 'Voorraadvat (2)'],
            array_column(HouseData::for($this->building)->installations['hot-water']['properties'], 'label'),
        );
    }

    public function test_cooling_shows_each_system_and_nothing_to_open_without_one(): void
    {
        $this->switchToSmartTwin();
        $this->answer('cooling-type', ['none']);

        $cooling = HouseData::for($this->building)->installations['cooling'];
        $this->assertSame(['Geen koeling', [], []], [$cooling['summary'], $cooling['properties'], $cooling['lines']]);

        $this->answer('cooling-type', ['compression']);
        $this->describe(['coolingSystems' => [['generatorType' => 1, 'energyCarrier' => 0, 'heatPumpSource' => 4]]]);

        $cooling = HouseData::for($this->building)->installations['cooling'];
        $this->assertSame('Compressiekoelmachine', $cooling['summary']);
        $this->assertSame(['Compressiekoelmachine', 'Elektriciteit', 'Buitenlucht'], array_column($cooling['properties'], 'answer'));
    }

    public function test_one_solar_panel_is_not_plural(): void
    {
        $this->switchToSmartTwin();
        $this->answer('has-solar-panels', 'yes');
        $this->answer('solar-panel-count', 1);
        $this->answer('total-installed-power', 270);

        $this->assertSame('1 paneel, 270 Wp', HouseData::for($this->building)->installations['pv']['summary']);
    }

    public function test_every_energy_figure_has_an_icon(): void
    {
        $this->switchToSmartTwin(array_fill_keys([
            'energyCostPerMonth', 'energyConsumptionGas', 'energyConsumptionElectricity', 'totalElectricityProduction',
            'energyConsumptionWarmth', 'totalCo2Emission', 'heatDemand', 'heatingStandard',
        ], 10));
        $this->answer('resident-count', 3, InputSource::resident());

        $this->assertCount(8, HouseData::for($this->building)->energy);
        $this->page()->assertOk()->assertSee('icon-radiator', false)->assertSee('icon-person', false);
    }

    public function test_without_smart_twins_description_the_rows_stand_without_lines(): void
    {
        // A package from before the column, of which the stored response is gone.
        $this->switchToSmartTwin();
        $this->answer('wall-surface', 80);

        $facade = HouseData::for($this->building)->building['facade'];

        $this->assertSame('80,0 m²', $facade['area']);
        $this->assertSame([], $facade['lines']);
        $this->page()->assertDontSee(__('cooperation/frontend/tool.my-plan.house-data.toggle'));
    }

    public function test_a_dwelling_without_a_crawlspace_says_so(): void
    {
        $this->switchToSmartTwin();
        $this->answer('has-crawlspace', 'no');

        $this->assertSame(
            __('cooperation/frontend/tool.my-plan.house-data.no-crawlspace'),
            HouseData::for($this->building)->building['crawlspace']['execution'],
        );
    }

    public function test_rented_or_owned_and_monument_show_under_the_characteristics_where_answered(): void
    {
        $this->switchToSmartTwin();
        $this->assertSame([], HouseData::for($this->building)->general);

        $contractType = ToolQuestion::findByShort('building-contract-type');
        $this->answer('building-contract-type', $contractType->getQuestionValues()->first()['value'], InputSource::resident());
        $this->answer('monument', ToolQuestion::findByShort('monument')->getQuestionValues()->first()['value'], InputSource::resident());

        $general = HouseData::for($this->building)->general;
        $this->assertSame(
            [ucfirst(trim($contractType->name)), ucfirst(trim(ToolQuestion::findByShort('monument')->name))],
            array_column($general, 'label'),
        );
        $this->page()->assertSee($general[0]['answer']);
    }

    public function test_the_woonplan_offers_the_page_once_it_is_smart_twins(): void
    {
        $this->switchToSmartTwin();

        $this->woonplan()->assertOk()->assertSee(__('cooperation/frontend/tool.my-plan.house-data.button'));
    }

    public function test_before_the_switch_there_is_no_page(): void
    {
        $this->page()->assertRedirect(route('cooperation.frontend.tool.simple-scan.my-plan.index', ['cooperation' => $this->cooperation, 'scan' => $this->scan]));
    }

    public function test_while_the_resident_waits_for_the_coach_there_is_no_page(): void
    {
        $this->switchToSmartTwin();
        // The coach started an advice and has not delivered it: the last plan is the resident's own.
        SmartTwinPackage::where('building_id', $this->building->id)->update(['input_source_id' => InputSource::resident()->id]);
        app(WoonplanLock::class)->lock($this->building);

        $this->page()->assertRedirect(route('cooperation.frontend.tool.simple-scan.my-plan.index', ['cooperation' => $this->cooperation, 'scan' => $this->scan]));
    }

    public function test_the_explanation_says_the_calculation_is_smart_twins_after_the_switch(): void
    {
        $this->switchToSmartTwin();

        Livewire::test(CalculationsTable::class, ['building' => $this->building])
            ->assertSee(strip_tags(__('cooperation/frontend/tool.my-plan.calculations.smart-twin')))
            ->assertDontSee('Kostenkentallen');
    }

    public function test_the_explanation_is_hoomdossiers_before_the_switch(): void
    {
        Livewire::test(CalculationsTable::class, ['building' => $this->building])
            ->assertSee('Kostenkentallen')
            ->assertDontSee(strip_tags(__('cooperation/frontend/tool.my-plan.calculations.smart-twin')));
    }
}
