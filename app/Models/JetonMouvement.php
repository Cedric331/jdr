<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Une ligne du grand livre des jetons.
 *
 * Le solde vit sur `users` pour se lire d'une requete ; le grand livre
 * existe pour l'expliquer. Un solde qu'on ne peut pas justifier ligne a
 * ligne est un litige client qu'on ne peut pas trancher.
 *
 * @property int $id
 * @property int $user_id
 * @property int $delta
 * @property string $poche
 * @property string $motif
 * @property ?string $reference
 * @property ?int $campaign_id
 * @property ?int $ai_call_id
 * @property ?Carbon $created_at
 */
#[Fillable(['user_id', 'delta', 'poche', 'motif', 'reference', 'campaign_id', 'ai_call_id'])]
class JetonMouvement extends Model
{
    /** Un mouvement ne se modifie jamais : pas de date de mise a jour. */
    public const ?string UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
