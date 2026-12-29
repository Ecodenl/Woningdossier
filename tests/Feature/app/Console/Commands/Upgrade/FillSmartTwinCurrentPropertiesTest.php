<?php

namespace Tests\Feature\app\Console\Commands\Upgrade;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\SmartTwin\EventType;
use App\Models\Building;
use App\Models\InputSource;
use App\Models\SmartTwinPackage;
use App\Models\User;
use App\Services\SmartTwin\AdviceResultStorage;
use App\Services\SmartTwin\HouseData;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class FillSmartTwinCurrentPropertiesTest extends TestCase
{
    use RefreshDatabase;


    private const COMMAND = 'upgrade:fill-smart-twin-current-properties';

    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(AdviceResultStorage::DISK);
        $this->building = User::first()->building;
    }

    /**
     * @return array<string, mixed>
     */
    private function properties(int $facadeType): array
    {
        return ['facadeAssemblies' => [['orientation' => 5, 'facades' => [
            ['facadeType' => $facadeType, 'rcValue' => 0.35, 'area' => 20.5, 'id' => 'f'],
        ]]]];
    }

    private function store(EventType $eventType, int $facadeType): void
    {
        app(AdviceResultStorage::class)->storeRaw($this->building, $eventType, ['current' => ['properties' => $this->properties($facadeType)]]);
    }

    /**
     * @param  null|array<string, mixed>  $currentProperties
     */
    private function package(?array $currentProperties = null): SmartTwinPackage
    {
        return SmartTwinPackage::create([
            'building_id'             => $this->building->id,
            'input_source_id'         => InputSource::coach()->id,
            'measure_application_ids' => [],
            'current_properties'      => $currentProperties,
            'imported_at'             => Carbon::parse('2026-11-10 09:12'),
        ]);
    }

    public function test_it_fills_an_empty_package_from_the_response_of_its_own_flow(): void
    {
        $package = $this->package();
        SmartTwinPackage::whereKey($package->id)->toBase()->update(['updated_at' => '2026-11-10 09:12:00']);
        $this->store(EventType::COACH_SCAN_FINISHED, 1);
        $this->store(EventType::RESIDENT_SCAN_FINISHED, 0);

        $this->artisan(self::COMMAND)->expectsOutputToContain('Filled 1 package(s).')->assertSuccessful();

        $package->refresh();
        $this->assertEquals($this->properties(1), $package->current_properties);
        $this->assertSame('2026-11-10 09:12:00', $package->updated_at->format('Y-m-d H:i:s'));
        $this->assertCount(1, HouseData::for($this->building->fresh())->building['facade']['lines']);

        // At the next deploy there is nothing left to do.
        $this->artisan(self::COMMAND)->expectsOutputToContain('Already done.')->assertSuccessful();
    }

    public function test_it_never_overwrites_what_an_import_wrote(): void
    {
        $package = $this->package($this->properties(2));
        $this->store(EventType::COACH_SCAN_FINISHED, 1);

        $this->artisan(self::COMMAND)->expectsOutputToContain('Already done.')->assertSuccessful();

        $this->assertEquals($this->properties(2), $package->fresh()->current_properties);
    }

    public function test_a_missing_or_unreadable_file_does_not_stop_the_deploy(): void
    {
        $package = $this->package();

        $this->artisan(self::COMMAND)
            ->expectsOutputToContain("1 package(s) without a usable stored response, building(s): {$this->building->id}")
            ->assertSuccessful();

        Storage::disk(AdviceResultStorage::DISK)->put("smarttwin/{$this->building->id}/coach-advice.json", '{"current": ');
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->assertNull($package->fresh()->current_properties);

        // Once the file is there, the next run fills it after all.
        $this->store(EventType::COACH_SCAN_FINISHED, 1);
        $this->artisan(self::COMMAND)->assertSuccessful();
        $this->assertEquals($this->properties(1), $package->fresh()->current_properties);
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $package = $this->package();
        $this->store(EventType::COACH_SCAN_FINISHED, 1);

        $this->artisan(self::COMMAND, ['--dry-run' => true])->expectsOutputToContain('DRY-RUN Would fill 1 package(s).')->assertSuccessful();

        $this->assertNull($package->fresh()->current_properties);
    }

    public function test_deploy_upgrade_fills_it(): void
    {
        $package = $this->package();
        $this->store(EventType::COACH_SCAN_FINISHED, 1);

        $this->artisan('deploy:upgrade')->assertSuccessful();

        $this->assertEquals($this->properties(1), $package->fresh()->current_properties);
    }
}
