<?php

namespace App\Deprecation;

use App\Models\Service;
use App\Models\ToolQuestion;
use Illuminate\Database\Eloquent\Model;

/**
 * This class exists purely to perform code that in the long run should be refactored.
 *
 * @class ToolHelper
 */
class ToolHelper
{
    // TODO: Caching / allow hard coded IDs for fixed models
    public static function getServiceValueByCustomValue(string $service, string $toolQuestion, $answer)
    {
        return static::getModelByCustomValue(Service::findByShort($service)->values(), $toolQuestion, $answer);
    }
    
    public static function getModelByCustomValue($query, string $toolQuestion, $answer)
    {
        $calculateValue = ToolQuestion::findByShort($toolQuestion)->toolQuestionCustomValues()
            ->whereShort($answer)->first()->extra['calculate_value'] ?? null;

        // No calculate value (no answer, or an option the calculations don't know, like the heat pumps
        // SmartTwin added) matches nothing. A where on null would find the models without one instead.
        if (is_null($calculateValue)) {
            return null;
        }

        return $query->where('calculate_value', $calculateValue)->first();
    }

    public static function getCustomValueByModel($query, string $toolQuestion, $answer)
    {
        return ToolQuestion::findByShort($toolQuestion)->toolQuestionCustomValues()
            ->where('extra->calculate_value', $query->find($answer)->calculate_value ?? null)
            ->first();
    }
}
