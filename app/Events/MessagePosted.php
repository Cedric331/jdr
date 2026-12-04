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
 * joueurs. Un message prive du MJ ne passe JAMAIS par ici, il a son propre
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
        $this->message->loadMissing([
            'user:id,name', 'character:id,name', 'turn',
        ]);

        $segments = $this->message->segments();

        return [
            'message' => [
                'id' => $this->message->id,
                // Le numero du tour pose la separation dans le fil :
                // un message recu en direct doit la porter comme un
                // message relu au rechargement.
                'tour' => $this->message->turn?->number,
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
