<?php

namespace App\Console\Commands\Macros;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Helpers\FileFormats\CsvHelper;
use App\Imports\ToolQuestionsImport;
use App\Models\ToolQuestion;
use Illuminate\Console\Command;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel;

#[Signature('macros:import-tool-question-translation')]
#[Description('This command will update the tool question translations, based on the csv.')]
class ImportToolQuestionTranslations extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(Excel $excel): int
    {
        if (! Storage::disk('local')->exists('tool-questions.csv')) {
            $this->error('"tool-questions.csv" not found at /storage/app!');
            exit;
        }

        $excel->import(
            new ToolQuestionsImport(),
            Storage::disk('local')->path('tool-questions.csv'),
            null,
            Excel::CSV
        );

        return self::SUCCESS;
    }
}
