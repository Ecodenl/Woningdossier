<?php

namespace Tests\Feature\app\Http\Controllers\Cooperation\Tool;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Helpers\HoomdossierSession;
use App\Helpers\RoleHelper;
use App\Http\Middleware\EnsureQuickScanCompleted;
use App\Models\Building;
use App\Models\BuildingElement;
use App\Models\Cooperation;
use App\Models\Element;
use App\Models\InputSource;
use App\Models\Role;
use App\Models\Scan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The old tool pages of the expert scan decide in their script whether a floor or roof needs a
 * measure. Since "Slechte isolatie" took the calculate value Matige had, a literal there tells a badly
 * insulated roof it needs nothing, while the calculation advises it. The pages read the boundary off
 * the same place the calculation does.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class InsulationBoundaryOnToolPagesTest extends TestCase
{
    use RefreshDatabase;


    private Cooperation $cooperation;
    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        // A cooperation without SmartTwin, which keeps these pages.
        $this->cooperation = Cooperation::factory()->create(['smarttwin_enabled' => false]);
        $this->cooperation->scans()->attach([Scan::findByShort(Scan::QUICK)->id, Scan::findByShort(Scan::EXPERT)->id]);

        $resident = User::factory()->withAccount()->asResident()
            ->create(['cooperation_id' => $this->cooperation->id, 'allow_access' => true]);
        $this->building = Building::factory()->create(['user_id' => $resident->id]);

        $inputSource = InputSource::findByShort(InputSource::RESIDENT_SHORT);
        $this->actingAs($resident->account);
        HoomdossierSession::setCooperation($this->cooperation);
        HoomdossierSession::setHoomdossierSessions($this->building, $inputSource, $inputSource, Role::findByName(RoleHelper::ROLE_RESIDENT));

        // Not what is tested here, and it needs a finished quick scan.
        $this->withoutMiddleware(EnsureQuickScanCompleted::class);
    }

    public function test_the_roof_page_asks_for_a_measure_below_matige_isolatie(): void
    {
        $matige = Element::findByShort('roof-insulation')->values->firstWhere('calculate_value', 4);
        $this->assertSame('Matige isolatie', $matige->getTranslation('value', 'nl'));

        $this->get(route('cooperation.tool.roof-insulation.index', ['cooperation' => $this->cooperation]))
            ->assertOk()
            ->assertSee('if (elementCalculateValue >= 4) {', false)
            ->assertDontSee('if (elementCalculateValue >= 3) {', false);
    }

    public function test_the_floor_page_zeroes_the_results_for_niet_van_toepassing_only(): void
    {
        $element = Element::findByShort('floor-insulation');
        $notApplicable = $element->values->sortByDesc('calculate_value')->first();
        $this->assertSame('Niet van toepassing', $notApplicable->getTranslation('value', 'nl'));

        // The page reads the element off the floor the quick scan answered.
        BuildingElement::withoutGlobalScopes()->forceCreate([
            'building_id'      => $this->building->id,
            'input_source_id'  => InputSource::findByShort(InputSource::MASTER_SHORT)->id,
            'element_id'       => $element->id,
            'element_value_id' => $element->values->firstWhere('calculate_value', 2)->id,
        ]);

        $this->get(route('cooperation.tool.floor-insulation.index', ['cooperation' => $this->cooperation]))
            ->assertOk()
            ->assertSee(".data('calculate-value') === {$notApplicable->calculate_value}) {", false)
            ->assertDontSee(".data('calculate-value') === 6) {", false);
    }
}
