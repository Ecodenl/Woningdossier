<?php

namespace Tests\Feature\app\Helpers\Cooperation\Tool;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Helpers\Cooperation\Tool\HeatPumpHelper;
use App\Models\Building;
use App\Models\Cooperation;
use App\Models\InputSource;
use App\Models\MeasureApplication;
use App\Models\Step;
use App\Models\ToolQuestion;
use App\Models\User;
use App\Models\UserActionPlanAdvice;
use App\Services\ToolQuestionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The expert branch of the heat pump advice. The calculations only know the six original heat pump
 * types; the ones SmartTwin added have no calculate value and get no calculated advice.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class HeatPumpHelperTest extends TestCase
{
    use RefreshDatabase;


    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $cooperation = Cooperation::factory()->create();
        $this->user = User::factory()->withAccount()->asResident()->create(['cooperation_id' => $cooperation->id]);
        Building::factory()->create(['user_id' => $this->user->id]);

        // Without a heat pump as new heat source, the new heat pump type cannot be answered.
        $this->answer('new-heat-source', ['heat-pump']);
    }

    private function answer(string $short, mixed $answer): void
    {
        ToolQuestionService::init()
            ->toolQuestion(ToolQuestion::findByShort($short))
            ->building($this->user->building)
            ->currentInputSource(InputSource::resident())
            ->save($answer);
    }

    /**
     * Runs the expert branch: the user considers a heat pump and has finished the expert step.
     */
    private function createExpertAdvices(): void
    {
        (new HeatPumpHelper($this->user->fresh(), InputSource::resident()))
            ->setValues([
                'considerables' => [
                    Step::findByShort('heat-pump')->id => ['is_considering' => true],
                    Step::findByShort('heating')->id => ['is_considering' => false],
                ],
                'has_completed_expert' => true,
                'updated_measure_ids' => [],
            ])
            ->createAdvices();
    }

    /**
     * @return array<int, string> The shorts of the heat pump measures the resident got advised.
     */
    private function advisedHeatPumps(): array
    {
        $measureIds = MeasureApplication::whereIn('short', array_keys(HeatPumpHelper::MEASURE_SERVICE_LINK))
            ->pluck('id');

        return UserActionPlanAdvice::withoutGlobalScopes()
            ->where('user_id', $this->user->id)
            ->where('input_source_id', InputSource::resident()->id)
            ->where('user_action_plan_advisable_type', MeasureApplication::class)
            ->whereIn('user_action_plan_advisable_id', $measureIds)
            ->get()
            ->map(fn (UserActionPlanAdvice $advice) => $advice->userActionPlanAdvisable->short)
            ->all();
    }

    public function test_a_heat_pump_type_only_smart_twin_describes_gets_no_calculated_advice(): void
    {
        $this->answer('new-heat-pump-type', 'hybrid-heat-pump-ground-heat');

        $this->createExpertAdvices();

        $this->assertSame([], $this->advisedHeatPumps());
    }

    public function test_no_new_heat_pump_type_gets_no_calculated_advice(): void
    {
        $this->createExpertAdvices();

        $this->assertSame([], $this->advisedHeatPumps());
    }

    public function test_an_original_heat_pump_type_still_gets_its_advice(): void
    {
        $this->answer('new-heat-pump-type', 'full-heat-pump-outside-air');

        $this->createExpertAdvices();

        $this->assertSame(['full-heat-pump-outside-air'], $this->advisedHeatPumps());
    }
}
