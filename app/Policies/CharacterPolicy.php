<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;

class CharacterPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->is_admin ? true : null;
    }

    /**
     * Toute la table voit les fiches des PJ : c'est un jeu de groupe.
     * Les PNJ restent caches, leurs caracteristiques font partie du jeu du MJ.
     */
    public function view(User $user, Character $character): bool
    {
        if (! $user->participeA($character->campaign)) {
            return false;
        }

        return $character->estPj() || $user->estHoteDe($character->campaign);
    }

    public function create(User $user, Campaign $campaign): bool
    {
        return $user->participeA($campaign);
    }

    /**
     * Un joueur ne modifie que sa propre fiche, et seulement a la creation :
     * en jeu, les fiches ne changent que par `cloturer_tour`, valide cote
     * serveur. L'hote peut corriger une incoherence.
     */
    public function update(User $user, Character $character): bool
    {
        return $character->user_id === $user->id
            || $user->estHoteDe($character->campaign);
    }

    public function delete(User $user, Character $character): bool
    {
        return $user->estHoteDe($character->campaign);
    }
}
