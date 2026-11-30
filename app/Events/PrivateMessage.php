<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Echange prive avec le MJ, destine a UN SEUL joueur.
 *
 * Diffuse sur un canal prive par utilisateur : le contenu ne transite
 * jamais par le canal partage de la partie, meme chiffre.
 */
class PrivateMessage implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public Message $message,
        public int $destinataireId,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel(
            'campaign.'.$this->message->campaign_id.'.user.'.$this->destinataireId
        );
    }

    public function broadcastAs(): string
    {
        return 'message.prive';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        $this->message->loadMissing(['user:id,name', 'character:id,name']);

        return [
            'message' => [
                'id' => $this->message->id,
                'canal' => $this->message->channel->value,
                'auteur' => $this->message->user?->name
                    ?? $this->message->author_type->libelle(),
                'auteurType' => $this->message->author_type->value,
                'personnage' => $this->message->character?->name,
                'contenu' => $this->message->content,
                'horsFiction' => $this->message->estHorsFiction(),
                'date' => $this->message->created_at->toIso8601String(),
            ],
        ];
    }
}
