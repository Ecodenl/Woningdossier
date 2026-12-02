<?php

namespace Tests\Feature\app\Http\Controllers\Cooperation\Frontend\Tool\SimpleScan;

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
final class HouseDataPageTest extends TestCase
{
    use RefreshDatabase;

    public bool $seed = true;
    public string $seeder = DatabaseSeeder::class;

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

    public function test_the_number_of_residents_shows_under_energy_where_given(): void
    {
        $this->switchToSmartTwin();
        $this->assertArrayNotHasKey('residents', HouseData::for($this->building)->energy);

        $this->answer('resident-count', 3, InputSource::resident());

        // As the question offers it, like the dossier's summaries show it.
        $this->assertSame('Drie', HouseData::for($this->building)->energy['residents']);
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
            ['execution' => 'Spouwmuur', 'quality' => 'Rc 0,35 m²K/W', 'area' => '25,8 m²'],
            ['execution' => 'Steensmuur', 'quality' => 'Rc 0,35 m²K/W', 'area' => '20,0 m²'],
        ], $data->building['facade']['lines']);
        // The windows per glass type and frame, as the dossier's options name them.
        $this->assertSame([
            ['execution' => SmartTwinLabels::frameType(0), 'quality' => SmartTwinLabels::glassType(1), 'area' => '12,6 m²'],
            ['execution' => SmartTwinLabels::frameType(1), 'quality' => SmartTwinLabels::glassType(4), 'area' => '4,8 m²'],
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

    public function test_without_smart_twins_description_the_rows_stand_without_lines(): void
    {
        // A package recorded before SmartTwin's description was kept.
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
