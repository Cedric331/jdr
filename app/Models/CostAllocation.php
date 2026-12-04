<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * La part d'un joueur dans le cout d'un appel.
 *
 * Ecriture comptable, pas etat de jeu : on n'en modifie jamais une, on en
 * ajoute. Le solde d'un joueur est la somme de ses parts, et c'est sur ce
 * solde que la boutique de credits viendra se brancher.
 *
 * @property int $id
 * @property int $ai_call_id
 * @property ?int $campaign_id
 * @property int $user_id
 * @property string $amount_usd
 * @property string $mode
 */
class CostAllocation extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'ai_call_id', 'campaign_id', 'user_id', 'amount_usd', 'mode',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount_usd' => 'decimal:6'];
    }

    /** @return BelongsTo<AiCall, $this> */
    public function aiCall(): BelongsTo
    {
        return $this->belongsTo(AiCall::class);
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
}
