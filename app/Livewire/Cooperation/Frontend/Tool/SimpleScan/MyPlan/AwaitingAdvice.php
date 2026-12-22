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
 * Sits on the woonplan while SmartTwin is still working on the advice, and moves the resident along
 * once there is something to show.
 *
 * Polling is the only way to notice: the results arrive on a webhook, in a request of their own.
 */
class AwaitingAdvice extends Component
{
    public Building $building;
    public Scan $scan;

    /** The flow of whoever is looking; their own advice is the one this page waits for. */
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
        return view('livewire.cooperation.frontend.tool.simple-scan.my-plan.awaiting-advice');
    }

    // Called from wire:poll
    public function checkForAdvice(): void
    {
        $building = $this->building->refresh();

        // Deliberately the same questions the controller asks (see MyPlanController::smartTwinEmptyState()),
        // so this component and the controller cannot disagree. Moves on once there is a plan, and also
        // once nothing says an advice is on its way any more: an import that failed, or that advised
        // nothing, leaves no plan, and the resident would otherwise wait here for good. The woonplan
        // then invites them to do the check again.
        $hasPlan = WoonplanService::init($building)
            ->scan($this->scan)
            ->hasPlan();

        if ($hasPlan || ! app(AdviceImportStatus::class)->isAwaitingAdvice($building, $this->eventType)) {
            // The poll comes in on /livewire/update, which does not run the cooperation middleware, so
            // the cooperation is not set as a URL default and has to be passed along explicitly.
            $this->redirectRoute(
                'cooperation.frontend.tool.simple-scan.my-plan.index',
                ['cooperation' => HoomdossierSession::getCooperation(true), 'scan' => $this->scan],
            );
        }
    }
}
