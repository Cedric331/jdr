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
 * Le journal vient de s'enrichir.
 *
 * Il ne se remplit pas tout seul : le MJ y inscrit les PNJ rencontres, les
 * lieux, les quetes. Mais rien ne le disait, et le panneau n'etait rafraichi
 * qu'au chargement de la page : une table jouait trois heures sans voir
 * qu'un carnet se remplissait a cote d'elle.
 *
 * L'evenement ne porte que le TYPE et le TITRE, assez pour un avis en bas
 * d'ecran. Le contenu reste au panneau, qui ira le chercher : une entree de
 * lieu fait plusieurs paragraphes, et quatre joueurs n'ont pas besoin de les
 * recevoir pour lire une ligne d'avis. C'est aussi ce qui garde le message
 * loin de la taille maximale d'une diffusion Reverb, deja rencontree une
 * fois sur une narration longue.
 */
class JournalEnrichi implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @param  list<array{type: string, libelle: string, titre: string, nouvelle: bool}>  $entrees
     */
    public function __construct(
        public Campaign $campaign,
        public array $entrees,
    ) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->campaign->id);
    }

    public function broadcastAs(): string
    {
        return 'journal.enrichi';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return ['entrees' => $this->entrees];
    }
}
