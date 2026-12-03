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

        $segments = $this->message->segments();

        return [
            'message' => [
                'id' => $this->message->id,
                'canal' => $this->message->channel->value,
                'auteur' => $this->message->user?->name
                    ?? $this->message->author_type->libelle(),
                'auteurType' => $this->message->author_type->value,
                'personnage' => $this->message->character?->name,
                // Le recit du MJ arrive deja decoupe : l'ecran met les
                // repliques en italique sans avoir a decider lui-meme ce
                // qui en est une.
                //
                // Et le texte ne part QU'UNE fois : l'envoyer aussi en
                // entier le doublait, et une narration longue depassait la
                // taille maximale d'un message Reverb, qui la refusait. La
                // table ne voyait alors rien arriver. Concatener les
                // segments redonne le texte exact, c'est l'invariant que
                // `DecoupageNarration::marquer()` tient et qui est teste.
                'segments' => $segments,
                'contenu' => $segments === null ? $this->message->content : null,
                'horsFiction' => $this->message->estHorsFiction(),
                // A la milliseconde : c'est l'horodatage qui recolle les
                // trois flux du fil en une seule histoire.
                'date' => $this->message->created_at->format(DATE_RFC3339_EXTENDED),
            ],
        ];
    }
}
