<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AuthorType;
use App\Enums\MessageChannel;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $campaign_id
 * @property ?int $turn_id
 * @property AuthorType $author_type
 * @property ?int $user_id
 * @property ?int $character_id
 * @property MessageChannel $channel
 * @property ?int $recipient_user_id
 * @property string $content
 * @property ?array<array-key, mixed> $meta
 * @property bool $compacted
 * @property ?Carbon $hidden_at
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'turn_id', 'author_type', 'user_id', 'character_id',
    'channel', 'recipient_user_id', 'content', 'meta', 'compacted',
    'hidden_at',
])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'author_type' => AuthorType::class,
            'channel' => MessageChannel::class,
            'meta' => 'array',
            'compacted' => 'boolean',
            'hidden_at' => 'datetime',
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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Character, $this> */
    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }

    /**
     * Messages qui peuvent atteindre l'API.
     *
     * C'est le filtre de ContextBuilder : le hors-jeu n'est pas « envoye
     * puis ignore », il n'est jamais charge.
     *
     * @param  Builder<Message>  $query
     */
    public function scopeEnvoyableAIa(Builder $query): void
    {
        $query->whereIn('channel', MessageChannel::valeursEnvoyeesAIa())
            ->whereNull('hidden_at');
    }

    /**
     * Messages pas encore absorbes dans un resume : le bloc « tours recents ».
     *
     * @param  Builder<Message>  $query
     */
    public function scopeNonCompacte(Builder $query): void
    {
        $query->where('compacted', false);
    }

    /**
     * Messages visibles par un utilisateur donne.
     *
     * Un message prive du MJ n'est visible que de son destinataire. Le
     * hors-jeu reste visible de tous les joueurs : il est muet cote IA, pas
     * cote table.
     *
     * @param  Builder<Message>  $query
     */
    public function scopeVisiblePar(Builder $query, User $user): void
    {
        $query->whereNull('hidden_at')
            ->where(function (Builder $q) use ($user): void {
                $q->where('channel', '!=', MessageChannel::PriveMj->value)
                    ->orWhere('user_id', $user->id)
                    ->orWhere('recipient_user_id', $user->id);
            });
    }

    /**
     * Question de regles (« HJ ») plutot qu'action de personnage.
     *
     * Envoyee a l'IA, mais balisee comme hors-fiction : elle n'avance pas le
     * temps de jeu (regles, section 10).
     */
    public function estHorsFiction(): bool
    {
        return (bool) data_get($this->meta, 'hors_fiction', false);
    }
}
