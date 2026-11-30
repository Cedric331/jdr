<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CampaignStatus;
use App\Enums\MessageChannel;
use App\Enums\TurnParticipationStatus;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;

class MessagePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->is_admin ? true : null;
    }

    /**
     * Un message prive du MJ n'est visible que de son auteur et de son
     * destinataire. Le hors-jeu reste visible de toute la table : il est
     * muet cote IA, pas cote joueurs.
     */
    public function view(User $user, Message $message): bool
    {
        if (! $user->participeA($message->campaign)) {
            return false;
        }

        if ($message->hidden_at !== null) {
            return false;
        }

        if ($message->channel !== MessageChannel::PriveMj) {
            return true;
        }

        return $message->user_id === $user->id
            || $message->recipient_user_id === $user->id;
    }

    /**
     * On n'ecrit que dans une partie dont on est membre actif.
     *
     * Une partie en brouillon accepte le hors-jeu : les joueurs creent
     * leurs personnages et ont besoin de se parler. Ce canal n'est jamais
     * envoye au MJ, donc il ne coute rien.
     */
    public function create(User $user, Campaign $campaign, ?MessageChannel $channel = null): bool
    {
        if (! $user->participeA($campaign)) {
            return false;
        }

        if ($campaign->status === CampaignStatus::Brouillon) {
            return $channel === MessageChannel::HorsJeu;
        }

        return $campaign->status === CampaignStatus::EnCours;
    }

    /**
     * Corriger ou retirer son propre message.
     *
     * Trois conditions, et chacune a sa raison. C'est le sien : on ne
     * reecrit pas ce qu'un autre a dit. Le tour est encore ouvert : une
     * fois resolu, le MJ a LU ce message et a pu batir son recit dessus,
     * le changer reecrirait l'histoire. Et on n'a pas encore valide : la
     * validation est la facon de dire qu'on a fini.
     */
    public function update(User $user, Message $message): bool
    {
        if ($message->user_id !== $user->id) {
            return false;
        }

        $tour = $message->turn;

        if ($tour?->status->accepteDesActions() !== true) {
            return false;
        }

        return $tour->participants()
            ->whereKey($user->id)
            ->wherePivotIn('status', [TurnParticipationStatus::EnAttente->value])
            ->exists();
    }

    /** Retirer son message obeit aux memes regles que le corriger. */
    public function delete(User $user, Message $message): bool
    {
        return $this->update($user, $message);
    }

    /** Masquer un message : reserve a l'hote. */
    public function hide(User $user, Message $message): bool
    {
        return $user->estHoteDe($message->campaign);
    }
}
