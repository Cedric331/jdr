<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlayerNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Le carnet d'un joueur, pour une partie.
 *
 * Personnel : ni les autres joueurs, ni le MJ, ni l'IA n'y ont acces. C'est
 * la troisieme chose du projet a ne JAMAIS entrer dans un prompt, avec le
 * canal hors-jeu et les messages prives des autres.
 *
 * @property int $id
 * @property int $campaign_id
 * @property int $user_id
 * @property ?string $content
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable(['campaign_id', 'user_id', 'content'])]
class PlayerNote extends Model
{
    /** @use HasFactory<PlayerNoteFactory> */
    use HasFactory;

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
