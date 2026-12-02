<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * App\Models\CooperationPresetContent
 *
 * @property int $id
 * @property int $cooperation_preset_id
 * @property array<array-key, mixed> $content
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\CooperationPreset $cooperationPreset
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CooperationPresetContent newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CooperationPresetContent newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CooperationPresetContent query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CooperationPresetContent whereContent($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CooperationPresetContent whereCooperationPresetId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CooperationPresetContent whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CooperationPresetContent whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|CooperationPresetContent whereUpdatedAt($value)
 * @mixin \Eloquent
 */
#[Fillable('cooperation_preset_id', 'content')]
class CooperationPresetContent extends Model
{

    protected function casts(): array
    {
        return [
            'content' => 'array',
        ];
    }

    public function cooperationPreset(): BelongsTo
    {
        return $this->belongsTo(CooperationPreset::class);
    }
}
