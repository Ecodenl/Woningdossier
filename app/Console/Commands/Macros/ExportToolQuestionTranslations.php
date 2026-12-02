<?php

namespace App\Console\Commands\Macros;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Exports\ToolQuestionsExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel;

#[Signature('macros:export-tool-question-translations')]
#[Description('Export the tool questions with its translations')]
class ExportToolQuestionTranslations extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(Excel $excel): int
    {
        $excel->store(new ToolQuestionsExport, 'tool-questions.csv', 'local', Excel::CSV);

        return self::SUCCESS;
    }
}
