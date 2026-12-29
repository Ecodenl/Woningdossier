<?php

namespace Tests\Feature\app\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\SmartTwin\EventType;
use App\Helpers\HoomdossierSession;
use App\Helpers\RoleHelper;
use App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan\AwaitingCheck;
use App\Models\Building;
use App\Models\Cooperation;
use App\Models\InputSource;
use App\Models\MeasureApplication;
use App\Models\Role;
use App\Models\Scan;
use App\Models\User;
use App\Models\UserActionPlanAdvice;
use App\Services\SmartTwin\AdviceImportStatus;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The invitation to do the check stays open in the tab the resident left for SmartTwin. These hold
 * it to moving on once the advice comes in, without a manual reload.
 *
 * Like AwaitingAdviceTest, the cooperation is deliberately not set as a URL default: the poll comes
 * in on /livewire/update, outside the cooperation middleware.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class AwaitingCheckTest extends TestCase
{
    use RefreshDatabase;


    private Cooperation $cooperation;
    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cooperation = Cooperation::factory()->create();
        $this->cooperation->scans()->attach(Scan::findByShort(Scan::QUICK)->id);

        $resident = User::factory()->withAccount()->asResident()
            ->create(['cooperation_id' => $this->cooperation->id, 'allow_access' => true]);
        $this->building = Building::factory()->create(['user_id' => $resident->id]);

        $this->actingAs($resident->account);
        HoomdossierSession::setCooperation($this->cooperation);
        HoomdossierSession::setHoomdossierSessions(
            $this->building,
            InputSource::resident(),
            InputSource::resident(),
            Role::findByName(RoleHelper::ROLE_RESIDENT),
        );
    }

    private function watcher(): Testable
    {
        return Livewire::test(AwaitingCheck::class, ['building' => $this->building, 'scan' => Scan::quick()]);
    }

    private function woonplanUrl(): string
    {
        return route('cooperation.frontend.tool.simple-scan.my-plan.index', [
            'cooperation' => $this->cooperation,
            'scan'        => Scan::quick(),
        ]);
    }

    private function receiveCallback(EventType $eventType): void
    {
        $this->building->setSmartTwinCallback($eventType, [
            'EventType' => $eventType->value,
            'DossierId' => '100261',
        ]);
        // Quietly: the observer would fetch the results right away.
        $this->building->saveQuietly();
    }

    public function test_it_stays_while_the_check_has_not_been_done(): void
    {
        $this->watcher()
            ->call('check')
            ->assertNoRedirect();
    }

    public function test_it_moves_on_once_the_check_comes_back_from_smart_twin(): void
    {
        $component = $this->watcher();

        // The webhook comes in while the page is open behind the SmartTwin tab.
        $this->receiveCallback(EventType::RESIDENT_SCAN_FINISHED);

        $component->call('check')
            ->assertRedirect($this->woonplanUrl());
    }

    public function test_it_moves_on_while_the_advice_is_being_imported(): void
    {
        $component = $this->watcher();

        // The callback is cleared before the import starts.
        app(AdviceImportStatus::class)->start($this->building, EventType::RESIDENT_SCAN_FINISHED);

        $component->call('check')
            ->assertRedirect($this->woonplanUrl());
    }

    public function test_it_moves_on_once_there_is_a_plan(): void
    {
        $component = $this->watcher();

        // Missed the callback and the import between two polls, or in a tab in the background.
        $measure = MeasureApplication::findByShort('cavity-wall-insulation');
        UserActionPlanAdvice::withoutEvents(fn () => UserActionPlanAdvice::withoutGlobalScopes()->forceCreate([
            'user_id'                         => $this->building->user_id,
            'input_source_id'                 => InputSource::master()->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id'   => $measure->id,
            'step_id'                         => $measure->step_id,
            'costs'                           => ['from' => null, 'to' => 1000],
            'category'                        => 'to-do',
            'visible'                         => true,
        ]));

        $component->call('check')
            ->assertRedirect($this->woonplanUrl());
    }

    public function test_the_check_of_the_coach_is_not_the_one_the_resident_waits_for(): void
    {
        $component = $this->watcher();

        // The woonplan would still invite the resident, so moving on would only bring them back.
        $this->receiveCallback(EventType::COACH_SCAN_FINISHED);

        $component->call('check')
            ->assertNoRedirect();
    }
}
