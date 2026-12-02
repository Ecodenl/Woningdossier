<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use App\Models\LanguageLine;
use Illuminate\Console\Command;

#[Signature('languageline:to-question-structure {--groups-to-convert= : pass the groups to convert}')]
#[Description('Converts regular language lines to a question structure, will set help_language_line_id')]
class LanguageLineToQuestionStructure extends Command
{


    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        // TODO: Check if this can be deprecated
        // temporary command to convert normal translations to question like structure
        // this will be removed in the near future as refactor is needed
        $groupsToConvert = explode(',', $this->option('groups-to-convert'));

        foreach ($groupsToConvert as $groupToConvert) {
            // get the translations to convert.
            $translations = LanguageLine::forGroup($groupToConvert)->get();

            $this->alert("Converting the group {$groupToConvert}");
            foreach ($translations as $translation) {
                // determine if its a title
                $translationKeys = explode('.', $translation->key);
                if (in_array('title', $translationKeys) && ! in_array('help', $translationKeys)) {
                    $this->line("The translation with id: {$translation->id} is a title");
                    // now we have to find the corresponding helptext
                    // pop of the title key
                    array_pop($translationKeys);
                    // push the help key
                    array_push($translationKeys, 'help');
                    // implode it ans search the key in the current translations groups
                    $helpTextForTranslation = $translations->where('key', implode('.', $translationKeys))->first();

                    // sometimes there is a title without a help text.
                    if ($helpTextForTranslation instanceof LanguageLine) {
                        $this->line("Helptext found! id: {$helpTextForTranslation->id}");
                        $translation->update(['help_language_line_id' => $helpTextForTranslation->id]);
                    }
                }
            }
        }

        return self::SUCCESS;
    }
}
