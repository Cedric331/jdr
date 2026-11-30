<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SceneStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['campaign_id', 'number', 'title', 'status', 'summary'])]
class Scene extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => SceneStatus::class,
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return HasMany<Turn, $this> */
    public function turns(): HasMany
    {
        return $this->hasMany(Turn::class);
    }

    /** @return HasMany<MemorySummary, $this> */
    public function summaries(): HasMany
    {
        return $this->hasMany(MemorySummary::class);
    }
}
