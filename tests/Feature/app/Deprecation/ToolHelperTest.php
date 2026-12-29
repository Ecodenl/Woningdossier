<?php

namespace Tests\Feature\app\Deprecation;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Deprecation\ToolHelper;
use App\Models\ServiceValue;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Looking up a service value by the calculate value of a custom value. A custom value without a
 * calculate value matches nothing, not the service values that have none either.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class ToolHelperTest extends TestCase
{
    use RefreshDatabase;


    private function lookup(?string $answer): ?ServiceValue
    {
        return ToolHelper::getServiceValueByCustomValue('heat-pump', 'new-heat-pump-type', $answer);
    }

    public function test_a_custom_value_with_a_calculate_value_finds_its_service_value(): void
    {
        $serviceValue = $this->lookup('full-heat-pump-ground-heat');

        $this->assertInstanceOf(ServiceValue::class, $serviceValue);
        $this->assertSame(5, $serviceValue->calculate_value);
    }

    public function test_a_custom_value_without_a_calculate_value_finds_nothing(): void
    {
        $this->assertNull($this->lookup('hybrid-heat-pump-ground-heat'));
    }

    public function test_no_answer_finds_nothing(): void
    {
        $this->assertNull($this->lookup(null));
    }

    public function test_an_unknown_answer_finds_nothing(): void
    {
        $this->assertNull($this->lookup('does-not-exist'));
    }
}
