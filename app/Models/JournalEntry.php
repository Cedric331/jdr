<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\JournalType;
use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Faits durables, consultes par l'outil `rechercher_journal`.
 *
 * Jamais repetes dans les resumes : c'est precisement ce qui evite de payer
 * la memoire de la campagne a chaque tour.
 *
 * @property int $id
 * @property int $campaign_id
 * @property ?int $turn_id
 * @property JournalType $type
 * @property string $key
 * @property string $title
 * @property string $content
 * @property ?string $status
 * @property ?array<array-key, mixed> $meta
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'turn_id', 'type', 'key', 'title', 'content', 'status',
    'meta',
])]
class JournalEntry extends Model
{
    /** @use HasFactory<JournalEntryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'type' => JournalType::class,
            'meta' => 'array',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Turn, $this> */
    public function turn(): BelongsTo
    {
        return $this->belongsTo(Turn::class);
    }

    /** @param Builder<JournalEntry> $query */
    public function scopeRecherche(Builder $query, string $terme): void
    {
        $terme = trim($terme);

        if ($terme === '') {
            return;
        }

        $query->whereFullText(['title', 'content'], $terme, ['mode' => 'boolean']);
    }

    /**
     * Attitude d'un PNJ envers le groupe (regles, section 9).
     */
    public function attitude(): ?string
    {
        return data_get($this->meta, 'attitude');
    }
}
