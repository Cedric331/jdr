<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\AuthorType;
use App\Enums\MessageChannel;
use App\Events\MessagePosted;
use App\Events\PrivateMessage;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Message;
use App\Models\User;

class MessageService
{
    /**
     * Depose le message d'un joueur.
     *
     * Le canal decide de tout : le hors-jeu reste entre joueurs et ne sera
     * jamais charge lors de l'assemblage du prompt ; une question de regles
     * part sur le canal prive du MJ, balisee hors-fiction pour ne pas etre
     * prise pour une action de personnage.
     */
    public function poster(
        Campaign $campagne,
        User $auteur,
        string $contenu,
        MessageChannel $canal = MessageChannel::Public,
        ?Character $personnage = null,
        bool $horsFiction = false,
    ): Message {
        // Le hors-jeu n'appartient a aucun tour : le temps du jeu est fige
        // pendant une discussion entre joueurs.
        $tour = $canal === MessageChannel::HorsJeu
            ? null
            : $campagne->tourCourant();

        $personnage ??= $campagne->characters()
            ->where('user_id', $auteur->id)
            ->first();

        $message = Message::create([
            'campaign_id' => $campagne->id,
            'turn_id' => $tour?->id,
            'author_type' => AuthorType::Joueur,
            'user_id' => $auteur->id,
            'character_id' => $canal === MessageChannel::HorsJeu ? null : $personnage?->id,
            'channel' => $canal,
            'content' => trim($contenu),
            'meta' => $horsFiction ? ['hors_fiction' => true] : null,
        ]);

        $this->diffuser($message);

        return $message;
    }

    /**
     * Corrige un message deja poste.
     *
     * Rien a diffuser d'un evenement propre : le fil des joueurs se met a
     * jour par le rechargement d'Inertia, et un message corrige n'est pas
     * un message nouveau. Le flux temps reel sert a annoncer ce qui ARRIVE,
     * pas a resynchroniser ce qui change.
     */
    public function corriger(Message $message, string $contenu): Message
    {
        $message->update(['content' => trim($contenu)]);

        return $message;
    }

    /**
     * Retire un message que son auteur n'a pas encore valide.
     *
     * Une suppression franche, pas un masquage : au moment ou le tour se
     * resoudra, ce message n'aura ete lu ni par le MJ ni par la table. Il
     * n'y a aucune histoire a preserver, contrairement a un message que
     * l'hote masque apres coup.
     */
    public function retirer(Message $message): void
    {
        $message->delete();
    }

    /**
     * Message de service : ouverture de scene, jet de des, avertissement.
     *
     * Toujours public : il n'y a rien de secret dans un message systeme.
     *
     * @param  array<string, mixed>|null  $meta
     */
    public function systeme(Campaign $campagne, string $contenu, ?array $meta = null): Message
    {
        $message = Message::create([
            'campaign_id' => $campagne->id,
            'turn_id' => $campagne->tourCourant()?->id,
            'author_type' => AuthorType::Systeme,
            'channel' => MessageChannel::Public,
            'content' => $contenu,
            'meta' => $meta,
        ]);

        $this->diffuser($message);

        return $message;
    }

    /**
     * Diffuse le message sur le bon canal Reverb.
     *
     * Un message prive ne passe JAMAIS par le canal partage, meme pour etre
     * filtre cote navigateur : il part sur le canal prive de son seul
     * destinataire. A defaut de destinataire explicite, un joueur qui
     * ecrit au MJ, c'est son auteur, pour que ses autres onglets suivent.
     */
    private function diffuser(Message $message): void
    {
        if ($message->channel === MessageChannel::PriveMj) {
            $destinataire = $message->recipient_user_id ?? $message->user_id;

            if ($destinataire !== null) {
                PrivateMessage::dispatch($message, $destinataire);
            }

            return;
        }

        MessagePosted::dispatch($message);
    }
}
