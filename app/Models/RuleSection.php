<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Section de regles detaillee, consultee par outil.
 *
 * Ces sections ne sont JAMAIS injectees dans le prompt : l'outil
 * `consulter_regle` les cherche a la demande. C'est ce qui permet de tenir le
 * bloc systeme sous 3 000 tokens tout en gardant les regles completes
 * accessibles.
 */
#[Fillable([
    'ruleset_id', 'slug', 'title', 'content', 'token_count', 'order',
    'content_hash',
])]
class RuleSection extends Model
{
    use HasFactory;

    /** @return BelongsTo<Ruleset, $this> */
    public function ruleset(): BelongsTo
    {
        return $this->belongsTo(Ruleset::class);
    }

    /**
     * Recherche FULLTEXT, en mode booleen pour accepter les expressions
     * courtes que l'IA emploie (« charge », « initiative »).
     *
     * @param  Builder<RuleSection>  $query
     */
    public function scopeRecherche(Builder $query, string $terme): void
    {
        $terme = trim($terme);

        if ($terme === '') {
            return;
        }

        $query->whereFullText(['title', 'content'], $terme, ['mode' => 'boolean']);
    }
}
