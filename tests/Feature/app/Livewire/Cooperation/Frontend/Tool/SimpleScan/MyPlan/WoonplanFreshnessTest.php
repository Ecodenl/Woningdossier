<?php

namespace Tests\Feature\app\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\SmartTwin\EventType;
use App\Helpers\HoomdossierSession;
use App\Helpers\RoleHelper;
use App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan\WoonplanFreshness;
use App\Models\Building;
use App\Models\Cooperation;
use App\Models\InputSource;
use App\Models\Role;
use App\Models\Scan;
use App\Models\SmartTwinPackage;
use App\Models\User;
use App\Services\SmartTwin\AdviceImportStatus;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The woonplan stays open in the tab the resident left for SmartTwin, and the new advice arrives on
 * a webhook. These hold the component to noticing it, and to not reloading halfway an import.
 *
 * Like AwaitingAdviceTest, the cooperation is deliberately not set as a URL default: the poll comes
 * in on /livewire/update, outside the cooperation middleware.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class WoonplanFreshnessTest extends TestCase
{
    use RefreshDatabase;


    private Cooperation $cooperation;
    private Building $building;
    private AdviceImportStatus $status;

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

        $this->status = app(AdviceImportStatus::class);
    }

    private function import(string $at): void
    {
        SmartTwinPackage::updateOrCreate(
            ['building_id' => $this->building->id],
            ['measure_application_ids' => [], 'imported_at' => $at],
        );
    }

    private function receiveCallback(): void
    {
        $this->building->setSmartTwinCallback(EventType::RESIDENT_SCAN_FINISHED, [
            'EventType' => EventType::RESIDENT_SCAN_FINISHED->value,
            'DossierId' => '100261',
        ]);
        // Quietly: the observer would fetch the results right away.
        $this->building->saveQuietly();
    }

    private function woonplan(bool $planShown = true): Testable
    {
        return Livewire::test(WoonplanFreshness::class, [
            'building'  => $this->building,
            'scan'      => Scan::quick(),
            'planShown' => $planShown,
        ]);
    }

    private function woonplanUrl(): string
    {
        return route('cooperation.frontend.tool.simple-scan.my-plan.index', [
            'cooperation' => $this->cooperation,
            'scan'        => Scan::quick(),
        ]);
    }

    public function test_nothing_happens_while_the_advice_stays_the_same(): void
    {
        $this->import('2026-12-01 10:00:00');

        $this->woonplan()
            ->call('check')
            ->assertSet('processing', false)
            ->assertSet('updated', false)
            ->assertNoRedirect()
            ->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin-import.updated.title'), false);
    }

    public function test_it_says_so_while_a_new_advice_is_on_its_way(): void
    {
        $this->import('2026-12-01 10:00:00');
        $this->receiveCallback();

        $this->woonplan()
            ->assertSet('processing', true)
            ->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin-import.processing.title'), false)
            // The customer's wording (HD-33). It promises a word once it is done, not a reload: with a
            // modal open, the page asks for a click instead.
            ->assertSee('Er is een nieuw advies van SmartTwin binnengekomen. We verwerken het in je woonplan en laten het je weten zodra dat klaar is.', false)
            ->assertDontSee('vanzelf ververst', false);
    }

    public function test_it_notices_a_callback_that_comes_in_while_the_page_is_open(): void
    {
        $this->import('2026-12-01 10:00:00');
        $component = $this->woonplan();

        $this->receiveCallback();

        $component->call('check')
            ->assertSet('processing', true)
            ->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin-import.processing.title'), false);
    }

    public function test_it_offers_the_new_woonplan_once_the_advice_is_in(): void
    {
        $this->import('2026-12-01 10:00:00');
        $component = $this->woonplan();

        $this->import('2026-12-14 09:30:00');

        $component->call('check')
            ->assertSet('updated', true)
            ->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin-import.updated.title'), false)
            ->assertSee(__('cooperation/frontend/tool.my-plan.smarttwin-import.updated.reload'), false)
            ->assertSee($this->woonplanUrl(), false);
    }

    public function test_a_modal_counts_as_open_by_its_state_rather_than_by_being_hidden(): void
    {
        $this->import('2026-12-01 10:00:00');
        $component = $this->woonplan();

        $this->import('2026-12-14 09:30:00');

        // Whether the reload really happens is up to the browser; this holds the notice to asking the
        // modal's state, and to trying again once the tab is back in view (HD-33). A modal closed in a
        // tab in the background is not hidden yet, so the old check on its style kept the notice.
        $component->call('check')
            ->assertSee('Alpine.$data(modal).opened === true', false)
            ->assertSee('x-init="reload()"', false)
            ->assertSeeInOrder(['x-on:visibilitychange.document=', 'reload();'], false)
            ->assertDontSee('display: none;', false);
    }

    public function test_the_first_advice_in_an_open_woonplan_counts_as_new(): void
    {
        // A woonplan from before SmartTwin: no package yet.
        $component = $this->woonplan();

        $this->import('2026-12-14 09:30:00');

        $component->call('check')->assertSet('updated', true);
    }

    public function test_it_does_not_reload_halfway_an_import(): void
    {
        $this->import('2026-12-01 10:00:00');
        $component = $this->woonplan();

        // The package is recorded before the import is quite done.
        $this->status->start($this->building, EventType::RESIDENT_SCAN_FINISHED);
        $this->import('2026-12-14 09:30:00');

        $component->call('check')->assertSet('updated', false)->assertSet('processing', true);

        $this->status->finish($this->building, EventType::RESIDENT_SCAN_FINISHED);

        $component->call('check')->assertSet('updated', true);
    }

    public function test_without_the_woonplan_on_the_page_it_waits_for_the_import_and_then_loads_it(): void
    {
        $this->status->start($this->building, EventType::RESIDENT_SCAN_FINISHED);
        $component = $this->woonplan(planShown: false);

        $component->call('check')->assertNoRedirect();

        $this->status->finish($this->building, EventType::RESIDENT_SCAN_FINISHED);

        $component->call('check')->assertRedirect($this->woonplanUrl());
    }

    public function test_without_the_woonplan_on_the_page_it_shows_no_notice_of_its_own(): void
    {
        $this->status->start($this->building, EventType::RESIDENT_SCAN_FINISHED);

        // The page shows the loader instead.
        $this->woonplan(planShown: false)
            ->assertDontSee(__('cooperation/frontend/tool.my-plan.smarttwin-import.processing.title'), false);
    }
}
