<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\User;

/**
 * Un joueur ne voit que les parties dont il fait partie.
 *
 * C'est aussi cette policy qui autorise les canaux Reverb : les deux doivent
 * dire la meme chose, sinon le temps reel ouvre une porte que le HTTP ferme.
 */
class CampaignPolicy
{
    /**
     * Les administrateurs passent partout, sauf la ou la decision appartient
     * au proprietaire (voir `delete`).
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->is_admin && $ability !== 'delete') {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Campaign $campaign): bool
    {
        return $user->participeA($campaign);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign);
    }

    public function delete(User $user, Campaign $campaign): bool
    {
        return $campaign->owner_id === $user->id;
    }

    /** Inviter de nouveaux joueurs. */
    public function invite(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign);
    }

    /**
     * Forcer la resolution d'un tour sans attendre tout le monde.
     *
     * Reserve a l'hote : c'est une action qui declenche un appel facture.
     */
    public function forcerResolution(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status === CampaignStatus::EnCours;
    }

    /**
     * Lancer la partie : declenche l'appel qui ecrit la scene d'ouverture.
     */
    public function lancer(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status === CampaignStatus::Brouillon;
    }

    /** Mettre en pause ou reprendre (fin de seance). */
    public function pause(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign);
    }

    /** Accepter une montee de version des regles. */
    public function changerVersionRegles(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status !== CampaignStatus::EnCours;
    }
}
