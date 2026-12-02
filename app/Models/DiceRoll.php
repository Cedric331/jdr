<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DiceRollFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Jet de des lance par le SERVEUR.
 *
 * L'IA ne lance jamais de des : elle demande un jet, le serveur le calcule et
 * lui renvoie le resultat. Cette table en est la trace verifiable.
 *
 * @property int $id
 * @property int $campaign_id
 * @property ?int $turn_id
 * @property ?int $character_id
 * @property string $expression
 * @property array<array-key, mixed> $results
 * @property int $modifier
 * @property int $total
 * @property ?int $difficulty
 * @property bool $critical_success
 * @property bool $critical_failure
 * @property ?string $reason
 * @property bool $secret
 * @property ?Carbon $revealed_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'turn_id', 'character_id', 'expression', 'results',
    'modifier', 'total', 'difficulty', 'critical_success', 'critical_failure',
    'reason', 'secret', 'revealed_at',
])]
class DiceRoll extends Model
{
    /** @use HasFactory<DiceRollFactory> */
    use HasFactory;

    /**
     * Les millisecondes comptent : elles rangent le fil.
     *
     * Sans elles, Eloquent tronque a la seconde, et un jet de des se
     * retrouve a egalite avec la narration qui le commente. Voir la
     * migration `affiner_l_horodatage_du_fil`.
     */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return [
            'results' => 'array',
            'critical_success' => 'boolean',
            'critical_failure' => 'boolean',
            'secret' => 'boolean',
            'revealed_at' => 'datetime',
        ];
    }

    /**
     * Les jets que la table a le droit de voir.
     *
     * Un jet cache n'existe pas pour les joueurs tant que le MJ ne l'a pas
     * revele. Le filtre est ICI, sur la requete, et pas dans l'affichage :
     * un jet secret qui part au navigateur est deja perdu, quoi qu'en fasse
     * le JavaScript ensuite.
     *
     * @param  Builder<DiceRoll>  $query
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where(function (Builder $q): void {
            $q->where('secret', false)->orWhereNotNull('revealed_at');
        });
    }

    /** Le MJ montre enfin ce qu'il avait lance en secret. */
    public function reveler(): bool
    {
        if (! $this->secret || $this->revealed_at !== null) {
            return false;
        }

        $this->forceFill(['revealed_at' => now()])->save();

        return true;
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

    /**
     * Le jet atteint-il la difficulte annoncee ?
     *
     * Sans difficulte annoncee, il n'y a rien a reussir ou a rater : c'est un
     * jet de quantite (degats, soins, butin).
     */
    public function estReussi(): ?bool
    {
        if ($this->difficulty === null) {
            return null;
        }

        return $this->total >= $this->difficulty;
    }
}
