<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\RouteKey;
use App\Traits\HasShortTrait;
use App\Traits\Models\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * App\Models\FileType
 *
 * @property int $id
 * @property int $file_type_category_id
 * @property array<array-key, mixed> $name
 * @property string $short
 * @property string $content_type
 * @property \Illuminate\Support\Carbon|null $duration
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\FileTypeCategory|null $category
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\FileStorage> $files
 * @property-read int|null $files_count
 * @property-read array $translatable_columns_from
 * @property-read mixed $translations
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereContentType($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereDuration($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereFileTypeCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereJsonContainsLocale(string $column, string $locale, ?mixed $value, string $operand = '=')
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereJsonContainsLocales(string $column, array $locales, ?mixed $value, string $operand = '=')
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereLocale(string $column, string $locale)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereLocales(string $column, array $locales)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereShort($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|FileType whereUpdatedAt($value)
 * @mixin \Eloquent
 */
#[RouteKey('short')]
class FileType extends Model
{
    use HasTranslations, HasShortTrait;

    protected $translatable = [
        'name',
    ];

    protected function casts(): array
    {
        return [
            'duration' => 'datetime',
        ];
    }


    /**
     * Return the belongsto relationship on a categort.
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(FileTypeCategory::class);
    }

    /**
     * Return the hasMany relationship on the file storage.
     */
    public function files(): HasMany
    {
        return $this->hasMany(FileStorage::class);
    }

    /**
     * Check if the filetype has a file that is being processed.
     */
    public function isBeingProcessed(?Building $building = null, ?InputSource $inputSource = null): bool
    {
        return FileType::whereHas('files', function ($q) use ($building, $inputSource) {
            $q = $q->withExpired()->beingProcessed();
            if ($building instanceof Building && $inputSource instanceof InputSource) {
                $q->where('building_id', $building->id)->forInputSource($inputSource);
            }
        })->where('id', $this->id)->first() instanceof FileType;
    }

    /**
     * Check if a questionnaire is being processed.
     */
    public function isQuestionnaireBeingProcessed(Questionnaire $questionnaire): bool
    {
        return FileType::whereHas('files', function ($q) use ($questionnaire) {
            return $q->withExpired()->beingProcessed()->where('questionnaire_id', $questionnaire->id);
        })->where('id', $this->id)->first() instanceof FileType;
    }
}
