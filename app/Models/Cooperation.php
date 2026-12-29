<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use App\Observers\CooperationObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use App\Enums\Country;
use App\Scopes\CooperationScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\HasMedia;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Plank\Mediable\MediableInterface;

/**
 * App\Models\Cooperation
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $country
 * @property string|null $website_url
 * @property string|null $econobis_wildcard
 * @property string|null $econobis_api_key
 * @property bool $smarttwin_enabled
 * @property string|null $cooperation_email
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \Plank\Mediable\MediableCollection<int, \App\Models\Building> $buildings
 * @property-read int|null $buildings_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\CooperationMeasureApplication> $cooperationMeasureApplications
 * @property-read int|null $cooperation_measure_applications_count
 * @property-read \Plank\Mediable\MediableCollection<int, \App\Models\CooperationSetting> $cooperationSettings
 * @property-read int|null $cooperation_settings_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ExampleBuilding> $exampleBuildings
 * @property-read int|null $example_buildings_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Media> $media
 * @property-read int|null $media_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Questionnaire> $questionnaires
 * @property-read int|null $questionnaires_count
 * @property-read \App\Models\CooperationScan|null $pivot
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Scan> $scans
 * @property-read int|null $scans_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\User> $users
 * @property-read int|null $users_count
 * @method static \Plank\Mediable\MediableCollection<int, static> all($columns = ['*'])
 * @method static \Database\Factories\CooperationFactory factory($count = null, $state = [])
 * @method static \Plank\Mediable\MediableCollection<int, static> get($columns = ['*'])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereCooperationEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereCountry($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereEconobisApiKey($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereEconobisWildcard($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereHasMedia($tags = [], bool $matchAll = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereHasMediaMatchAll($tags)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereSlug($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereSmarttwinEnabled($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation whereWebsiteUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation withMedia($tags = [], bool $matchAll = false, bool $withVariants = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation withMediaAndVariants($tags = [], bool $matchAll = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation withMediaAndVariantsMatchAll($tags = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation withMediaMatchAll(bool $tags = [], bool $withVariants = false)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation withTrashed(bool $withTrashed = true)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|Cooperation withoutTrashed()
 * @mixin \Eloquent
 */
#[Fillable('name', 'slug', 'country', 'cooperation_email', 'website_url', 'econobis_wildcard', 'econobis_api_key', 'smarttwin_enabled')]
#[Hidden('econobis_api_key')]
#[RouteKey('slug')]
#[ObservedBy([CooperationObserver::class])]
class Cooperation extends Model implements MediableInterface
{
    use HasFactory,
        HasMedia,
        SoftDeletes;



    // Mirrors the column default. Without it a cooperation that was just created and not read back
    // has no value here instead of false.
    protected $attributes = [
        'smarttwin_enabled' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'smarttwin_enabled' => 'boolean',
        ];
    }


    // Model methods
    public function getCountry(): Country
    {
        return Country::from($this->country);
    }

    /**
     * Return the coaches from the current cooperation.
     */
    public function getCoaches(): Collection
    {
        return $this->users()->forAllCooperations()->role('coach')->get();
    }

    /**
     * Return a collection of users for the cooperation and given role.
     *
     * This does not apply any scopes and should probably only be used in admin environments.
     */
    public function getUsersWithRole(Role $role): Collection
    {
        return User::hydrate(
            DB::table(config('permission.table_names.model_has_roles'))
                ->where('cooperation_id', $this->id)
                ->where('role_id', $role->id)
                ->leftJoin('users', config('permission.table_names.model_has_roles') . '.' . config('permission.column_names.model_morph_key'), '=', 'users.id')
                ->get()->toArray()
        );
    }

    // Relations
    public function users(): HasMany
    {
        //TODO: Check if we can do this without cooperation global scope; the relation is called from the
        // cooperation so a session based cooperation scope seems pointless.
        return $this->hasMany(User::class);
    }

    public function buildings(): HasManyThrough
    {
        return $this->hasManyThrough(Building::class, User::class)
            ->withoutGlobalScope(CooperationScope::class);
    }

    public function scans(): BelongsToMany
    {
        return $this->belongsToMany(Scan::class)
            ->using(CooperationScan::class)
            ->withPivot('small_measures_enabled');
    }

    public function cooperationMeasureApplications(): HasMany
    {
        return $this->hasMany(CooperationMeasureApplication::class);
    }

    public function questionnaires(): HasMany
    {
        return $this->hasMany(Questionnaire::class);
    }

    public function exampleBuildings(): HasMany
    {
        return $this->hasMany(ExampleBuilding::class);
    }

    public function cooperationSettings(): HasMany
    {
        return $this->hasMany(CooperationSetting::class);
    }
}
