<?php

namespace Database\Factories;

use App\Enums\Country;
use Illuminate\Database\Eloquent\Factories\Factory;

class CooperationFactory extends Factory
{
    /**
     * Define the model's default state.
     */
    public function definition(): array
    {
        $name = $this->faker->company();
        return [
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name),
            'country' => Country::NL,
            'website_url' => $this->faker->url(),
            'cooperation_email' => $this->faker->email(),
            // Unlike the column default, a cooperation made for a test takes part in SmartTwin, so
            // a test switches SmartTwin on with SMARTTWIN_ENABLED alone. A test of a cooperation
            // that stays out says so explicitly.
            'smarttwin_enabled' => true,
        ];
    }
}
