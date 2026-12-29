<?php

namespace Tests\Feature\app\Services\SmartTwin\Mapping\Mappers;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Models\Element;
use App\Services\SmartTwin\Mapping\Mappers\CrawlspaceHeight;
use App\Services\SmartTwin\Mapping\Mappers\ElementValues;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The one step in the mapping that goes to the database: element value ids differ per environment,
 * the calculate values the mapping reasons in do not.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class ElementValuesTest extends TestCase
{
    use RefreshDatabase;


    private ElementValues $elementValues;

    protected function setUp(): void
    {
        parent::setUp();

        $this->elementValues = app(ElementValues::class);
    }

    public function test_it_finds_the_option_belonging_to_a_calculate_value(): void
    {
        $expected = Element::findByShort('wall-insulation')
            ->values()
            ->where('calculate_value', 2) // Geen isolatie
            ->value('id');

        $this->assertNotNull($expected);
        $this->assertSame($expected, $this->elementValues->idFor('wall-insulation', 2));
    }

    public function test_the_whole_facade_scale_resolves(): void
    {
        // The mapping can produce any of these, so every one of them has to exist. Also catches the
        // seeder and InsulationQuality drifting apart on which calculate values the scale holds.
        foreach ([2, 3, 4, 5, 6] as $calculateValue) {
            $this->assertNotNull(
                $this->elementValues->idFor('wall-insulation', $calculateValue),
                "geen element value met calculate_value {$calculateValue}",
            );
        }
    }

    public function test_it_returns_nothing_for_a_level_that_does_not_exist(): void
    {
        $this->assertNull($this->elementValues->idFor('wall-insulation', 99));
    }

    public function test_it_returns_nothing_for_an_element_that_does_not_exist(): void
    {
        $this->assertNull($this->elementValues->idFor('bestaat-niet', 2));
    }

    public function test_the_crawlspace_options_are_only_told_apart_by_order(): void
    {
        // "Heel laag (minder dan 30 cm)" and "Onbekend" both carry calculate value 0, which is why
        // CrawlspaceHeight reasons in orders and this lookup exists at all.
        $byCalculateValue = Element::findByShort('crawlspace')->values()->where('calculate_value', 0)->count();

        $this->assertSame(2, $byCalculateValue);
        $this->assertNotSame(
            $this->elementValues->idForOrder('crawlspace', CrawlspaceHeight::VERY_LOW),
            $this->elementValues->idForOrder('crawlspace', CrawlspaceHeight::UNKNOWN),
        );
    }

    public function test_every_crawlspace_band_resolves(): void
    {
        foreach ([CrawlspaceHeight::HIGH, CrawlspaceHeight::LOW, CrawlspaceHeight::VERY_LOW, CrawlspaceHeight::UNKNOWN] as $order) {
            $this->assertNotNull($this->elementValues->idForOrder('crawlspace', $order), "order {$order}");
        }
    }

    public function test_it_returns_nothing_for_an_order_that_does_not_exist(): void
    {
        $this->assertNull($this->elementValues->idForOrder('crawlspace', 99));
    }

    public function test_the_label_is_read_back_from_the_option_that_was_found(): void
    {
        // What the mapping report shows next to the band, so a reader can check it against the
        // classification table without knowing ids or calculate values.
        $geen = $this->elementValues->idFor('wall-insulation', 2);
        $slecht = $this->elementValues->idFor('floor-insulation', 3);
        $bestHoog = $this->elementValues->idForOrder('crawlspace', CrawlspaceHeight::HIGH);

        $this->assertSame('Geen isolatie', $this->elementValues->labelFor($geen));
        $this->assertSame('Slechte isolatie', $this->elementValues->labelFor($slecht));
        $this->assertSame('Best hoog (meer dan 45 cm)', $this->elementValues->labelFor($bestHoog));
    }

    public function test_an_id_that_does_not_exist_has_no_label(): void
    {
        $this->assertNull($this->elementValues->labelFor(999999));
    }
}
