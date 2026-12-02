<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Loyaute;
use Database\Factories\CompanionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Compagnon, troupe ou monture (regles, section 21).
 *
 * « Des PNJ simplifies : ils peuvent combattre, mourir, deserter ou
 * trahir. » Une seule Valeur de combat tient lieu de Force et de Dexterite,
 * et la Loyaute remplace l'attitude.
 *
 * @property int $id
 * @property int $campaign_id
 * @property ?int $character_id
 * @property string $name
 * @property string $kind
 * @property int $combat_value
 * @property int $hp
 * @property int $hp_max
 * @property ?string $weapon
 * @property ?string $armor
 * @property Loyaute $loyalty
 * @property int $count
 * @property bool $alive
 * @property ?string $note
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'character_id', 'name', 'kind', 'combat_value',
    'hp', 'hp_max', 'weapon', 'armor', 'loyalty', 'count', 'alive', 'note',
])]
class Companion extends Model
{
    /** @use HasFactory<CompanionFactory> */
    use HasFactory;

    public const KINDS = ['compagnon', 'troupe', 'monture'];

    protected function casts(): array
    {
        return [
            'loyalty' => Loyaute::class,
            'alive' => 'boolean',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Character, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    /**
     * Ceux qui suivent encore.
     *
     * « Un compagnon mort ne revient pas » : on le garde en base, parce que
     * sa perte « peut affecter le moral des autres » et que le MJ doit
     * pouvoir s'en souvenir, mais il ne figure plus parmi les vivants.
     *
     * @param  Builder<Companion>  $query
     */
    public function scopeVivants(Builder $query): void
    {
        $query->where('alive', true);
    }

    /** Une troupe se compte ; un compagnon vaut un. */
    public function estUneTroupe(): bool
    {
        return $this->kind === 'troupe';
    }

    /**
     * Une ligne lisible, pour la fiche comme pour le prompt.
     *
     * La meme phrase des deux cotes : si le MJ et le joueur ne lisaient pas
     * la meme chose, l'un des deux finirait par se tromper.
     */
    public function enTexte(): string
    {
        $morceaux = [$this->name];

        if ($this->estUneTroupe() && $this->count > 1) {
            $morceaux[] = $this->count.' combattants';
        }

        $morceaux[] = 'valeur '.$this->combat_value;
        $morceaux[] = 'PV '.$this->hp.'/'.$this->hp_max;

        if ($this->weapon !== null) {
            $morceaux[] = $this->weapon;
        }

        if ($this->armor !== null) {
            $morceaux[] = $this->armor;
        }

        $morceaux[] = $this->loyalty->libelle();

        if ($this->note !== null) {
            $morceaux[] = $this->note;
        }

        return implode(', ', $morceaux);
    }
}
