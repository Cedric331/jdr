<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MemoryLevel;
use Database\Factories\MemorySummaryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $campaign_id
 * @property ?int $scene_id
 * @property MemoryLevel $level
 * @property string $content
 * @property ?int $from_message_id
 * @property ?int $to_message_id
 * @property int $token_count
 * @property bool $locked
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'scene_id', 'level', 'content', 'from_message_id',
    'to_message_id', 'token_count', 'locked',
])]
class MemorySummary extends Model
{
    /** @use HasFactory<MemorySummaryFactory> */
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
