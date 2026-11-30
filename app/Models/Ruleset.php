<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une VERSION d'un systeme de regles.
 *
 * Un import ne modifie jamais une ligne existante : il en cree une nouvelle.
 * Les parties epinglent la version qu'elles utilisent, et ne montent que si
 * leur hote l'accepte, entre deux seances.
 */
#[Fillable([
    'slug', 'version', 'label', 'core_prompt', 'core_prompt_tokens',
    'source_path', 'source_hash', 'parent_id', 'published_at',
])]
class Ruleset extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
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
