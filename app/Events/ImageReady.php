<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\ImageStatus;
use App\Models\Image;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * Une illustration vient d'etre generee.
 *
 * Elle s'insere dans le fil a sa place, sans recharger la page, et sans
 * avoir fait attendre personne.
 */
class ImageReady implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Image $image) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->image->campaign_id);
    }

    public function broadcastAs(): string
    {
        return 'image.prete';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'image' => [
                'id' => $this->image->id,
                // Une illustration ratee se dit. Sans ce drapeau, la table
                // attend une image qui ne viendra jamais, et personne ne
                // sait s'il faut patienter ou recommencer.
                'echouee' => $this->image->status === ImageStatus::Echouee,
                'tourId' => $this->image->turn_id,
                'tour' => $this->image->turn?->number,
                'url' => $this->image->path === null
                    ? null
                    : Storage::disk(config('jdr.images.disque', 'public'))->url($this->image->path),
                'prompt' => $this->image->prompt,
                'date' => $this->image->created_at->format(DATE_RFC3339_EXTENDED),
            ],
        ];
    }
}
