<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use Database\Factories\TurnFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $campaign_id
 * @property int $scene_id
 * @property int $number
 * @property TurnStatus $status
 * @property ?Carbon $opened_at
 * @property ?Carbon $first_ready_at
 * @property ?Carbon $resolved_at
 * @property ?string $lock_token
 * @property ?Carbon $locked_at
 * @property ?Carbon $budget_refused_at
 * @property int $resolution_attempts
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'campaign_id', 'scene_id', 'number', 'status', 'opened_at',
    'first_ready_at', 'resolved_at', 'lock_token', 'locked_at',
    'budget_refused_at', 'resolution_attempts',
])]
class Turn extends Model
{
    /** @use HasFactory<TurnFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => TurnStatus::class,
            'opened_at' => 'datetime',
            'first_ready_at' => 'datetime',
            'resolved_at' => 'datetime',
            'locked_at' => 'datetime',
            'budget_refused_at' => 'datetime',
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

        // `isPast()` ne prend AUCUN argument : l'instant passe ici etait
        // ignore en silence, et le minuteur se comparait toujours a l'heure
        // reelle, y compris dans un test qui simule une autre heure.
        return $this->first_ready_at->addSeconds($secondes)
            ->lessThanOrEqualTo($maintenant ?? now());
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

        // Refuse faute de budget : la relance automatique s'arrete la.
        // Sans ce marqueur, le planificateur redispatcherait chaque minute,
        // un message systeme et une ligne ai_calls refusee a chaque fois.
        // L'hote force la resolution apres avoir ajuste le budget, ou la
        // reprise de seance remet le compteur a zero.
        if ($this->budget_refused_at !== null) {
            return false;
        }

        return $this->tousOntRepondu() || $this->minuteurExpire();
    }
}
