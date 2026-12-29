<?php

namespace App\Console\Commands\LegacyCleanup;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\LanguageLine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('language-lines:delete')]
#[Description('This command deletes the groups or/and keys given in the properties set, this command is here to be updated each time with new language lines to delete.')]
class DeleteLanguageLines extends Command
{


    protected array $translationKeys = [
        'pdf/user-report.general-data.resume-energy-saving-measures.table.planned-year',
        'pdf/user-report.general-data.attachment.lead',
    ];

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        //$degenMode = false;
        //if ($this->confirm("Do you want to remove all translations without confirmation each translation ?")) {
        //    $degenMode = true;
        //}
        foreach ($this->translationKeys as $translationKey) {
            $groupAndKey = explode('.', $translationKey);
            $group = array_shift($groupAndKey);
            $key = implode('.', $groupAndKey);
            //if (! $degenMode && $this->confirm("Do you want to remove the following translation \r\n $translationKey \r\n" . __($translationKey) . "\r\n")) {
            //    LanguageLine::where(compact('group', 'key'))->delete();
            //    $this->info("Deleted");
            //} elseif ($degenMode) {
                LanguageLine::where(compact('group', 'key'))->delete();
                $this->info("Deleted");
            //} else {
            //    $this->info("Skipped");
            //}
        }

        $this->call('cache:clear');
    }
}
