<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\RulesetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Une VERSION d'un systeme de regles.
 *
 * Un import ne modifie jamais une ligne existante : il en cree une nouvelle.
 * Les parties epinglent la version qu'elles utilisent, et ne montent que si
 * leur hote l'accepte, entre deux seances.
 *
 * @property int $id
 * @property string $slug
 * @property string $systeme
 * @property int $version
 * @property string $label
 * @property string $core_prompt
 * @property int $core_prompt_tokens
 * @property ?string $source_path
 * @property ?string $source_hash
 * @property ?int $parent_id
 * @property ?Carbon $published_at
 * @property ?Carbon $reserved_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'slug', 'systeme', 'version', 'label', 'core_prompt', 'core_prompt_tokens',
    'source_path', 'source_hash', 'parent_id', 'published_at', 'reserved_at',
])]
class Ruleset extends Model
{
    /** @use HasFactory<RulesetFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'reserved_at' => 'datetime',
        ];
    }

    /** @return HasMany<RuleSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(RuleSection::class)->orderBy('order');
    }

    /** @return HasMany<Campaign, $this> */
    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /** @return BelongsTo<Ruleset, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Ruleset::class, 'parent_id');
    }

    /** @param Builder<Ruleset> $query */
    public function scopePubliee(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    /**
     * Les versions qu'on peut PROPOSER a la creation d'une partie.
     *
     * Troisieme etat depuis le 8 decembre 2026 : une version RESERVEE a
     * l'administration n'est publiee pour personne, mais reste jouable par
     * un compte `is_admin`. C'est ce qui garde la Terre du Milieu jouable
     * par son auteur le temps d'etudier la question des droits, sans la
     * proposer au public.
     *
     * @param  Builder<Ruleset>  $query
     */
    public function scopeProposableA(Builder $query, bool $admin): void
    {
        if ($admin) {
            $query->where(fn (Builder $q) => $q
                ->whereNotNull('published_at')
                ->orWhereNotNull('reserved_at'));

            return;
        }

        $query->publiee();
    }

    public function estReservee(): bool
    {
        return $this->reserved_at !== null;
    }

    /**
     * Une version CREUSE ne se publie pas.
     *
     * Constate en local le 5 decembre 2026 : deux versions sans la moindre
     * section, nees d'essais, etaient publiees et donc proposees aux
     * nouvelles parties. Une table qui s'y epingle joue sans regles : le MJ
     * improvise les difficultes, `consulter_regle` ne repond rien, et rien
     * ne le signale. Les importeurs refusent deja de fabriquer une telle
     * version ; ce garde couvre les autres chemins, seeders et bricolages
     * compris, au moment ou la coquille deviendrait dangereuse.
     */
    public function estPubliable(): bool
    {
        return $this->motifDeNonPublication() === null;
    }

    public function motifDeNonPublication(): ?string
    {
        if (trim((string) $this->core_prompt) === '') {
            return 'Le prompt condensé est vide : une version sans règles ne se publie pas.';
        }

        if (! $this->sections()->exists()) {
            return 'Aucune section : consulter_regle ne répondrait rien, la version ne se publie pas.';
        }

        return null;
    }

    /**
     * Derniere version publiee d'un systeme.
     */
    public static function derniereVersion(string $slug): ?self
    {
        return self::query()
            ->where('slug', $slug)
            ->publiee()
            ->orderByDesc('version')
            ->first();
    }

    /**
     * Derniere version publiee d'un SYSTEME de jeu.
     *
     * Par date de publication, et non par numero de version : celui-ci
     * compte a l'interieur d'une lignee (`slug`), et rien n'interdit demain
     * deux lignees servies par le meme moteur, une campagne maison batie
     * sur D&D par exemple. Comparer leurs numeros n'aurait aucun sens.
     */
    public static function derniereVersionDuSysteme(string $systeme, bool $avecReservees = false): ?self
    {
        return self::query()
            ->where('systeme', $systeme)
            ->proposableA($avecReservees)
            ->orderByRaw('COALESCE(published_at, reserved_at) DESC')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Une version plus recente que celle-ci existe-t-elle ?
     *
     * C'est ce qui declenche l'avertissement propose a l'hote.
     */
    public function versionPlusRecente(): ?self
    {
        return self::query()
            ->where('slug', $this->slug)
            ->where('version', '>', $this->version)
            ->publiee()
            ->orderByDesc('version')
            ->first();
    }

    public function nomComplet(): string
    {
        return "{$this->label} (v{$this->version})";
    }
}
