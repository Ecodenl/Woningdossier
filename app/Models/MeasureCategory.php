<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use App\Traits\HasShortTrait;
use App\Traits\Models\HasTranslations;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * App\Models\MeasureCategory
 *
 * @property int $id
 * @property array<array-key, mixed> $name
 * @property string|null $short
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read array $translatable_columns_from
 * @property-read mixed $translations
 * @method static \Database\Factories\MeasureCategoryFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereJsonContainsLocale(string $column, string $locale, ?mixed $value, string $operand = '=')
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereJsonContainsLocales(string $column, array $locales, ?mixed $value, string $operand = '=')
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereLocale(string $column, string $locale)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereLocales(string $column, array $locales)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereShort($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|MeasureCategory whereUpdatedAt($value)
 * @mixin \Eloquent
 */
#[Fillable('name', 'short')]
class MeasureCategory extends Model
{
    use HasFactory,
        HasShortTrait,
        HasTranslations;


    protected $translatable = ['name'];

    public static function booted()
    {
        static::saving(function (MeasureCategory $measureCategory) {
            // Upon creation, this isn't yet set
            if (! empty($measureCategory->short)) {
                $measureCategory->clearShortCache($measureCategory->short);
            }
            $measureCategory->short = Str::slug($measureCategory->getTranslation('name', 'nl'));
        });
    }
}
