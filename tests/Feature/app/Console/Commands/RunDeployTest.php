<?php

namespace Tests\Feature\app\Console\Commands;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Enums\SmartTwin\EventType;
use App\Models\Building;
use App\Models\FileStorage;
use App\Models\FileType;
use App\Services\SmartTwin\AdviceResultStorage;
use App\Services\SmartTwin\SmartTwinFileTypes;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Release 5.2.0 added the SmartTwin file types to the seeder only, and deploy:run did not seed file
 * types, so production never got them and storing a SmartTwin response failed (HD-31).
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class RunDeployTest extends TestCase
{
    use RefreshDatabase;


    /** Put the database back in the state production was in: without the SmartTwin file types. */
    private function removeSmartTwinFileTypes(): void
    {
        DB::table('file_types')->whereIn('short', SmartTwinFileTypes::all())->delete();
    }

    public function test_it_adds_the_file_types_an_existing_database_is_missing(): void
    {
        $this->removeSmartTwinFileTypes();

        $this->artisan('deploy:run')->assertSuccessful();

        foreach (SmartTwinFileTypes::all() as $short) {
            $this->assertDatabaseHas('file_types', ['short' => $short]);
        }
    }

    public function test_a_lookup_made_before_the_deploy_does_not_keep_the_file_type_away(): void
    {
        $this->removeSmartTwinFileTypes();
        foreach (SmartTwinFileTypes::all() as $short) {
            $this->assertNull(FileType::findByShort($short));
        }

        $this->artisan('deploy:run')->assertSuccessful();

        foreach (SmartTwinFileTypes::all() as $short) {
            $this->assertInstanceOf(FileType::class, FileType::findByShort($short));
        }
    }

    public function test_after_the_deploy_a_smarttwin_response_can_be_stored(): void
    {
        Storage::fake(AdviceResultStorage::DISK);
        $this->removeSmartTwinFileTypes();
        $building = Building::factory()->create();

        $this->artisan('deploy:run')->assertSuccessful();

        $fileStorage = app(AdviceResultStorage::class)
            ->storeRaw($building, EventType::RESIDENT_SCAN_FINISHED, ['foo' => 'bar']);

        $this->assertInstanceOf(FileStorage::class, $fileStorage);
        $this->assertSame(FileType::findByShort(SmartTwinFileTypes::ADVICE_RAW)->id, $fileStorage->file_type_id);
    }

    public function test_it_can_run_again_without_duplicating_file_types(): void
    {
        $this->artisan('deploy:run')->assertSuccessful();
        $count = DB::table('file_types')->count();

        $this->artisan('deploy:run')->assertSuccessful();

        $this->assertSame($count, DB::table('file_types')->count());
    }
}
