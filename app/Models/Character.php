<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Personnage joueur ou non joueur.
 *
 * `sheet` est un JSON valide par le schema du systeme de regles. L'IA ne le
 * reecrit jamais en entier : elle envoie des modifications ciblees que le
 * serveur valide avant d'appliquer.
 */
#[Fillable([
    'campaign_id', 'user_id', 'kind', 'name', 'sheet', 'compact_line',
    'appearance', 'status', 'version',
])]
class Character extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'kind' => CharacterKind::class,
            'status' => CharacterStatus::class,
            'sheet' => 'array',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CharacterRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(CharacterRevision::class);
    }

    /** @return HasMany<DiceRoll, $this> */
    public function diceRolls(): HasMany
    {
        return $this->hasMany(DiceRoll::class);
    }

    public function estPj(): bool
    {
        return $this->kind === CharacterKind::Pj;
    }

    /**
     * Valeur d'une caracteristique (Force, Endurance, Dexterite,
     * Intelligence, Perception, Charisme).
     */
    public function caracteristique(string $nom): int
    {
        return (int) data_get($this->sheet, "caracteristiques.{$nom}", 0);
    }

    public function pvActuels(): int
    {
        return (int) data_get($this->sheet, 'pv.actuels', 0);
    }

    public function pvMax(): int
    {
        return (int) data_get($this->sheet, 'pv.max', 0);
    }

    /**
     * Blessure grave : a un quart des PV maximum ou moins, le personnage
     * subit -3 a tous ses jets (regles, section 5).
     */
    public function estGravementBlesse(): bool
    {
        $max = $this->pvMax();

        return $max > 0 && $this->pvActuels() <= (int) floor($max / 4);
    }
}
