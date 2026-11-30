<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable([
    'campaign_id', 'scene_id', 'number', 'status', 'opened_at',
    'first_ready_at', 'resolved_at', 'lock_token', 'resolution_attempts',
])]
class Turn extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => TurnStatus::class,
            'opened_at' => 'datetime',
            'first_ready_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /** @return BelongsTo<Scene, $this> */
    public function scene(): BelongsTo
    {
        return $this->belongsTo(Scene::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /** @return HasMany<DiceRoll, $this> */
    public function diceRolls(): HasMany
    {
        return $this->hasMany(DiceRoll::class);
    }

    /**
     * Joueurs attendus sur ce tour, avec leur etat.
     *
     * @return BelongsToMany<User, $this>
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'turn_user')
            ->withPivot(['status', 'ready_at'])
            ->withTimestamps();
    }

    /**
     * Joueurs dont on attend encore l'action.
     *
     * @return BelongsToMany<User, $this>
     */
    public function enAttente(): BelongsToMany
    {
        return $this->participants()
            ->wherePivot('status', TurnParticipationStatus::EnAttente->value);
    }

    /**
     * Tout le monde a joue : le tour peut partir en resolution.
     */
    public function tousOntRepondu(): bool
    {
        return ! $this->enAttente()->exists();
    }

    /**
     * Le minuteur est-il expire ?
     *
     * Il ne part PAS de l'ouverture du tour mais de la premiere validation :
     * tant que personne n'a joue, on n'impose rien.
     */
    public function minuteurExpire(?Carbon $maintenant = null): bool
    {
        if ($this->first_ready_at === null) {
            return false;
        }

        $secondes = (int) $this->campaign->reglage('minuteur_secondes', 180);

        if ($secondes <= 0) {
            return false;
        }

        return $this->first_ready_at->addSeconds($secondes)
            ->isPast($maintenant ?? now());
    }

    /**
     * Le tour doit-il etre resolu maintenant ?
     *
     * Trois declencheurs, comme le prevoit la specification : tout le monde a
     * valide, le minuteur a expire, ou l'hote force (gere a part).
     */
    public function doitEtreResolu(): bool
    {
        if ($this->status !== TurnStatus::Ouvert) {
            return false;
        }

        return $this->tousOntRepondu() || $this->minuteurExpire();
    }
}
