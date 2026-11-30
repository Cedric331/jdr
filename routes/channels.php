<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Autorisation des canaux
|--------------------------------------------------------------------------
|
| Les canaux disent EXACTEMENT la meme chose que les policies HTTP. Si les
| deux divergent, le temps reel ouvre une porte que le reste de
| l'application tient fermee.
|
*/

/**
 * Canal de presence d'une partie.
 *
 * Y transitent la narration, le statut du tour, les des, les fiches, et les
 * messages visibles de toute la table — y compris le hors-jeu, qui est muet
 * cote IA mais pas cote joueurs.
 *
 * Renvoyer un tableau place l'utilisateur dans la liste de presence : c'est
 * ce qui alimente les pastilles « en ligne ».
 */
Broadcast::channel('campaign.{campaign}', function (User $user, Campaign $campaign): array|bool {
    if (! $user->can('view', $campaign)) {
        return false;
    }

    return [
        'id' => $user->id,
        'name' => $user->name,
    ];
});

/**
 * Canal prive d'un joueur dans une partie.
 *
 * Porte les reponses du MJ reservees a ce joueur. Double verification :
 * il doit etre membre de la partie, ET etre bien celui qu'il pretend etre.
 */
Broadcast::channel(
    'campaign.{campaign}.user.{userId}',
    function (User $user, Campaign $campaign, int $userId): bool {
        return $user->id === $userId && $user->can('view', $campaign);
    },
);
