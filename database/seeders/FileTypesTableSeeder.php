<?php

namespace Database\Seeders;

use App\Models\FileType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FileTypesTableSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $fileTypeCategory = DB::table('file_type_categories')->where('short', 'report')->first();

        $fileTypes = [
            [
                'name' => [
                    'nl' => 'Alle ingevulde gegevens, met adresgegevens',
                ],
                'content_type' => 'text/csv',
                'short' => 'total-report',
            ],
            [
                'name' => [
                    'nl' => 'Alle ingevulde gegevens, zonder adresgegevens',
                ],
                'content_type' => 'text/csv',
                'short' => 'total-report-anonymized',
            ],
            [
                'name' => [
                    'nl' => 'Gegevens van de eenvoudige variant, met adresgegevens',
                ],
                'content_type' => 'text/csv',
                'short' => 'lite-scan-report',
            ],
            [
                'name' => [
                    'nl' => 'Gegevens van de eenvoudige variant, zonder adresgegevens',
                ],
                'content_type' => 'text/csv',
                'short' => 'lite-scan-report-anonymized',
            ],
            [
                'name' => [
                    'nl' => 'Gegevens van de kleine maatregelen, met adresgegevens',
                ],
                'content_type' => 'text/csv',
                'short' => 'small-measures-report',
            ],
            [
                'name' => [
                    'nl' => 'Gegevens van de kleine maatregelen, zonder adresgegevens',
                ],
                'content_type' => 'text/csv',
                'short' => 'small-measures-report-anonymized',
            ],
            [
                'name' => [
                    'nl' => 'PDF Rapportage',
                ],
                'content_type' => 'application/pdf',
                'short' => 'pdf-report',
            ],
            [
                'name' => [
                    'nl' => 'Antwoorden van de bewoners op de custom vragenlijsten, met alle adresgegevens',
                ],
                'content_type' => 'text/csv',
                'short' => 'custom-questionnaire-report',
            ],
            [
                'name' => [
                    'nl' => 'Antwoorden van de bewoners op de custom vragenlijsten, zonder adresgegevens',
                ],
                'content_type' => 'text/csv',
                'short' => 'custom-questionnaire-report-anonymized',
            ],
            [
                'name' => [
                    'nl' => 'Voorbeeld woning overzicht',
                ],
                'content_type' => 'text/csv',
                'short' => 'example-building-overview',
            ],
            [
                'name' => [
                    'nl' => 'SmartTwin advies (ruwe data)',
                ],
                'content_type' => 'application/json',
                'short' => 'smarttwin-advice-raw',
            ],
            [
                'name' => [
                    'nl' => 'SmartTwin mapping rapport',
                ],
                'content_type' => 'text/csv',
                'short' => 'smarttwin-mapping-report',
            ],
        ];

        foreach ($fileTypes as $fileType) {
            DB::table('file_types')->updateOrInsert(
                [
                    'short' => $fileType['short'],
                ],
                [
                    'name' => json_encode($fileType['name']),
                    'file_type_category_id' => $fileTypeCategory->id,
                    'content_type' => $fileType['content_type'],
                ]);

            // findByShort also caches a miss. Without this, a lookup made before the type existed
            // keeps returning null until the cache expires.
            FileType::clearShortCache($fileType['short']);
        }
    }
}
