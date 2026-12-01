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

    /**
     * Inviter de nouveaux joueurs, pendant la mise en place SEULEMENT.
     *
     * Une partie lancee a sa scene d'ouverture, ses fiches et son premier
     * tour : un arrivant n'aurait pas de personnage, et le MJ devrait
     * rattraper une histoire deja commencee. La table se ferme au lever de
     * rideau, et c'est aussi ce qui rend le moment lisible pour l'hote.
     */
    public function invite(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status === CampaignStatus::Brouillon;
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

    /**
     * Demander un rappel de ce qui vient de se passer.
     *
     * Reserve a l'hote : c'est un appel facture, meme s'il est bon marche.
     * Le projet tient le meme principe partout, et une table de quatre
     * joueurs qui cliquent chacun leur tour paierait quatre fois le meme
     * texte.
     */
    public function demanderRecap(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status === CampaignStatus::EnCours;
    }

    /**
     * Mettre un terme a la partie.
     *
     * L'hote, et personne d'autre : un joueur qui pourrait clore la table
     * mettrait fin a l'histoire de tous les autres. L'action declenche en
     * plus un appel facture, l'epilogue.
     */
    public function terminer(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status !== CampaignStatus::Terminee;
    }

    /** Accepter une montee de version des regles. */
    public function changerVersionRegles(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status !== CampaignStatus::EnCours;
    }
}
