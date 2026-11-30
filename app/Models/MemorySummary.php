<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MemoryLevel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'campaign_id', 'scene_id', 'level', 'content', 'from_message_id',
    'to_message_id', 'token_count', 'locked',
])]
class MemorySummary extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'level' => MemoryLevel::class,
            'locked' => 'boolean',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Scene, $this> */
    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class);
    }
}
