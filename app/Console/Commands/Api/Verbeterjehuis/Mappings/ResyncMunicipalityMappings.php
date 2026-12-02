<?php

namespace App\Console\Commands\Api\Verbeterjehuis\Mappings;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Helpers\Arr;
use App\Enums\MappingType;
use App\Helpers\Wrapper;
use App\Models\Mapping;
use App\Services\Verbeterjehuis\RegulationService;
use Illuminate\Console\Command;

#[Signature('api:verbeterjehuis:mapping:resync-municipality')]
#[Description('Walk through all mappings to update the ID based on name')]
class ResyncMunicipalityMappings extends Command
{


    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle(): int
    {
        $vbjehuisMunicipalities = Wrapper::wrapCall(fn () => RegulationService::init()->getFilters()['Cities']) ?? [];

        if (! empty($vbjehuisMunicipalities)) {
            foreach (Mapping::forType(MappingType::MUNICIPALITY_VBJEHUIS->value)->get() as $mapping) {
                // Get the current data from Verbeterjehuis.
                $current = Arr::first(Arr::where($vbjehuisMunicipalities, fn ($data) => $data['Name'] === data_get($mapping->target_data, 'Name')));

                if (! is_array($current)) {
                    $this->info("No mapping available for mapping {$mapping->id} (({$mapping->resolvable->name})");
                } else {
                    if ($current['Id'] !== $mapping->target_data['Id']) {
                        $this->info("Changing {$mapping->id} from {$mapping->target_data['Id']} to {$current['Id']} for {$current['Name']} ({$mapping->resolvable->name})");

                        if ($mapping->resolvable->name !== $current['Name']) {
                            $this->warn("Municipality name {$mapping->resolvable->name} does not match Verbeterjehuis {$current['Name']}!");
                        }

                        $mapping->update(['target_data' => $current]);
                    }
                }
            }
        }

        return self::SUCCESS;
    }
}
