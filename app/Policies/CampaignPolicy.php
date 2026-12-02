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
     * Ce qu'un administrateur ne peut PAS contourner.
     *
     * Le droit d'administration sert a VOIR et a corriger, pas a jouer. Ces
     * capacites-la n'encodent pas une permission mais une REGLE DU JEU, et
     * une regle ne se contourne pas parce qu'on a la main sur le serveur :
     *
     * - `delete` appartient au proprietaire, pas a l'administration ;
     * - `invite` se ferme au lever de rideau, sinon un arrivant entrerait
     *   sans personnage et le tour en cours l'attendrait ;
     * - `lancer` n'a de sens qu'en brouillon ;
     * - `terminer`, `forcerResolution` et `demanderRecap` dependent de
     *   l'etat de la partie, et les deux dernieres DEPENSENT ;
     * - `pause` et `reprendre` aussi : la pause declenche un recapitulatif
     *   facture sur le budget de la table, et ces deux gestes de seance
     *   appartiennent a l'hote ;
     * - `changerVersionRegles` ne doit pas bouger sous une partie en cours.
     *
     * L'oubli coute cher et ne se voit pas : l'hote d'une partie lancee
     * voyait encore son bouton « Inviter » simplement parce qu'il etait
     * administrateur.
     *
     * @var array<int, string>
     */
    private const HORS_PRIVILEGE = [
        'delete', 'invite', 'lancer', 'terminer', 'forcerResolution',
        'demanderRecap', 'changerVersionRegles', 'pause', 'reprendre',
    ];

    /**
     * Les administrateurs voient tout, et jouent comme tout le monde.
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->is_admin && ! in_array($ability, self::HORS_PRIVILEGE, true)) {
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

    /**
     * Mettre en pause (fin de seance).
     *
     * Seule une partie EN COURS se met en pause. Sans cette garde, une
     * partie en brouillon passait en pause, et comme `lancer` exige le
     * brouillon et que `reprendre` l'aurait mise « en cours » sans scene ni
     * tour, la table etait definitivement injouable.
     */
    public function pause(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status === CampaignStatus::EnCours;
    }

    /**
     * Reprendre (debut de seance).
     *
     * Seule une partie EN PAUSE se reprend. Sans cette garde, une partie
     * terminee ressuscitait apres son epilogue, sans tour ouvert, et
     * « terminer » repayait un second epilogue.
     */
    public function reprendre(User $user, Campaign $campaign): bool
    {
        return $user->estHoteDe($campaign)
            && $campaign->status === CampaignStatus::EnPause;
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
