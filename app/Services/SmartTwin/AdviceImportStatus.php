<?php

namespace App\Services\SmartTwin;

use App\Enums\SmartTwin\EventType;
use App\Models\Building;
use App\Models\SmartTwinPackage;
use Illuminate\Support\Facades\Cache;

/**
 * Where SmartTwin's advice for a building stands, as far as an open woonplan needs to know: is a
 * new advice on its way, and has one come in since the page was loaded.
 *
 * Two moments count as "on its way". The webhook stored a callback whose results have not been
 * fetched yet, which can take hours (a SmartTwin outage, or the nightly fallback cron). And the
 * import itself, which runs after the callback has been cleared and takes seconds: it empties the
 * action plan before refilling it, so a page loaded in between would show half a plan.
 *
 * The import is marked in the cache rather than the database: the worker that runs it and the web
 * request that asks share the cache already (see SmartTwinEventSubscriber's dispatch lock). The
 * marker expires on its own, so a worker that dies halfway does not leave the woonplan waiting.
 */
class AdviceImportStatus
{
    private const string KEY_PREFIX = 'smarttwin-importing-';

    // Well past what an import takes, short enough that a stale marker clears itself soon.
    private const int TTL_SECONDS = 600;

    public function start(Building $building, EventType $eventType): void
    {
        Cache::put($this->key($building, $eventType), true, self::TTL_SECONDS);
    }

    public function finish(Building $building, EventType $eventType): void
    {
        Cache::forget($this->key($building, $eventType));
    }

    /**
     * Whether an import is writing to the building right now. Per flow, so the resident's and the
     * coach's import, which may run side by side, do not clear each other's marker.
     */
    public function isImporting(Building $building): bool
    {
        foreach (EventType::cases() as $eventType) {
            if ($eventType->bringsResults() && Cache::has($this->key($building, $eventType))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a new advice is on its way: received but not fetched yet, or being imported. Any
     * flow: once SmartTwin made the woonplan it is one for resident and coach alike.
     */
    public function isProcessing(Building $building): bool
    {
        return ! empty($building->getSmartTwinCallbacks()) || $this->isImporting($building);
    }

    /**
     * Whether a woonplan without a plan should say the advice is on its way, rather than invite to do
     * the check: the flow's own callback is open, or an import is writing (its callback is cleared by
     * then). Only the own flow's callback: someone else's check is not one this person is waiting for.
     *
     * The one answer the empty woonplan, and the components that watch it, go on; see MyPlanController.
     */
    public function isAwaitingAdvice(Building $building, ?EventType $eventType): bool
    {
        return ($eventType instanceof EventType && $building->hasSmartTwinCallback($eventType))
            || $this->isImporting($building);
    }

    /**
     * What identifies the woonplan SmartTwin last put in place: when its package was imported. An
     * import that advised nothing leaves the plan, and this, as they were.
     */
    public function version(Building $building): ?string
    {
        return SmartTwinPackage::where('building_id', $building->id)
            ->value('imported_at')
            ?->toIso8601String();
    }

    private function key(Building $building, EventType $eventType): string
    {
        return self::KEY_PREFIX . "{$building->id}-{$eventType->value}";
    }
}
