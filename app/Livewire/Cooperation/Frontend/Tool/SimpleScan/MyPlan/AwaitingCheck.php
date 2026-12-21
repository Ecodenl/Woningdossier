<?php

namespace App\Livewire\Cooperation\Frontend\Tool\SimpleScan\MyPlan;

use App\Enums\SmartTwin\EventType;
use App\Helpers\HoomdossierSession;
use App\Models\Building;
use App\Models\Scan;
use App\Services\SmartTwin\AdviceImportStatus;
use App\Services\WoonplanService;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Sits on the invitation to do the check. The check is done in SmartTwin, in a tab of its own, so
 * this page stays open behind it and has to notice by itself when the advice comes in: then it
 * moves on to the woonplan, which shows the advice being processed, or the plan.
 *
 * It asks the same questions the controller asks (see MyPlanController::smartTwinEmptyState()), so
 * it moves on exactly when a reload would show something else.
 */
class AwaitingCheck extends Component
{
    #[Locked]
    public Building $building;

    #[Locked]
    public Scan $scan;

    /** The flow of whoever is looking; their own check is the one this page waits for. */
    #[Locked]
    public ?EventType $eventType = null;

    public function mount(Building $building, Scan $scan): void
    {
        $this->building = $building;
        $this->scan = $scan;
        $this->eventType = EventType::tryFromInputSource(HoomdossierSession::getInputSource(true));
    }

    public function render(): View
    {
        return view('livewire.cooperation.frontend.tool.simple-scan.my-plan.awaiting-check');
    }

    // Called from wire:poll, and when the tab comes back into view.
    public function check(): void
    {
        $building = $this->building->refresh();

        $hasPlan = WoonplanService::init($building)->scan($this->scan)->hasPlan();

        if ($hasPlan || app(AdviceImportStatus::class)->isAwaitingAdvice($building, $this->eventType)) {
            // The poll comes in on /livewire/update, which does not run the cooperation middleware, so
            // the cooperation is not set as a URL default and has to be passed along explicitly.
            $this->redirectRoute(
                'cooperation.frontend.tool.simple-scan.my-plan.index',
                ['cooperation' => HoomdossierSession::getCooperation(true), 'scan' => $this->scan],
            );
        }
    }
}
