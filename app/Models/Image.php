<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ImageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Illustration generee. Module optionnel, ETEINT par defaut.
 *
 * Rien n'ecrit ici tant que les deux interrupteurs (global et par partie) ne
 * sont pas actifs.
 */
#[Fillable([
    'campaign_id', 'turn_id', 'character_id', 'prompt', 'provider', 'path',
    'status', 'cost_usd', 'requested_by', 'requested_by_user_id',
])]
class Image extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => ImageStatus::class,
            'cost_usd' => 'decimal:6',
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

    /** @return BelongsTo<Character, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }
}
