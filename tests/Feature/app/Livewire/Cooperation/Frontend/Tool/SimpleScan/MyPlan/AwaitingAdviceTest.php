<?php

namespace Tests\Feature\app\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\SmartTwin\EventType;
use App\Helpers\HoomdossierSession;
use App\Helpers\RoleHelper;
use App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan\AwaitingAdvice;
use App\Models\Building;
use App\Models\Cooperation;
use App\Models\CooperationMeasureApplication;
use App\Models\InputSource;
use App\Models\MeasureApplication;
use App\Models\Role;
use App\Models\Scan;
use App\Models\Step;
use App\Models\User;
use App\Models\UserActionPlanAdvice;
use App\Services\SmartTwin\AdviceImportStatus;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The poll comes in on /livewire/update, outside the cooperation middleware, so nothing has set the
 * cooperation as a URL default. Deliberately not set here either: that is the situation in which
 * the redirect to the woonplan has to work.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class AwaitingAdviceTest extends TestCase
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

        // The resident did the check: that is what brought them here.
        $this->receiveCallback(EventType::RESIDENT_SCAN_FINISHED);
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

    private function fetchCallback(EventType $eventType): void
    {
        $this->building->finishSmartTwinCallback($eventType);
        $this->building->saveQuietly();
    }

    private function woonplanUrl(): string
    {
        return route('cooperation.frontend.tool.simple-scan.my-plan.index', [
            'cooperation' => $this->cooperation,
            'scan'        => Scan::quick(),
        ]);
    }

    private function giveAdvice(): void
    {
        $measure = MeasureApplication::findByShort('cavity-wall-insulation');

        // Without events: the trait would otherwise make rows for the other input sources as well.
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
    }

    public function test_it_keeps_waiting_while_there_is_no_advice(): void
    {
        Livewire::test(AwaitingAdvice::class, ['building' => $this->building, 'scan' => Scan::quick()])
            ->call('checkForAdvice')
            ->assertNoRedirect();
    }

    public function test_it_keeps_waiting_with_only_small_measures(): void
    {
        $measure = MeasureApplication::where('step_id', Step::findByShort('small-measures')->id)->first();

        UserActionPlanAdvice::withoutEvents(fn () => UserActionPlanAdvice::withoutGlobalScopes()->forceCreate([
            'user_id'                         => $this->building->user_id,
            'input_source_id'                 => InputSource::master()->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id'   => $measure->id,
            'step_id'                         => $measure->step_id,
            'costs'                           => ['from' => null, 'to' => null],
            'category'                        => 'to-do',
            'visible'                         => true,
        ]));

        // The woonplan would send the resident straight back here.
        Livewire::test(AwaitingAdvice::class, ['building' => $this->building, 'scan' => Scan::quick()])
            ->call('checkForAdvice')
            ->assertNoRedirect();
    }

    public function test_it_keeps_waiting_with_only_measures_ticked_under_woonwensen(): void
    {
        $measure = CooperationMeasureApplication::factory()->create([
            'cooperation_id' => $this->cooperation->id,
            'is_extensive_measure' => false,
        ]);

        UserActionPlanAdvice::withoutEvents(fn () => UserActionPlanAdvice::withoutGlobalScopes()->forceCreate([
            'user_id'                         => $this->building->user_id,
            'input_source_id'                 => InputSource::master()->id,
            'user_action_plan_advisable_type' => CooperationMeasureApplication::class,
            'user_action_plan_advisable_id'   => $measure->id,
            'costs'                           => $measure->costs,
            'category'                        => 'to-do',
            'visible'                         => true,
        ]));

        // The woonplan would send the resident straight back here.
        Livewire::test(AwaitingAdvice::class, ['building' => $this->building, 'scan' => Scan::quick()])
            ->call('checkForAdvice')
            ->assertNoRedirect();
    }

    public function test_it_moves_on_to_the_woonplan_of_the_cooperation_once_the_advice_is_in(): void
    {
        $component = Livewire::test(AwaitingAdvice::class, ['building' => $this->building, 'scan' => Scan::quick()]);

        // The advice arrives on the webhook while the page is open.
        $this->giveAdvice();

        $component->call('checkForAdvice')
            ->assertRedirect($this->woonplanUrl());
    }

    public function test_it_keeps_waiting_while_the_advice_is_being_imported(): void
    {
        $component = Livewire::test(AwaitingAdvice::class, ['building' => $this->building, 'scan' => Scan::quick()]);

        // The callback is cleared before the import starts; only the import says the advice is coming.
        app(AdviceImportStatus::class)->start($this->building, EventType::RESIDENT_SCAN_FINISHED);
        $this->fetchCallback(EventType::RESIDENT_SCAN_FINISHED);

        $component->call('checkForAdvice')
            ->assertNoRedirect();
    }

    public function test_it_stops_waiting_once_an_import_left_no_plan(): void
    {
        $component = Livewire::test(AwaitingAdvice::class, ['building' => $this->building, 'scan' => Scan::quick()]);

        // Fetched and imported, but nothing came of it: an import that failed, or advised nothing.
        $this->fetchCallback(EventType::RESIDENT_SCAN_FINISHED);

        // The woonplan invites the resident to do the check again, rather than this waiting for good.
        $component->call('checkForAdvice')
            ->assertRedirect($this->woonplanUrl());
    }

    public function test_the_check_of_the_coach_is_not_the_one_the_resident_waits_for(): void
    {
        $component = Livewire::test(AwaitingAdvice::class, ['building' => $this->building, 'scan' => Scan::quick()]);

        $this->receiveCallback(EventType::COACH_SCAN_FINISHED);
        $this->fetchCallback(EventType::RESIDENT_SCAN_FINISHED);

        // The woonplan would show the invitation, not this: it only waits for the own flow.
        $component->call('checkForAdvice')
            ->assertRedirect($this->woonplanUrl());
    }
}
