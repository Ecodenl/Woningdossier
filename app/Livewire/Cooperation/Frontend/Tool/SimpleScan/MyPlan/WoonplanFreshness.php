<?php

namespace App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan;

use App\Helpers\HoomdossierSession;
use App\Models\Building;
use App\Models\Scan;
use App\Services\SmartTwin\AdviceImportStatus;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Keeps an open woonplan in step with SmartTwin. Its advice arrives on a webhook, in a request of its
 * own, often while the woonplan is still open in the tab the resident or coach left for SmartTwin.
 * The import replaces the advices with new rows, so a woonplan that stays open is not only out of
 * date: acting on one of its cards points at an advice that no longer exists.
 *
 * While a new advice is on its way, it says so. Once it is in, the page reloads, unless a modal is
 * open: then whoever is filling it in decides when, with the button in the notice.
 *
 * Without the woonplan on the page (planShown false: an import was running when it was loaded) it
 * only waits for the import to finish, and then loads the woonplan.
 */
class WoonplanFreshness extends Component
{
    #[Locked]
    public Building $building;

    #[Locked]
    public Scan $scan;

    /** The woonplan as it was when the page was loaded; see AdviceImportStatus::version(). */
    #[Locked]
    public ?string $version = null;

    #[Locked]
    public bool $planShown = true;

    public bool $processing = false;
    public bool $updated = false;

    public function mount(Building $building, Scan $scan, bool $planShown = true): void
    {
        $this->building = $building;
        $this->scan = $scan;
        $this->planShown = $planShown;

        $status = app(AdviceImportStatus::class);
        $this->version = $status->version($building);
        $this->processing = $status->isProcessing($building);
    }

    public function render(): View
    {
        return view('livewire.cooperation.frontend.tool.simple-scan.my-plan.woonplan-freshness', [
            'woonplanUrl' => $this->woonplanUrl(),
        ]);
    }

    // Called from wire:poll, and when the tab comes back into view.
    public function check(): void
    {
        if ($this->updated) {
            return;
        }

        $status = app(AdviceImportStatus::class);
        $building = $this->building->refresh();

        if (! $this->planShown) {
            if (! $status->isImporting($building)) {
                $this->redirect($this->woonplanUrl());
            }

            return;
        }

        $this->processing = $status->isProcessing($building);

        // Not halfway: the package is recorded before the import is quite done.
        if (! $status->isImporting($building) && $status->version($building) !== $this->version) {
            $this->updated = true;
        }
    }

    private function woonplanUrl(): string
    {
        // The poll comes in on /livewire/update, which does not run the cooperation middleware, so
        // the cooperation is not set as a URL default and has to be passed along explicitly.
        return route('cooperation.frontend.tool.simple-scan.my-plan.index', [
            'cooperation' => HoomdossierSession::getCooperation(true),
            'scan' => $this->scan,
        ]);
    }
}
