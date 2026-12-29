<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Exports\Cooperation\CsvExport;
use App\Models\Questionnaire;
use App\Services\CsvService;
use Illuminate\Support\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

#[Signature('export:custom-questionnaire {questionnaireId} {anonymize}')]
#[Description('Export a specific questionnaire to csv file.')]
class ExportCustomQuestionnaireToCsv extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $questionnaire = Questionnaire::find(
            $this->argument('questionnaireId')
        );

        if ($questionnaire instanceof Questionnaire) {
            $debugTxt = 'with address info';
            $isAnonymized = 'met-adresgegevens';
            if ($this->argument('anonymize')) {
                $debugTxt = 'without address info';
                $isAnonymized = 'zonder-adresgegevens';
            }
            $this->alert("Starting export {$questionnaire->getTranslation('name', App::getLocale())} {$debugTxt}");

            $rows = CsvService::dumpForQuestionnaire($questionnaire, (bool) $this->argument('anonymize'));

            $date = Carbon::now()->format('y-m-d');

            $questionnaireName = Str::slug($questionnaire->getTranslation('name', App::getLocale()));

            $filename = "{$date}-{$questionnaireName}-{$isAnonymized}.csv";

            $this->info('Export completed! Stored under /storage/app/private/exports');
            Excel::store(new CsvExport($rows), $filename, 'exports', \Maatwebsite\Excel\Excel::CSV);
        } else {
            $this->alert("No questionnaire with ID: {$this->argument('questionnaireId')} found");
        }

        return self::SUCCESS;
    }
}
