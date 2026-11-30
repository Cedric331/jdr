<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CharacterRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trace de chaque modification de fiche.
 *
 * C'est la preuve qu'un PV n'a pas ete invente, et le moyen de revenir en
 * arriere quand l'IA s'est trompee.
 *
 * @property int $id
 * @property int $character_id
 * @property ?int $turn_id
 * @property array<array-key, mixed> $diff
 * @property ?array<array-key, mixed> $before
 * @property ?string $reason
 * @property string $source
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable(['character_id', 'turn_id', 'diff', 'before', 'reason', 'source'])]
class CharacterRevision extends Model
{
    /** @use HasFactory<CharacterRevisionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'diff' => 'array',
            'before' => 'array',
        ];
    }

    /**
     * Cette revision peut-elle etre annulee ?
     *
     * Les revisions ecrites avant l'ajout de `before` n'ont pas d'etat
     * d'origine : on peut les lire, pas les defaire.
     */
    public function estAnnulable(): bool
    {
        return filled($this->before);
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
