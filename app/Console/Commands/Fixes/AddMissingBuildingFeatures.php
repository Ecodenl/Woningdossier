<?php

namespace App\Console\Commands\Fixes;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\InputSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('fixes:add-missing-building-features')]
#[Description('Command description')]
class AddMissingBuildingFeatures extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $buildingsWithoutFeatures = DB::select("SELECT * 
            FROM buildings b WHERE NOT EXISTS (
                SELECT * FROM building_features f WHERE b.id = f.building_id
            ) AND b.user_id IS NOT NULL");

        $inputSources = DB::table('input_sources')
            ->whereIn('short', [InputSource::MASTER_SHORT, InputSource::RESIDENT_SHORT])
            ->get();

        foreach ($buildingsWithoutFeatures as $buildingWithoutFeatures) {
            foreach ($inputSources as $inputSource) {
                DB::table('building_features')->insert([
                    'building_id' => $buildingWithoutFeatures->id,
                    'input_source_id' => $inputSource->id,
                    'created_at' => now(),
                ]);
            }
        }

        return 0;
    }
}
