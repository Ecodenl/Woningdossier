<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use App\Observers\MeasureApplicationObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use App\Helpers\KeyFigures\FloorInsulation\Temperature as FloorInsulationTemperature;
use App\Helpers\KeyFigures\WallInsulation\Temperature as WallInsulationTemperature;
use App\Scopes\VisibleScope;
use App\Traits\HasShortTrait;
use App\Traits\Models\HasMappings;
use App\Traits\Models\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * App\Models\MeasureApplication
 *
 * @property int $id
 * @property string $measure_type
 * @property array<array-key, mixed> $measure_name
 * @property array<array-key, mixed>|null $measure_info
 * @property string $short
 * @property string $application
 * @property array<array-key, mixed>|null $cost_range
 * @property numeric|null $savings_money
 * @property float $costs
 * @property array<array-key, mixed> $cost_unit
 * @property float $minimal_costs
 * @property int $maintenance_interval
 * @property array<array-key, mixed> $maintenance_unit
 * @property int $step_id
 * @property bool $has_calculations
 * @property array<array-key, mixed>|null $configurations
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read string $info
 * @property-read string $name
 * @property-read array $translatable_columns_from
 * @property-read \App\Models\Step $step
 * @property-read mixed $translations
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\UserActionPlanAdvice> $userActionPlanAdvices
 * @property-read int|null $user_action_plan_advices_count
 * @method static Builder<static>|MeasureApplication measureType(string $measureType)
 * @method static Builder<static>|MeasureApplication newModelQuery()
 * @method static Builder<static>|MeasureApplication newQuery()
 * @method static Builder<static>|MeasureApplication query()
 * @method static Builder<static>|MeasureApplication whereApplication($value)
 * @method static Builder<static>|MeasureApplication whereConfigurations($value)
 * @method static Builder<static>|MeasureApplication whereCostRange($value)
 * @method static Builder<static>|MeasureApplication whereCostUnit($value)
 * @method static Builder<static>|MeasureApplication whereCosts($value)
 * @method static Builder<static>|MeasureApplication whereCreatedAt($value)
 * @method static Builder<static>|MeasureApplication whereHasCalculations($value)
 * @method static Builder<static>|MeasureApplication whereId($value)
 * @method static Builder<static>|MeasureApplication whereJsonContainsLocale(string $column, string $locale, ?mixed $value, string $operand = '=')
 * @method static Builder<static>|MeasureApplication whereJsonContainsLocales(string $column, array $locales, ?mixed $value, string $operand = '=')
 * @method static Builder<static>|MeasureApplication whereLocale(string $column, string $locale)
 * @method static Builder<static>|MeasureApplication whereLocales(string $column, array $locales)
 * @method static Builder<static>|MeasureApplication whereMaintenanceInterval($value)
 * @method static Builder<static>|MeasureApplication whereMaintenanceUnit($value)
 * @method static Builder<static>|MeasureApplication whereMeasureInfo($value)
 * @method static Builder<static>|MeasureApplication whereMeasureName($value)
 * @method static Builder<static>|MeasureApplication whereMeasureType($value)
 * @method static Builder<static>|MeasureApplication whereMinimalCosts($value)
 * @method static Builder<static>|MeasureApplication whereSavingsMoney($value)
 * @method static Builder<static>|MeasureApplication whereShort($value)
 * @method static Builder<static>|MeasureApplication whereStepId($value)
 * @method static Builder<static>|MeasureApplication whereUpdatedAt($value)
 * @mixin \Eloquent
 */
#[Fillable('measure_name', 'measure_info', 'configurations', 'cost_range', 'savings_money')]
#[Appends('name')]
#[ObservedBy([MeasureApplicationObserver::class])]
class MeasureApplication extends Model
{
    use HasTranslations,
        HasShortTrait,
        HasMappings;

    const string ENERGY_SAVING = 'energy_saving';
    const string MAINTENANCE = 'maintenance';
    /**
     * A measure only an outside party advises — SmartTwin, through a coupling of one of its
     * solutions. Hoomdossier asks nothing about it and calculates nothing for it; it reaches a
     * woonplan through the SmartTwin import alone. Not being ENERGY_SAVING keeps it out of the user
     * cost and execute questions, the old expert pages and the category logic, which all take every
     * energy saving measure (of a step).
     */
    const string EXTERNALLY_ADVISED = 'externally_advised';

    protected $translatable = [
        'measure_name', 'measure_info', 'cost_unit', 'maintenance_unit',
    ];



    protected function casts(): array
    {
        return [
            'cost_range' => 'array',
            'has_calculations' => 'boolean',
            'configurations' => 'array',
        ];
    }

   # Model methods
    /**
     * Method to check whether a measure application is an advice.
     */
    public function isAdvice(): bool
    {
        // array of measure shorts that are considered to be advices
        $measureShortsThatAreAdvices = [
            WallInsulationTemperature::WALL_INSULATION_JOINTS,
            WallInsulationTemperature::WALL_INSULATION_FACADE,
            WallInsulationTemperature::WALL_INSULATION_RESEARCH,
            FloorInsulationTemperature::FLOOR_INSULATION_FLOOR,
            FloorInsulationTemperature::FLOOR_INSULATION_BOTTOM,
            FloorInsulationTemperature::FLOOR_INSULATION_RESEARCH,
        ];

        return in_array($this->short, $measureShortsThatAreAdvices);
    }

    # Attributes
    public function getNameAttribute(): string
    {
        return $this->getTranslation('measure_name', 'nl');
    }

    public function getInfoAttribute(): string
    {
        return $this->getTranslation('measure_info', 'nl');
    }

    # Scopes
    #[Scope]
    protected function measureType(Builder $query, string $measureType): Builder
    {
        return $query->where('measure_type', $measureType);
    }

    # Relations
    public function step(): BelongsTo
    {
        return $this->belongsTo(Step::class);
    }

    public function userActionPlanAdvices(): MorphMany
    {
        // We need to retrieve this without the visible tag
        // The visible tag defines whether it should be shown on my plan or not, but for other locations
        // (e.g. the question that adds them) it just defines if it's checked or not
        return $this->morphMany(
            UserActionPlanAdvice::class,
            'user_action_plan_advisable'
        )->withoutGlobalScope(VisibleScope::class);
    }
}
