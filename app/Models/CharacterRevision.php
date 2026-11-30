<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trace de chaque modification de fiche.
 *
 * C'est la preuve qu'un PV n'a pas ete invente, et le moyen de revenir en
 * arriere quand l'IA s'est trompee.
 */
#[Fillable(['character_id', 'turn_id', 'diff', 'reason', 'source'])]
class CharacterRevision extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'diff' => 'array',
        ];
    }

    /** @return BelongsTo<Character, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    /** @return BelongsTo<Turn, $this> */
    public function turn(): BelongsTo
    {
        return $this->belongsTo(Turn::class);
    }
}
