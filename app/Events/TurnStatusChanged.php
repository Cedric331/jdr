<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Turn;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Le tour a change d'etat : ouvert, en resolution, resolu.
 *
 * C'est ce qui allume l'indicateur « le MJ ecrit... » chez tous les joueurs
 * en meme temps.
 */
class TurnStatusChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Turn $turn) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->turn->campaign_id);
    }

    public function broadcastAs(): string
    {
        return 'tour.change';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'tour' => [
                'id' => $this->turn->id,
                'numero' => $this->turn->number,
                'statut' => $this->turn->status->value,
                // Le refus de budget voyage avec le statut : il ne se
                // deduit d'aucun des deux, et sans lui la table resterait
                // sur « tout le monde a joue » sans que rien n'arrive.
                'budgetRefuse' => $this->turn->budget_refused_at !== null,
                'attendus' => $this->turn->enAttente()
                    ->get(['users.id', 'users.name'])
                    ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])
                    ->all(),
                'premiereValidationA' => $this->turn->first_ready_at?->toIso8601String(),
                // Qui a joue, qui se fait attendre : la ligne au-dessus du
                // composeur se met a jour a CHAQUE validation, et c'est
                // precisement cet evenement-la qui l'annonce. Partageable,
                // contrairement a `monStatut`, qui reste propre a chacun.
                'table' => $this->turn->participants()
                    ->get(['users.id', 'users.name'])
                    ->map(fn ($u) => [
                        'id' => $u->id,
                        'nom' => $u->name,
                        'statut' => (string) $u->pivot->status,
                    ])
                    ->values()
                    ->all(),
            ],
        ];
    }
}
