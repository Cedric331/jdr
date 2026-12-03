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
 * Le recapitulatif vient d'etre ecrit.
 *
 * Il est produit par un job en file : au moment ou la page repond a l'hote
 * qui l'a demande, il n'existe pas encore, et rien ne prevenait le
 * navigateur quand il atterrissait. L'hote payait un appel puis ne voyait
 * rien, jusqu'a ce qu'il pense a recharger : constate en partie reelle le
 * 3 decembre.
 *
 * Diffuse a TOUTE la table, pas au seul hote : le rappel sert precisement
 * quand la table entiere a perdu le fil.
 */
class RecapPret implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Campaign $campaign) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->campaign->id);
    }

    public function broadcastAs(): string
    {
        return 'recap.pret';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'recap' => [
                'titre' => (string) $this->campaign->reglage('recap_seance_titre', 'Précédemment'),
                'texte' => (string) $this->campaign->reglage('recap_seance'),
                'date' => $this->campaign->reglage('recap_seance_le'),
            ],
        ];
    }
}
