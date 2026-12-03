<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\RuleSectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Section de regles detaillee, consultee par outil.
 *
 * Ces sections ne sont JAMAIS injectees dans le prompt : l'outil
 * `consulter_regle` les cherche a la demande. C'est ce qui permet de tenir le
 * bloc systeme sous 3 000 tokens tout en gardant les regles completes
 * accessibles.
 *
 * @property int $id
 * @property int $ruleset_id
 * @property string $categorie
 * @property string $cle
 * @property string $nom_fr
 * @property ?string $nom_en
 * @property ?array<string, mixed> $donnees
 * @property string $slug
 * @property string $title
 * @property string $content
 * @property int $token_count
 * @property int $order
 * @property ?string $content_hash
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'ruleset_id', 'categorie', 'cle', 'nom_fr', 'nom_en', 'slug', 'title',
    'content', 'donnees', 'token_count', 'order', 'content_hash',
])]
class RuleSection extends Model
{
    /** @use HasFactory<RuleSectionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['donnees' => 'array'];
    }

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

    /**
     * Une entree par son adresse : sa categorie et sa cle.
     *
     * C'est le chemin NORMAL vers une entree, et la recherche FULLTEXT n'est
     * plus que le secours. Avec 1 538 entrees, le booleen de MySQL en
     * francais, sans lemmatisation, rend « Boule de feu » pour qui cherche
     * « boules de feu » une fois sur deux ; une cle, jamais.
     *
     * @param  Builder<RuleSection>  $query
     * @param  array<int, string>  $cles
     */
    public function scopeAdressees(Builder $query, int $rulesetId, array $cles): void
    {
        $query->where('ruleset_id', $rulesetId)->where(
            function (Builder $q) use ($cles): void {
                foreach ($cles as $adresse) {
                    [$categorie, $cle] = self::decouperAdresse($adresse);

                    $cle === null
                        ? $q->orWhere('cle', $categorie)
                        : $q->orWhere(fn (Builder $w) => $w
                            ->where('categorie', $categorie)
                            ->where('cle', $cle));
                }
            }
        );
    }

    /**
     * « Sort/fireball » rend la categorie et la cle ; « fireball » seul rend
     * la cle, car une cle est deja unique dans la quasi-totalite des cas et
     * obliger le MJ a retenir la categorie lui ferait rater des entrees.
     *
     * @return array{0: string, 1: ?string}
     */
    public static function decouperAdresse(string $adresse): array
    {
        $adresse = trim($adresse);

        if (! str_contains($adresse, '/')) {
            return [$adresse, null];
        }

        [$categorie, $cle] = explode('/', $adresse, 2);

        return [trim($categorie), trim($cle)];
    }

    /** L'adresse complete de cette entree, telle que le MJ la redemandera. */
    public function adresse(): string
    {
        return $this->categorie.'/'.$this->cle;
    }
}
