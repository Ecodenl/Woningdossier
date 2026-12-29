<?php

namespace Tests\Feature\app\Console\Commands;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Models\Element;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * What each upgrade does is tested with the upgrade; this is about running them together.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class DeployUpgradeTest extends TestCase
{
    use RefreshDatabase;


    private const OLD_NAME = 'Matige isolatie (tot 8 cm isolatie)';

    private function putOldNameBack(): int
    {
        $id = DB::table('element_values')
            ->where('element_id', Element::findByShort('wall-insulation')->id)
            ->where('value->nl', 'Matige isolatie')
            ->value('id');
        DB::table('element_values')->where('id', $id)->update(['value' => json_encode(['nl' => self::OLD_NAME])]);

        return $id;
    }

    private function nameOf(int $id): string
    {
        return json_decode(DB::table('element_values')->where('id', $id)->value('value'), true)['nl'];
    }

    public function test_it_runs_every_upgrade_and_can_run_again(): void
    {
        $id = $this->putOldNameBack();

        $this->artisan('deploy:upgrade')
            ->expectsOutputToContain('ExtendInsulationScales')
            ->expectsOutputToContain('RemoveInsulationCentimeters')
            ->expectsOutputToContain('AddSmartTwinGlazingOptions')
            ->expectsOutputToContain('AddSmartTwinInstallationOptions')
            ->expectsOutputToContain('FillSmartTwinCurrentProperties')
            ->assertSuccessful();
        $this->assertSame('Matige isolatie', $this->nameOf($id));

        $values = DB::table('element_values')->orderBy('id')->get();
        $this->artisan('deploy:upgrade')->assertSuccessful();
        $this->assertEquals($values, DB::table('element_values')->orderBy('id')->get());
    }

    public function test_a_dry_run_changes_nothing(): void
    {
        $id = $this->putOldNameBack();

        $this->artisan('deploy:upgrade', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(self::OLD_NAME, $this->nameOf($id));
    }

    public function test_it_stops_at_the_first_upgrade_that_fails(): void
    {
        $id = $this->putOldNameBack();
        // A scale upgrade:extend-insulation-scales does not recognise, so it refuses to go on.
        DB::table('element_values')
            ->where('element_id', Element::findByShort('floor-insulation')->id)
            ->where('calculate_value', 1)
            ->update(['calculate_value' => 99]);

        $this->artisan('deploy:upgrade')
            ->expectsOutputToContain('ExtendInsulationScales failed')
            ->assertFailed();

        $this->assertSame(self::OLD_NAME, $this->nameOf($id));
    }
}
