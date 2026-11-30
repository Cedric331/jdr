<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\TurnParticipationStatus;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Un joueur a valide son tour, ou l'a passe.
 *
 * Met a jour le bandeau « on attend encore... » sans que personne n'ait a
 * rafraichir sa page.
 */
class PlayerReady implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Turn $turn,
        public User $joueur,
        public TurnParticipationStatus $statut,
    ) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->turn->campaign_id);
    }

    public function broadcastAs(): string
    {
        return 'joueur.pret';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'joueur' => ['id' => $this->joueur->id, 'nom' => $this->joueur->name],
            'statut' => $this->statut->value,
            'tour' => [
                'id' => $this->turn->id,
                'numero' => $this->turn->number,
                'statut' => $this->turn->status->value,
                'attendus' => $this->turn->enAttente()
                    ->get(['users.id', 'users.name'])
                    ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])
                    ->all(),
                'premiereValidationA' => $this->turn->first_ready_at?->toIso8601String(),
            ],
        ];
    }
}
