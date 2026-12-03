<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ChronicleFate;
use Database\Factories\ChronicleEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Chronique du monde (regles, section 12).
 *
 * La seule table qui franchit la frontiere d'une partie : ce que les anciens
 * personnages ont fait reste vrai pour les suivants.
 *
 * Injectee tres condensee dans le `world_prompt` a la CREATION d'une partie
 * seulement. Zero token par tour.
 *
 * @property int $id
 * @property ?int $character_id
 * @property ?int $campaign_id
 * @property string $systeme
 * @property string $name
 * @property ?string $people
 * @property ?string $era
 * @property ?string $rank
 * @property string $acts
 * @property ChronicleFate $fate
 * @property ?string $world_changes
 * @property bool $published
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'character_id', 'campaign_id', 'systeme', 'name', 'people', 'era', 'rank', 'acts',
    'fate', 'world_changes', 'published',
])]
class ChronicleEntry extends Model
{
    /** @use HasFactory<ChronicleEntryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fate' => ChronicleFate::class,
            'published' => 'boolean',
        ];
    }

    /** @return BelongsTo<Character, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @param Builder<ChronicleEntry> $query */
    public function scopePubliee(Builder $query): void
    {
        $query->where('published', true);
    }

    /**
     * Forme condensee injectee dans le world_prompt.
     *
     * Volontairement sur une ligne : la Chronique ne doit jamais devenir un
     * poste de cout.
     */
    public function ligneCondensee(): string
    {
        $parties = array_filter([
            $this->name,
            $this->people,
            $this->rank,
            $this->fate->libelle(),
            $this->acts,
            // Ce que le monde garde, et non ce que le personnage a vecu :
            // c'est la seule part qui compte vraiment pour une autre table.
            $this->world_changes,
        ]);

        return implode(', ', $parties);
    }
}
