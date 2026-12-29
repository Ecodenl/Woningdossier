<?php

namespace Tests\Feature\app\Http\Controllers\Cooperation\Frontend\Tool\SimpleScan;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\AdviceSource;
use App\Enums\SmartTwin\EventType;
use App\Helpers\HoomdossierSession;
use App\Helpers\RoleHelper;
use App\Jobs\RefreshRegulationsForUserActionPlanAdvice;
use App\Jobs\SmartTwin\Out\GetBuildingData;
use App\Livewire\Cooperation\Frontend\Tool\SimpleScan\CustomChanges;
use App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan\AwaitingCheck;
use App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan\WoonplanFreshness;
use App\Models\Building;
use App\Models\Cooperation;
use App\Models\CooperationMeasureApplication;
use App\Models\CustomMeasureApplication;
use App\Models\InputSource;
use App\Models\MeasureApplication;
use App\Models\Role;
use App\Models\Scan;
use App\Models\Step;
use App\Models\SubStep;
use App\Models\User;
use App\Models\UserActionPlanAdvice;
use App\Services\SmartTwin\AdviceImportStatus;
use App\Services\SmartTwin\Api\UserRole;
use App\Services\SmartTwin\SmartTwinDeeplinkService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * An empty woonplan means something different depending on the mode. Without SmartTwin there is
 * always an unanswered question to send the resident back to. With it, the questions are asked
 * elsewhere, so there are two other things it can mean: the check has not been done, or it has and
 * the advice is still coming.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class MyPlanControllerTest extends TestCase
{
    use RefreshDatabase;


    private Cooperation $cooperation;
    private Building $building;
    private Scan $scan;

    protected function setUp(): void
    {
        parent::setUp();

        // These render a full page; the asset manifest is a build artefact CI does not produce.
        $this->withoutVite();

        $this->cooperation = Cooperation::factory()->create();
        $this->scan = Scan::findByShort(Scan::QUICK);
        $this->cooperation->scans()->attach($this->scan->id);

        $resident = User::factory()
            ->withAccount()
            ->asResident()
            ->create(['cooperation_id' => $this->cooperation->id, 'allow_access' => true]);

        $this->building = Building::factory()->create(['user_id' => $resident->id]);

        $inputSource = InputSource::findByShort(InputSource::RESIDENT_SHORT);

        $this->actingAs($resident->account);
        HoomdossierSession::setCooperation($this->cooperation);
        HoomdossierSession::setHoomdossierSessions(
            $this->building,
            $inputSource,
            $inputSource,
            Role::findByName(RoleHelper::ROLE_RESIDENT),
        );

        // The guard is skipped locally and in testing, which would hand every case the filled
        // woonplan and make these tests prove nothing.
        config()->set('hoomdossier.skip_woonplan_guard', false);
    }

    private function enableSmartTwin(bool $enabled): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', $enabled);
    }

    /**
     * Accounts get their SmartTwin id when they are created; the factory knows nothing about that.
     */
    private function linkSmartTwinAccount(): void
    {
        $account = $this->building->user->account;
        $account->linkSmartTwinUser('st-user-1', UserRole::Resident);

        // Hoomdossier::account() hands back the authenticated instance, which was handed to the
        // guard before the link and would still be showing no id.
        $this->actingAs($account->fresh());
    }

    private function visitWoonplan()
    {
        return $this->get(route('cooperation.frontend.tool.simple-scan.my-plan.index', [
            'cooperation' => $this->cooperation,
            'scan' => $this->scan,
        ]));
    }

    public function test_without_smart_twin_an_empty_woonplan_redirects_into_the_scan(): void
    {
        $this->enableSmartTwin(false);

        $response = $this->visitWoonplan();

        $response->assertRedirect();
        $this->assertStringContainsString(
            $this->scan->short,
            $response->headers->get('Location'),
            'Expected to be sent back into the scan.',
        );
    }

    public function test_an_empty_woonplan_redirects_into_the_scan_when_the_cooperation_does_not_take_part(): void
    {
        $this->enableSmartTwin(true);
        $this->cooperation->update(['smarttwin_enabled' => false]);
        $this->linkSmartTwinAccount();

        $response = $this->visitWoonplan();

        $response->assertRedirect();
        $this->assertStringContainsString(
            $this->scan->short,
            $response->headers->get('Location'),
            'Expected to be sent back into the scan.',
        );
    }

    public function test_with_smart_twin_an_empty_woonplan_invites_the_resident_to_do_the_check(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin.button'), false);
        // White like a general notice, the button purple like the other buttons of the tool.
        $response->assertSee('<div class="tile tile-white max-w-2xl text-center">', false);
        $response->assertSeeInOrder([
            '<button type="submit" class="btn btn-purple">',
            __('cooperation/frontend/tool.my-plan.smarttwin.button'),
        ], false);
    }

    public function test_the_invitation_watches_for_the_check_done_in_the_smart_twin_tab(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        $this->visitWoonplan()
            ->assertOk()
            ->assertSee(__('cooperation/frontend/tool.my-plan.start-check.body'), false)
            ->assertSeeLivewire(AwaitingCheck::class);
    }

    public function test_an_empty_woonplan_shows_why_the_hand_off_failed(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // A second coach while the first one has the advice session open: there is no advice yet,
        // so the hand-off comes back to the invitation rather than to a filled woonplan.
        $response = $this->get(route('cooperation.frontend.tool.simple-scan.my-plan.index', [
            'cooperation' => $this->cooperation,
            'scan' => $this->scan,
            'smarttwin_error' => 'advice_in_progress',
        ]));

        $response->assertOk();
        $response->assertSee(__('cooperation/frontend/tool.my-plan.start-check.body'), false);
        $response->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin.errors.advice_in_progress'), false);
    }

    public function test_the_check_is_not_offered_without_a_smart_twin_account(): void
    {
        $this->enableSmartTwin(true);
        Exceptions::fake();

        $response = $this->visitWoonplan();

        $response->assertOk();
        // The factory account has no SmartTwin id, so there is nowhere to send them.
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin.button'), false);
        $response->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin.errors.not_configured'), false);

        // The page stays up, but this is not supposed to happen, so it gets reported.
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_the_check_is_not_offered_when_the_smart_twin_user_is_for_the_other_role(): void
    {
        $this->enableSmartTwin(true);
        Exceptions::fake();

        // An account gets one SmartTwin user and coach wins when it holds both roles, so someone
        // who coaches elsewhere carries an Advisor user into their own resident session. SmartTwin
        // refuses a quick-scan link for that, so the button would lead to an error.
        $account = $this->building->user->account;
        $account->linkSmartTwinUser('st-user-1', UserRole::Advisor);
        $this->actingAs($account->fresh());

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin.button'), false);

        // A known trade-off of one user per account, not a fault of ours.
        Exceptions::assertNothingReported();
    }

    public function test_a_role_smart_twin_has_no_tool_for_is_not_reported(): void
    {
        $this->enableSmartTwin(true);
        Exceptions::fake();

        // A coordinator is skipped when SmartTwin users are created, so having no id is by design
        // rather than a fault. Reporting it would bury the case that is a fault in noise.
        // withBuilding() because every real user has one: registration and admin creation both go
        // through UserService::create(), which makes one. The factory does not, and
        // isFillingToolForOtherBuilding() compares against the user's own building.
        $coordinator = User::factory()
            ->withAccount()
            ->withBuilding()
            ->asCoordinator()
            ->create(['cooperation_id' => $this->cooperation->id]);

        $inputSource = InputSource::findByShort(InputSource::COOPERATION_SHORT);

        $this->actingAs($coordinator->account);
        HoomdossierSession::setHoomdossierSessions(
            $this->building,
            $inputSource,
            $inputSource,
            Role::findByName(RoleHelper::ROLE_COORDINATOR),
        );

        $this->visitWoonplan();

        Exceptions::assertNothingReported();
    }

    public function test_the_invitation_shows_even_when_the_scan_says_it_is_done(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // The guard is skipped on local and accept, and a building that filled the scan in before
        // SmartTwin was switched on has its steps completed. Either way the scan reports "done"
        // while there is nothing to put on the board.
        config()->set('hoomdossier.skip_woonplan_guard', true);
        config()->set('app.env', 'accept');

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin.button'), false);
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.categories.' . \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO), false);
    }

    public function test_the_woonplan_shows_as_soon_as_there_is_an_advice(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        UserActionPlanAdvice::withoutGlobalScopes()->create([
            'user_id' => $this->building->user->id,
            'input_source_id' => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id' => MeasureApplication::first()->id,
            'category' => \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO,
        ]);

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.start-check.body'), false);
    }

    public function test_small_measures_alone_do_not_replace_the_invitation(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // The quick scan still asks about small measures, and answering them calculates these. They
        // are no plan yet, and SmartTwin's first advice leaves them where they are.
        $measure = MeasureApplication::where('step_id', Step::findByShort('small-measures')->id)->first();
        UserActionPlanAdvice::withoutGlobalScopes()->create([
            'user_id' => $this->building->user->id,
            'input_source_id' => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id' => $measure->id,
            'step_id' => $measure->step_id,
            'category' => \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO,
        ]);

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertSee(__('cooperation/frontend/tool.my-plan.start-check.body'), false);
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin.report-first.title'), false);
    }

    public function test_measures_ticked_under_woonwensen_do_not_replace_the_invitation(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();
        Bus::fake([GetBuildingData::class, RefreshRegulationsForUserActionPlanAdvice::class]);

        // "Welke zaken vervangen" can be answered before the check, for instance right after a
        // reset. Ticking a measure there puts it in the action plan straight away, but that is no
        // plan yet: it waits for SmartTwin's first advice.
        CooperationMeasureApplication::factory()->create([
            'cooperation_id' => $this->cooperation->id,
            'is_extensive_measure' => false,
        ]);

        Livewire::test(CustomChanges::class, ['scan' => $this->scan])
            ->set('selectedCooperationMeasureApplications', ['0'])
            ->set('customMeasureApplicationsFormData.0.name', 'Nieuwe vloer')
            ->set('customMeasureApplicationsFormData.0.info', 'Een beschrijving')
            ->set('customMeasureApplicationsFormData.0.costs.from', '1000')
            ->call('save', 0)
            ->assertHasNoErrors();

        $master = InputSource::findByShort(InputSource::MASTER_SHORT);
        $advices = $this->building->user->userActionPlanAdvices()->withInvisible()->forInputSource($master);
        $this->assertTrue((clone $advices)->where('user_action_plan_advisable_type', CooperationMeasureApplication::class)->exists());
        $this->assertTrue((clone $advices)->where('user_action_plan_advisable_type', CustomMeasureApplication::class)->exists());

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertSee(__('cooperation/frontend/tool.my-plan.start-check.body'), false);
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin.report-first.title'), false);
    }

    public function test_an_advice_of_smart_twin_is_a_plan_even_for_a_small_measure(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // A small measure coupled to a SmartTwin solution comes in as an advice in the small
        // measures step. It is SmartTwin's advice all the same, so the woonplan has to show it.
        $measure = MeasureApplication::where('step_id', Step::findByShort('small-measures')->id)->first();
        UserActionPlanAdvice::withoutGlobalScopes()->create([
            'user_id' => $this->building->user->id,
            'input_source_id' => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id' => $measure->id,
            'step_id' => $measure->step_id,
            'category' => \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO,
            'source' => AdviceSource::SMART_TWIN,
        ]);

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.start-check.body'), false);
    }

    private function giveSmartTwinAdvice(): void
    {
        UserActionPlanAdvice::withoutGlobalScopes()->create([
            'user_id' => $this->building->user->id,
            'input_source_id' => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id' => MeasureApplication::findByShort('cavity-wall-insulation')->id,
            'category' => \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO,
            'source' => AdviceSource::SMART_TWIN,
        ]);
    }

    public function test_the_woonplan_watches_for_a_new_advice_of_smart_twin(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();
        $this->giveSmartTwinAdvice();

        $this->visitWoonplan()
            ->assertOk()
            ->assertSeeLivewire(WoonplanFreshness::class)
            ->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin-import.loading'), false);
    }

    public function test_the_woonplan_does_not_watch_for_smart_twin_without_it(): void
    {
        $this->enableSmartTwin(false);

        UserActionPlanAdvice::withoutGlobalScopes()->create([
            'user_id' => $this->building->user->id,
            'input_source_id' => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id' => MeasureApplication::first()->id,
            'category' => \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO,
        ]);

        $this->visitWoonplan()
            ->assertOk()
            ->assertDontSeeLivewire(WoonplanFreshness::class);
    }

    public function test_the_woonplan_waits_for_an_import_that_is_halfway(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();
        $this->giveSmartTwinAdvice();

        app(AdviceImportStatus::class)->start($this->building, EventType::RESIDENT_SCAN_FINISHED);

        // The plan is emptied before it is refilled; what is there now is no plan to act on.
        $this->visitWoonplan()
            ->assertOk()
            ->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin-import.loading'), false)
            ->assertSeeLivewire(WoonplanFreshness::class)
            ->assertDontSeeLivewire(\App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan\Form::class);
    }

    public function test_the_first_advice_being_imported_is_awaited_rather_than_asked_for_again(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // The callback is cleared before the import starts: nothing but the import says the advice
        // is coming.
        app(AdviceImportStatus::class)->start($this->building, EventType::RESIDENT_SCAN_FINISHED);

        $this->visitWoonplan()
            ->assertOk()
            ->assertSee(__('cooperation/frontend/tool.my-plan.awaiting-advice.body'), false)
            ->assertDontSee(__('cooperation/frontend/tool.my-plan.start-check.body'), false);
    }

    public function test_the_woonplan_leaves_the_files_to_the_smart_twin_navigation(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        $this->assertTheFilesAreOnlyInTheNavigation();
    }

    public function test_the_woonplan_leaves_the_files_to_the_navigation_without_smart_twin(): void
    {
        $this->enableSmartTwin(false);

        $this->assertTheFilesAreOnlyInTheNavigation();
    }

    /**
     * The files are reached through the main navigation on every page, so the woonplan has no
     * button of its own for them.
     */
    private function assertTheFilesAreOnlyInTheNavigation(): void
    {
        UserActionPlanAdvice::withoutGlobalScopes()->create([
            'user_id' => $this->building->user->id,
            'input_source_id' => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id' => MeasureApplication::first()->id,
            'category' => \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO,
        ]);

        $filesUrl = route('cooperation.frontend.tool.simple-scan.my-plan.media', [
            'cooperation' => $this->cooperation,
            'scan' => $this->scan,
        ]);

        $this->visitWoonplan()
            ->assertOk()
            ->assertDontSeeText('Bestanden bekijken')
            ->assertSee($filesUrl, false);
    }

    public function test_the_sub_nav_of_the_quick_scan_lists_what_hoomdossier_still_asks(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        $response = $this->visitWoonplan();

        $response->assertOk();
        $this->assertSubNavItems(
            [
                __('cooperation/frontend/layouts.sub-nav.my-questions'),
                __('cooperation/frontend/layouts.sub-nav.living-requirements'),
                __('cooperation/frontend/layouts.sub-nav.small-measures'),
                __('cooperation/frontend/tool.my-plan.label'),
            ],
            $response->getContent(),
        );
    }

    public function test_woonwensen_in_the_sub_nav_of_the_quick_scan_passes_my_questions_by(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // "Mijn vragen" has an entry of its own and is optional; with both entries pointing at it,
        // the rest of Woonwensen was reachable only through its "Verder" button.
        $step = $this->scan->steps()->where('short', 'living-requirements')->first();
        $expectedSubStep = $step->subSteps()->withoutOptional()->orderBy('order')->first();

        $response = $this->visitWoonplan();

        $response->assertOk();
        $this->assertNotSame(SubStep::MY_QUESTIONS_SLUG, $expectedSubStep->slug);
        $this->assertStringEndsWith(
            "/{$step->slug}/{$expectedSubStep->slug}",
            $this->subNavUrl(__('cooperation/frontend/layouts.sub-nav.living-requirements'), $response->getContent()),
        );
        $this->assertStringEndsWith(
            "/{$step->slug}/" . SubStep::MY_QUESTIONS_SLUG,
            $this->subNavUrl(__('cooperation/frontend/layouts.sub-nav.my-questions'), $response->getContent()),
        );
    }

    public function test_the_sub_nav_of_the_lite_scan_leaves_out_what_smart_twin_answers(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // The building also has the quick scan, so SmartTwin answers the lite scan's building data,
        // usage and current state, and those steps are not asked. The lite scan has no "Mijn
        // vragen" of its own; with the quick scan's list the resident saw only the woonplan.
        $this->scan = Scan::findByShort(Scan::LITE);
        $this->cooperation->scans()->attach($this->scan->id);

        $response = $this->visitWoonplan();

        $response->assertOk();
        $this->assertSubNavItems(
            [
                ...$this->scan->steps()
                    ->whereIn('short', ['living-requirements-lite', 'small-measures-lite'])
                    ->orderBy('order')
                    ->get()
                    ->pluck('name')
                    ->all(),
                __('cooperation/frontend/tool.my-plan.label'),
            ],
            $response->getContent(),
        );
    }

    public function test_the_sub_nav_of_the_lite_scan_lists_all_of_its_steps_for_a_building_with_only_the_lite_scan(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // Never sent to SmartTwin, so every question is still asked here.
        $this->scan = Scan::findByShort(Scan::LITE);
        $this->cooperation->scans()->sync([$this->scan->id]);

        // A lite-only building gets the woonplan only once the scan is done, which is beside the
        // point here; the navigation is the same either way.
        config()->set('hoomdossier.skip_woonplan_guard', true);

        $response = $this->visitWoonplan();

        $response->assertOk();
        $this->assertSubNavItems(
            [
                ...$this->scan->steps()->orderBy('order')->get()->pluck('name')->all(),
                __('cooperation/frontend/tool.my-plan.label'),
            ],
            $response->getContent(),
        );
    }

    public function test_the_lite_woonplan_offers_the_check_when_the_building_also_has_the_quick_scan(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // Both scans fill the same woonplan, and the quick scan is SmartTwin's.
        $this->scan = Scan::findByShort(Scan::LITE);
        $this->cooperation->scans()->attach($this->scan->id);

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin.button'), false);
    }

    public function test_a_building_with_only_the_lite_scan_keeps_the_woonplan_without_smart_twin(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // SmartTwin's check is a quick scan, so a building without one has nothing to do there. Its
        // empty woonplan sends the resident back into the scan, as it does without SmartTwin.
        $this->scan = Scan::findByShort(Scan::LITE);
        $this->cooperation->scans()->sync([$this->scan->id]);

        $response = $this->visitWoonplan();

        $response->assertRedirect();
        $this->assertStringContainsString(
            $this->scan->short,
            $response->headers->get('Location'),
            'Expected to be sent back into the lite scan.',
        );
    }

    public function test_a_building_with_only_the_lite_scan_is_not_handed_off_to_smart_twin(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        $this->scan = Scan::findByShort(Scan::LITE);
        $this->cooperation->scans()->sync([$this->scan->id]);

        // The button is not there, but the route is; posting to it must not reach SmartTwin either.
        $this->mock(SmartTwinDeeplinkService::class)->shouldNotReceive('handoff');

        $response = $this->post(route('cooperation.frontend.tool.simple-scan.my-plan.smarttwin', [
            'cooperation' => $this->cooperation,
            'scan' => $this->scan,
        ]));

        $response->assertRedirect(route('cooperation.frontend.tool.simple-scan.my-plan.index', [
            'cooperation' => $this->cooperation,
            'scan' => $this->scan,
        ]));
    }

    private function addAdvice(?AdviceSource $source = null): void
    {
        UserActionPlanAdvice::withoutGlobalScopes()->create([
            'user_id' => $this->building->user->id,
            'input_source_id' => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'user_action_plan_advisable_type' => MeasureApplication::class,
            'user_action_plan_advisable_id' => MeasureApplication::first()->id,
            'category' => \App\Services\UserActionPlanAdviceService::CATEGORY_TO_DO,
            'source' => $source,
        ]);
    }

    public function test_a_woonplan_from_before_smart_twin_advises_a_report_first(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        // SmartTwin's first advice replaces the calculated measures, so the current plan is lost
        // unless it is kept in a report before the check.
        $this->addAdvice();

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin.report-first.title'), false);
        $response->assertSeeInOrder([
            '<button type="submit" class="btn btn-purple">',
            __('cooperation/frontend/tool.my-plan.smarttwin.button'),
        ], false);
    }

    public function test_no_report_is_advised_once_smart_twin_advised(): void
    {
        $this->enableSmartTwin(true);
        $this->linkSmartTwinAccount();

        $this->addAdvice();
        $this->addAdvice(AdviceSource::SMART_TWIN);

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin.report-first.title'), false);
    }

    public function test_no_report_is_advised_when_the_cooperation_does_not_take_part(): void
    {
        $this->enableSmartTwin(true);
        $this->cooperation->update(['smarttwin_enabled' => false]);
        $this->linkSmartTwinAccount();

        $this->addAdvice();

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin.report-first.title'), false);
    }

    public function test_no_report_is_advised_to_someone_who_cannot_go_to_smart_twin(): void
    {
        $this->enableSmartTwin(true);

        // An Advisor user in a resident session: there is no hand-off, so nothing to advise before.
        $account = $this->building->user->account;
        $account->linkSmartTwinUser('st-user-1', UserRole::Advisor);
        $this->actingAs($account->fresh());

        $this->addAdvice();

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin.report-first.title'), false);
    }

    /**
     * @param array<int, string> $expected
     */
    private function assertSubNavItems(array $expected, string $html): void
    {
        preg_match_all('/class="sub-nav-item[^"]*">\s*(.*?)\s*<\/a>/s', $html, $matches);

        $this->assertSame($expected, $matches[1]);
    }

    private function subNavUrl(string $label, string $html): string
    {
        preg_match_all('/<a href="([^"]*)" class="sub-nav-item[^"]*">\s*(.*?)\s*<\/a>/s', $html, $matches);

        $urls = array_combine($matches[2], $matches[1]);
        $this->assertArrayHasKey($label, $urls);

        return html_entity_decode($urls[$label]);
    }

    public function test_with_an_advice_in_flight_the_resident_waits_instead(): void
    {
        $this->enableSmartTwin(true);

        $this->building->setSmartTwinCallback(EventType::RESIDENT_SCAN_FINISHED, ['dossierId' => 'abc']);
        $this->building->save();

        $response = $this->visitWoonplan();

        $response->assertOk();
        $response->assertSee(__('cooperation/frontend/tool.my-plan.awaiting-advice.body'), false);
        $response->assertSee('<div class="tile tile-white max-w-2xl text-center">', false);
        $response->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin.button'), false);
    }
}
