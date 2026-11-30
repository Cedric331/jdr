<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Message visible de toute la table.
 *
 * Porte le public ET le hors-jeu : le hors-jeu est muet cote IA, pas cote
 * joueurs. Un message prive du MJ ne passe JAMAIS par ici — il a son propre
 * evenement, sur un canal prive.
 */
class MessagePosted implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message) {}

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('campaign.'.$this->message->campaign_id);
    }

    public function broadcastAs(): string
    {
        return 'message.poste';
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
