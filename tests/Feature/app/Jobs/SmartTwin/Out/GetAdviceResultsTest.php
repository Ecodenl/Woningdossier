<?php

namespace Tests\Feature\app\Jobs\SmartTwin\Out;

use App\Enums\SmartTwin\EventType;
use App\Jobs\SmartTwin\Out\GetAdviceResults;
use App\Models\Building;
use App\Services\SmartTwin\AdviceImportStatus;
use App\Services\SmartTwin\AdviceResultStorage;
use App\Services\SmartTwin\Api\Resources\Advice;
use App\Services\SmartTwin\Api\SmartTwinApi;
use App\Services\SmartTwin\Mapping\MappingReport;
use App\Services\SmartTwin\MappingReportStorage;
use App\Services\SmartTwin\SmartTwinService;
use Mockery;
use RuntimeException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GetAdviceResultsTest extends TestCase
{
    use RefreshDatabase;

    private function buildingWithCallback(): array
    {
        $callback = [
            'EventType' => EventType::RESIDENT_SCAN_FINISHED->value,
            'DossierId' => 'dossier-guid-1',
        ];

        $building = Building::factory()->withUser()->create();
        $building->setSmartTwinCallback(EventType::RESIDENT_SCAN_FINISHED, $callback);
        // Quietly: a saved callback dispatches this very job through the observer, and the job is
        // what is under test here.
        $building->saveQuietly();

        return [$building, $callback];
    }

    public function test_callback_is_cleared_without_fetching_when_smarttwin_calls_are_disabled(): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', false);

        $this->mock(SmartTwinApi::class)->shouldNotReceive('advice');

        [$building, $callback] = $this->buildingWithCallback();

        GetAdviceResults::dispatchSync($callback, $building->getKey());

        // Left in place, the nightly fallback cron would try the same callback again every night.
        $this->assertFalse($building->fresh()->hasSmartTwinCallback(EventType::RESIDENT_SCAN_FINISHED));
    }

    public function test_callback_is_cleared_without_fetching_for_a_cooperation_that_does_not_take_part(): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', true);

        $this->mock(SmartTwinApi::class)->shouldNotReceive('advice');

        [$building, $callback] = $this->buildingWithCallback();
        $building->user->cooperation->update(['smarttwin_enabled' => false]);

        GetAdviceResults::dispatchSync($callback, $building->getKey());

        $this->assertFalse($building->fresh()->hasSmartTwinCallback(EventType::RESIDENT_SCAN_FINISHED));
    }

    /**
     * Fetching works and the results are stored; what happens in processResults() is up to the test.
     */
    private function fetchable(callable $processResults): void
    {
        config()->set('hoomdossier.services.smarttwin.enabled', true);

        $advice = Mockery::mock(Advice::class);
        $advice->shouldReceive('getQuickScanResults')->andReturn(['current' => []]);
        $this->mock(SmartTwinApi::class)->shouldReceive('advice')->andReturn($advice);
        $this->mock(AdviceResultStorage::class)->shouldReceive('storeRaw');
        $this->mock(MappingReportStorage::class)->shouldReceive('store');
        $this->mock(SmartTwinService::class)->shouldReceive('processResults')->andReturnUsing($processResults);
    }

    public function test_the_advice_is_on_its_way_from_before_the_callback_is_cleared(): void
    {
        [$building, $callback] = $this->buildingWithCallback();
        $building->user->cooperation->update(['smarttwin_enabled' => true]);
        $status = app(AdviceImportStatus::class);

        // The service is mocked, so it marks nothing itself: whatever is marked here, the job did.
        $this->fetchable(function (Building $building) use ($status) {
            $fresh = $building->fresh();
            $this->assertFalse($fresh->hasSmartTwinCallback(EventType::RESIDENT_SCAN_FINISHED));
            // Without this, someone waiting for the advice would be sent back to the invitation.
            $this->assertTrue($status->isAwaitingAdvice($fresh, EventType::RESIDENT_SCAN_FINISHED));

            return new MappingReport($building, EventType::RESIDENT_SCAN_FINISHED, null);
        });

        GetAdviceResults::dispatchSync($callback, $building->getKey());

        $this->assertFalse($status->isImporting($building->fresh()));
    }

    public function test_a_failed_import_does_not_leave_the_advice_on_its_way(): void
    {
        [$building, $callback] = $this->buildingWithCallback();
        $building->user->cooperation->update(['smarttwin_enabled' => true]);

        $this->fetchable(fn () => throw new RuntimeException('The mapping broke.'));

        try {
            GetAdviceResults::dispatchSync($callback, $building->getKey());
            $this->fail('Expected the import to fail.');
        } catch (RuntimeException) {
        }

        $this->assertFalse(app(AdviceImportStatus::class)->isImporting($building->fresh()));
    }
}
