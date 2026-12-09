<?php

declare(strict_types=1);

namespace App\Services\Economie;

use App\Enums\AiUsage;
use App\Models\Campaign;
use App\Models\JetonMouvement;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Qui paie le prochain geste de cette table (9 decembre 2026).
 *
 * Deux regimes, et c'est un reglage de partie (`settings.paiement`) :
 *
 * - `hote` : le proprietaire assume tout, comme au premier jour de
 *   l'economie. C'est le bon choix quand il invite des gens qui n'ont pas
 *   de bourse.
 * - `tour_de_role`, LE DEFAUT : le cout passe d'un joueur a l'autre. Une
 *   table est une affaire commune, et faire porter une campagne entiere a
 *   l'hote le ferait renoncer a inviter.
 *
 * Le tour de role NE GARDE AUCUN COMPTEUR : il se deduit du grand livre,
 * qui sait deja qui a paye le dernier geste de cette partie. Un compteur
 * de plus serait un deuxieme etat a tenir d'accord avec le premier, et
 * c'est exactement ce qui finit par mentir. Conséquence agreable : un
 * joueur qui rejoint ou quitte la table entre deux tours ne derange rien.
 *
 * Celui qui n'a pas de quoi payer est SAUTE, jamais bloquant : la table
 * continue tant qu'un seul joueur peut payer, et le refus n'arrive que
 * lorsque plus personne ne le peut.
 */
final class PayeurDeLaTable
{
    public function __construct(
        private readonly Bourse $bourse,
    ) {}

    /**
     * Le payeur du prochain geste, ou null si personne ne peut l'assumer.
     */
    public function pour(Campaign $partie, int $prix): ?User
    {
        $candidats = $this->candidats($partie);

        if ($candidats->isEmpty()) {
            return null;
        }

        // Au tour de role, on repart de celui qui vient de payer ; sinon
        // la boucle ne tourne qu'une fois, sur l'hote.
        $depart = $this->rangDuDernierPayeur($partie, $candidats);

        foreach (range(1, $candidats->count()) as $pas) {
            $candidat = $candidats[($depart + $pas) % $candidats->count()];

            if ($this->bourse->peutPayer($candidat, $prix)) {
                return $candidat;
            }
        }

        return null;
    }

    /** Ce que coute un tour a cette table, dans son modele. */
    public function prixDuTour(Campaign $partie): int
    {
        return (int) ($partie->modelePour(AiUsage::Narration)?->cout_jetons ?? 1);
    }

    /**
     * Ce que la table doit voir : qui peut payer, et qui paie le prochain
     * tour. Sans cela, le tour de role serait une mecanique invisible, et
     * personne ne saurait quand recharger.
     *
     * @return array{mode: string, prix: int, total: int, prochain: ?int}
     */
    public function etatDeLaTable(Campaign $partie): array
    {
        $prix = $this->prixDuTour($partie);

        return [
            'mode' => $this->mode($partie),
            'prix' => $prix,
            'total' => (int) $this->candidats($partie)
                ->sum(fn (User $joueur) => $this->bourse->solde($joueur)),
            'prochain' => $this->pour($partie, $prix)?->id,
        ];
    }

    /**
     * Qui est en lice. Au tour de role, tous les membres ; sinon l'hote
     * seul. Les administrateurs ne paient jamais, ici comme ailleurs :
     * leurs tables ne sont deja pas facturees.
     *
     * L'ordre est celui des identifiants, le seul stable : il ne depend ni
     * de la casse d'un nom ni d'une date de connexion.
     *
     * @return Collection<int, User>
     */
    private function candidats(Campaign $partie): Collection
    {
        // Toujours une requete fraiche, des deux cotes : une relation
        // `owner` deja chargee porterait la bourse telle qu'elle etait au
        // debut de la requete, et un rechargement fait entre-temps ne se
        // verrait pas. On refuserait un geste que le joueur peut payer.
        if ($this->mode($partie) === 'hote') {
            return User::query()
                ->whereKey($partie->owner_id)
                ->get()
                ->values();
        }

        return $partie->members()
            ->where('users.is_admin', false)
            ->orderBy('users.id')
            ->get()
            ->values();
    }

    /**
     * Le rang du dernier payeur dans la liste, ou -1 pour commencer au
     * premier. Un payeur qui a quitte la table ne s'y trouve plus : la
     * rotation reprend naturellement au debut.
     *
     * @param  Collection<int, User>  $candidats
     */
    private function rangDuDernierPayeur(Campaign $partie, Collection $candidats): int
    {
        $dernier = JetonMouvement::query()
            ->where('campaign_id', $partie->id)
            ->where('motif', 'debit')
            ->latest('id')
            ->value('user_id');

        if ($dernier === null) {
            return -1;
        }

        $rang = $candidats->search(fn (User $joueur) => $joueur->id === (int) $dernier);

        return $rang === false ? -1 : $rang;
    }

    private function mode(Campaign $partie): string
    {
        return $partie->reglage('paiement') === 'hote' ? 'hote' : 'tour_de_role';
    }
}
