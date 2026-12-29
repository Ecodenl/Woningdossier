<?php

namespace Tests\Feature\database\Seeders;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Models\Element;
use App\Models\ElementValue;
use App\Models\SubSteppable;
use App\Helpers\Conditions\Clause;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Floor and roof got "Slechte isolatie" between Geen and Matige. The calculation counts it as not
 * insulated, so the expert scan has to ask what it asks for Geen: the crawlspace, the measure, the
 * results. Otherwise the resident picks it and the step goes quiet.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class PoorInsulationFollowUpTest extends TestCase
{
    use RefreshDatabase;


    public static function elementProvider(): array
    {
        return [
            'floor' => ['floor-insulation', 'current-floor-insulation'],
            'pitched roof' => ['roof-insulation', 'is-pitched-roof-insulated'],
        ];
    }

    #[DataProvider('elementProvider')]
    public function test_poor_insulation_opens_every_follow_up_that_none_opens(string $element, string $column): void
    {
        $values = Element::findByShort($element)->values;
        $none = $values->firstWhere('calculate_value', 2);
        $poor = $values->firstWhere('calculate_value', 3);

        $this->assertSame('Slechte isolatie', $poor->getTranslation('value', 'nl'));
        $this->assertFalse($poor->countsAsInsulated());

        $checked = 0;

        foreach (SubSteppable::whereNotNull('conditions')->get() as $subSteppable) {
            foreach ($subSteppable->conditions as $group) {
                if (! $this->asks($group, $column, $none)) {
                    continue;
                }

                $expected = array_map(
                    fn (array $clause) => $this->isFor($clause, $column, $none) ? ['value' => $poor->id] + $clause : $clause,
                    $group,
                );

                $this->assertContains($expected, $subSteppable->conditions, "Sub steppable {$subSteppable->id} opens for Geen isolatie, not for Slechte isolatie.");
                $checked++;
            }
        }

        $this->assertGreaterThan(0, $checked);
    }

    private function asks(array $group, string $column, ElementValue $value): bool
    {
        foreach ($group as $clause) {
            if (is_array($clause) && $this->isFor($clause, $column, $value)) {
                return true;
            }
        }

        return false;
    }

    private function isFor(array $clause, string $column, ElementValue $value): bool
    {
        return ($clause['column'] ?? null) === $column
            && ($clause['operator'] ?? null) === Clause::EQ
            && ($clause['value'] ?? null) == $value->id;
    }
}
