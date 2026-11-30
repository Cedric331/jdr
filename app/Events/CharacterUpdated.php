<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Character;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Une fiche vient d'etre modifiee par le MJ.
 *
 * Le panneau lateral se met a jour en direct : les joueurs voient leurs PV
 * baisser au moment ou le coup porte, pas au rechargement suivant.
 */
class CharacterUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Character $personnage) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->personnage->campaign_id);
    }

    public function broadcastAs(): string
    {
        return 'fiche.modifiee';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'personnage' => [
                'id' => $this->personnage->id,
                'joueurId' => $this->personnage->user_id,
                'nom' => $this->personnage->name,
                'statut' => $this->personnage->status->value,
                'ligne' => $this->personnage->compact_line,
                'fiche' => $this->personnage->sheet,
                'version' => $this->personnage->version,
            ],
        ];
    }
}
