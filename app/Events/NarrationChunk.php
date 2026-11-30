<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un morceau de narration, diffuse pendant que le MJ ecrit.
 *
 * Diffuse IMMEDIATEMENT et non via la file : il part deja depuis un job, et
 * le passer par la file ajouterait une latence qui annulerait tout
 * l'interet de la diffusion au fil de l'eau.
 *
 * Les morceaux sont regroupes avant envoi pour ne pas saturer Reverb. Le
 * streaming ne coute rien de plus cote API.
 */
class NarrationChunk implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $campaignId,
        public int $turnId,
        public string $morceau,
        public bool $termine = false,
    ) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->campaignId);
    }

    public function broadcastAs(): string
    {
        return 'narration.morceau';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'tourId' => $this->turnId,
            'morceau' => $this->morceau,
            'termine' => $this->termine,
        ];
    }
}
