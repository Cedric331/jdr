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
 * Ce que le serveur tient de la partie : le combat et la date du jour.
 *
 * Ni l'un ni l'autre n'est un message : ce sont des etats, pas des
 * evenements du fil. Ils arrivent donc par leur propre canal et viennent
 * remplacer ce qui etait affiche, au lieu de s'empiler dans le recit.
 */
class EtatDeJeuMisAJour implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Campaign $campaign) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->campaign->id);
    }

    public function broadcastAs(): string
    {
        return 'etat.jeu';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'combat' => $this->campaign->combatEnCours(),
            'temps' => $this->campaign->tempsDeJeu(),
            // L'ambiance sonore de la scene. Un etat, pas un message : le
            // lecteur de chaque joueur suit ou se tait, selon son choix.
            'ambiance' => $this->campaign->ambiance,
        ];
    }
}
