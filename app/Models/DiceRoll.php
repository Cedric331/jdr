<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jet de des lance par le SERVEUR.
 *
 * L'IA ne lance jamais de des : elle demande un jet, le serveur le calcule et
 * lui renvoie le resultat. Cette table en est la trace verifiable.
 */
#[Fillable([
    'campaign_id', 'turn_id', 'character_id', 'expression', 'results',
    'modifier', 'total', 'difficulty', 'critical_success', 'critical_failure',
    'reason',
])]
class DiceRoll extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'results' => 'array',
            'critical_success' => 'boolean',
            'critical_failure' => 'boolean',
        ];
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
