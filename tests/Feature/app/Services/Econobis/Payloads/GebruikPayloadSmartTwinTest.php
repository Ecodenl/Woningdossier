<?php

namespace Tests\Feature\app\Services\Econobis\Payloads;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Models\Building;
use App\Models\InputSource;
use App\Models\SmartTwinPackage;
use App\Models\ToolQuestion;
use App\Models\User;
use App\Services\Econobis\Payloads\GebruikPayload;
use App\Services\ToolQuestionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Econobis gets SmartTwin's calculated usage next to the actual usage, under a key of its own
 * (decision 2026-11-10-smarttwin-huidige-toestand-indeling, H10 and H12).
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class GebruikPayloadSmartTwinTest extends TestCase
{
    use RefreshDatabase;


    private Building $building;

    protected function setUp(): void
    {
        parent::setUp();

        $this->building = User::first()->building;
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        return app(GebruikPayload::class)->forBuilding($this->building->fresh())->buildPayload();
    }

    public function test_smart_twins_calculation_goes_under_its_own_key(): void
    {
        SmartTwinPackage::create([
            'building_id'             => $this->building->id,
            'input_source_id'         => InputSource::coach()->id,
            'measure_application_ids' => [],
            'current_result'          => [
                'energyConsumptionGas'         => 2242.161,
                'energyConsumptionElectricity' => 2950,
                'totalElectricityProduction'   => 0,
                'energyConsumptionWarmth'      => 0,
                'energyLabel'                  => 'G',
            ],
            'scenario_result'         => ['energyConsumptionGas' => 37],
            'imported_at'             => Carbon::parse('2026-11-10 09:12'),
        ]);

        $this->assertSame([
            'gas'                    => 2242.161,
            'electricity'            => 2950,
            'electricity-production' => 0,
            'warmth'                 => 0,
        ], $this->payload()[GebruikPayload::SMART_TWIN_KEY]);
    }

    public function test_the_actual_usage_is_still_sent_beside_it(): void
    {
        ToolQuestionService::init()
            ->toolQuestion(ToolQuestion::findByShort('amount-gas'))
            ->building($this->building)
            ->currentInputSource(InputSource::resident())
            ->save(1800);
        SmartTwinPackage::create([
            'building_id'             => $this->building->id,
            'input_source_id'         => InputSource::coach()->id,
            'measure_application_ids' => [],
            'current_result'          => ['energyConsumptionGas' => 2242.161],
            'imported_at'             => now(),
        ]);

        $payload = $this->payload();

        $this->assertEquals(1800, $payload['current']['amount-gas']['answers']['value']);
        $this->assertSame(2242.161, $payload[GebruikPayload::SMART_TWIN_KEY]['gas']);
    }

    public function test_before_smart_twins_first_advice_every_key_is_null(): void
    {
        $this->assertSame([
            'gas'                    => null,
            'electricity'            => null,
            'electricity-production' => null,
            'warmth'                 => null,
        ], $this->payload()[GebruikPayload::SMART_TWIN_KEY]);
    }
}
