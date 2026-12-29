<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use App\Traits\HasShortTrait;
use App\Traits\Models\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * App\Models\ToolCalculationResult
 *
 * @property int $id
 * @property array<array-key, mixed> $name
 * @property array<array-key, mixed>|null $help_text
 * @property string $short
 * @property string $data_type
 * @property string|null $unit_of_measure
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read array $translatable_columns_from
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SubSteppable> $subSteppables
 * @property-read int|null $sub_steppables_count
 * @property-read \App\Models\SubSteppable|null $pivot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SubStep> $subSteps
 * @property-read int|null $sub_steps_count
 * @property-read mixed $translations
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereDataType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereHelpText($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereJsonContainsLocale(string $column, string $locale, ?mixed $value, string $operand = '=')
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereJsonContainsLocales(string $column, array $locales, ?mixed $value, string $operand = '=')
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereLocale(string $column, string $locale)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereLocales(string $column, array $locales)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereShort($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereUnitOfMeasure($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|ToolCalculationResult whereUpdatedAt($value)
 * @mixin \Eloquent
 */
#[Fillable('name', 'help_text')]
class ToolCalculationResult extends Model
{
    use HasTranslations,
        HasShortTrait;


    protected $translatable = [
        'name',
        'help_text'
    ];

    # Relations
    public function subSteppables(): MorphMany
    {
        return $this->morphMany(SubSteppable::class, 'sub_steppable');
    }

    public function subSteps(): BelongsToMany
    {
        return $this->morphToMany(SubStep::class, 'sub_steppable')
            ->using(SubSteppable::class)
            ->withPivot('order', 'size', 'conditions', 'tool_question_type_id');
    }
}
