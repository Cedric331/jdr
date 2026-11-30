<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CampaignStatus;
use App\Enums\MessageChannel;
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
     * On n'ecrit que dans une partie en cours dont on est membre actif.
     */
    public function create(User $user, Campaign $campaign): bool
    {
        if (! $user->participeA($campaign)) {
            return false;
        }

        return $campaign->status === CampaignStatus::EnCours;
    }

    /** Un joueur peut corriger son propre message tant que le tour est ouvert. */
    public function update(User $user, Message $message): bool
    {
        return $message->user_id === $user->id
            && $message->turn?->status->accepteDesActions() === true;
    }

    /** Masquer un message : reserve a l'hote. */
    public function hide(User $user, Message $message): bool
    {
        return $user->estHoteDe($message->campaign);
    }
}
