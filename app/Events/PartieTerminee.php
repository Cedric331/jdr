<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Campaign;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * La partie est finie, et l'epilogue est ecrit.
 *
 * La salle ne peut pas le deviner : le composeur disparait, le bandeau de
 * tour n'a plus de sens, et chaque joueur se voit proposer son entree de
 * Chronique. Tout cela vient du serveur, donc la salle se recharge.
 */
class PartieTerminee implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Campaign $campaign) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->campaign->id);
    }

    public function broadcastAs(): string
    {
        return 'partie.terminee';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'statut' => $this->campaign->status->value,
        ];
    }
}
