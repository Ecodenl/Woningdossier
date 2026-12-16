<?php

namespace Tests\Feature\app\Services\SmartTwin;

use App\Enums\SmartTwin\EventType;
use App\Models\Building;
use App\Models\SmartTwinPackage;
use App\Services\SmartTwin\AdviceImportStatus;
use App\Services\SmartTwin\Mapping\MapperRegistry;
use App\Services\SmartTwin\DwellingRows;
use App\Services\SmartTwin\SmartTwinService;
use Database\Seeders\InputSourcesTableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

final class AdviceImportStatusTest extends TestCase
{
    use RefreshDatabase;

    private AdviceImportStatus $status;
    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(InputSourcesTableSeeder::class);

        $this->status = app(AdviceImportStatus::class);
        $this->building = Building::factory()->create();
    }

    public function test_an_import_is_running_between_start_and_finish(): void
    {
        $this->assertFalse($this->status->isImporting($this->building));

        $this->status->start($this->building, EventType::RESIDENT_SCAN_FINISHED);
        $this->assertTrue($this->status->isImporting($this->building));

        $this->status->finish($this->building, EventType::RESIDENT_SCAN_FINISHED);
        $this->assertFalse($this->status->isImporting($this->building));
    }

    public function test_the_import_of_one_flow_does_not_end_that_of_the_other(): void
    {
        $this->status->start($this->building, EventType::RESIDENT_SCAN_FINISHED);
        $this->status->start($this->building, EventType::COACH_SCAN_FINISHED);

        $this->status->finish($this->building, EventType::RESIDENT_SCAN_FINISHED);

        $this->assertTrue($this->status->isImporting($this->building));
    }

    public function test_an_import_is_per_building(): void
    {
        $this->status->start($this->building, EventType::RESIDENT_SCAN_FINISHED);

        $this->assertFalse($this->status->isImporting(Building::factory()->create()));
    }

    public function test_a_callback_waiting_to_be_fetched_is_an_advice_on_its_way(): void
    {
        $this->assertFalse($this->status->isProcessing($this->building));

        // The coach's: the woonplan is one for resident and coach alike.
        $this->building->setSmartTwinCallback(EventType::COACH_SCAN_FINISHED, ['DossierId' => '100261']);
        $this->building->saveQuietly();

        $this->assertTrue($this->status->isProcessing($this->building));
    }

    public function test_a_running_import_is_an_advice_on_its_way(): void
    {
        $this->status->start($this->building, EventType::COACH_SCAN_FINISHED);

        $this->assertTrue($this->status->isProcessing($this->building));
    }

    public function test_the_version_is_when_the_package_was_imported(): void
    {
        $this->assertNull($this->status->version($this->building));

        $package = SmartTwinPackage::create([
            'building_id'             => $this->building->id,
            'measure_application_ids' => [],
            'imported_at'             => '2026-12-01 10:00:00',
        ]);
        $first = $this->status->version($this->building);
        $this->assertNotNull($first);

        $package->update(['imported_at' => '2026-12-14 09:30:00']);

        $this->assertNotSame($first, $this->status->version($this->building));
    }

    public function test_processing_results_marks_the_import_while_it_runs(): void
    {
        $during = null;

        // The first thing the import writes; what it sees is what a woonplan loaded then would see.
        $this->mock(DwellingRows::class)
            ->shouldReceive('equalizeToMaster')
            ->andReturnUsing(function (Building $building) use (&$during) {
                $during = app(AdviceImportStatus::class)->isImporting($building);
            });

        $this->process();

        $this->assertTrue($during);
        $this->assertFalse($this->status->isImporting($this->building));
    }

    public function test_an_import_that_fails_does_not_leave_the_woonplan_waiting(): void
    {
        $this->mock(DwellingRows::class)
            ->shouldReceive('equalizeToMaster')
            ->andThrow(new RuntimeException('the database went away'));

        try {
            $this->process();
            $this->fail('The import should have failed.');
        } catch (RuntimeException) {
        }

        $this->assertFalse($this->status->isImporting($this->building));
    }

    private function process(): void
    {
        $this->app->instance(MapperRegistry::class, new MapperRegistry([]));

        app(SmartTwinService::class)->processResults(
            $this->building,
            ['current' => ['calculationResult' => ['energyLabel' => 'C']]],
            EventType::RESIDENT_SCAN_FINISHED,
        );
    }
}
