<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\CampaignRole;
use App\Enums\CharacterStatus;
use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use App\Events\PlayerReady;
use App\Events\TurnStatusChanged;
use App\Jobs\ResoudreTourJob;
use App\Models\Campaign;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cycle de vie d'un tour de table.
 *
 * Un tour s'ouvre, les joueurs y deposent leurs actions, puis il se resout
 * en UN SEUL appel a l'IA. Toute la logique de « qui est attendu » vit ici :
 * la phase 1 l'utilise sans IA, la phase 2 branchera ResoudreTourJob au bout.
 */
class TurnService
{
    /**
     * Ouvre le tour suivant d'une partie.
     *
     * Chaque joueur actif recoit une ligne « en attente » : c'est ce qui
     * permet d'afficher qui manque, sans calcul.
     */
    public function ouvrir(Campaign $campagne, ?Scene $scene = null): Turn
    {
        return DB::transaction(function () use ($campagne, $scene): Turn {
            $scene ??= $campagne->sceneCourante() ?? $this->ouvrirPremiereScene($campagne);

            $numero = (int) $campagne->turns()->max('number') + 1;

            $tour = $campagne->turns()->create([
                'scene_id' => $scene->id,
                'number' => $numero,
                'status' => TurnStatus::Ouvert,
                'opened_at' => now(),
            ]);

            $this->synchroniserParticipants($tour);

            TurnStatusChanged::dispatch($tour);

            return $tour;
        });
    }

    /**
     * Aligne les participants d'un tour ouvert sur les joueurs actifs.
     *
     * Appele a l'ouverture, et quand quelqu'un rejoint la partie en cours de
     * tour : sans cela, le tour se resoudrait sans attendre le nouvel
     * arrivant.
     */
    public function synchroniserParticipants(Turn $tour): void
    {
        if ($tour->status !== TurnStatus::Ouvert) {
            return;
        }

        $actifs = $tour->campaign->activeMembers()->pluck('users.id');

        // Un joueur dont le personnage est mort ou perdu reste a la table,
        // mais on n'attend plus rien de lui : la partie continue avec les
        // survivants, a deux joueurs comme a cinq.
        $horsJeu = $tour->campaign->characters()
            ->whereIn('user_id', $actifs)
            ->where('status', '!=', CharacterStatus::Vivant)
            ->pluck('user_id');

        $actifs = $actifs->diff($horsJeu);

        $deja = $tour->participants()->pluck('users.id');

        $manquants = $actifs->diff($deja);

        foreach ($manquants as $userId) {
            $tour->participants()->attach($userId, [
                'status' => TurnParticipationStatus::EnAttente->value,
            ]);
        }

        // Un joueur devenu inactif ne doit plus bloquer la resolution.
        $partis = $deja->diff($actifs);

        if ($partis->isNotEmpty()) {
            $tour->participants()->detach($partis->all());
        }
    }

    /**
     * Le joueur valide son tour, ou passe.
     */
    public function marquer(
        Turn $tour,
        User $joueur,
        TurnParticipationStatus $statut,
    ): void {
        if ($tour->status !== TurnStatus::Ouvert) {
            return;
        }

        // Seuls les joueurs attendus marquent le tour : sans cette garde,
        // `syncWithoutDetaching` reinscrirait un joueur que la
        // synchronisation a volontairement ecarte, un personnage mort par
        // exemple, et la table l'attendrait de nouveau.
        if (! $tour->participants()->whereKey($joueur->id)->exists()) {
            return;
        }

        DB::transaction(function () use ($tour, $joueur, $statut): void {
            $tour->participants()->syncWithoutDetaching([
                $joueur->id => [
                    'status' => $statut->value,
                    'ready_at' => $statut->bloqueLaResolution() ? null : now(),
                ],
            ]);

            // Le minuteur part de la PREMIERE validation, pas de l'ouverture
            // du tour : tant que personne n'a joue, rien n'est impose.
            if (! $statut->bloqueLaResolution() && $tour->first_ready_at === null) {
                $tour->forceFill(['first_ready_at' => now()])->save();
            }
        });

        // Le bandeau « on attend encore... » se met a jour chez tout le
        // monde sans que personne n'ait a rafraichir.
        $tour = $tour->fresh();

        PlayerReady::dispatch($tour, $joueur, $statut);

        $this->resoudreSiNecessaire($tour);
    }

    /**
     * Declenche la resolution quand les conditions sont reunies.
     *
     * L'appel part TOUJOURS en file d'attente, jamais dans la requete HTTP
     * du joueur qui vient de valider : il n'a pas a attendre que le MJ
     * reflechisse, et un echec reseau ne doit pas casser sa soumission.
     */
    public function resoudreSiNecessaire(Turn $tour): bool
    {
        if (! $tour->doitEtreResolu()) {
            return false;
        }

        ResoudreTourJob::dispatch($tour->id);

        return true;
    }

    /**
     * Relance un tour que la resolution a laisse en echec.
     *
     * Les actions des joueurs sont intactes : seule la reponse du MJ a
     * manque. On remet donc le tour en etat de repartir, sans rien leur
     * demander de reecrire.
     */
    public function relancer(Turn $tour): bool
    {
        if ($tour->status !== TurnStatus::Echoue) {
            return false;
        }

        $tour->forceFill([
            'status' => TurnStatus::Ouvert,
            'lock_token' => null,
            'locked_at' => null,
            'budget_refused_at' => null,
        ])->save();

        TurnStatusChanged::dispatch($tour);

        ResoudreTourJob::dispatch($tour->id);

        return true;
    }

    /**
     * Qui est encore attendu, pour l'affichage du bandeau de tour.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function attendus(Turn $tour): array
    {
        return $tour->enAttente()
            ->get(['users.id', 'users.name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])
            ->all();
    }

    /**
     * Prend le verrou de resolution.
     *
     * Renvoie le jeton si le verrou a ete pris, null si un autre processus
     * l'avait deja. C'est ce qui garantit qu'un tour n'est jamais resolu
     * deux fois, donc qu'on ne paie jamais deux fois le meme appel.
     */
    public function verrouiller(Turn $tour): ?string
    {
        $jeton = bin2hex(random_bytes(16));

        $pris = Turn::query()
            ->whereKey($tour->id)
            ->where('status', TurnStatus::Ouvert)
            ->whereNull('lock_token')
            ->update([
                'status' => TurnStatus::EnResolution->value,
                'lock_token' => $jeton,
                // Le verrou est date : c'est ce qui permet au planificateur
                // de reconnaitre un verrou perime si le worker meurt sans
                // jamais le rendre.
                'locked_at' => now(),
                'resolution_attempts' => DB::raw('resolution_attempts + 1'),
                'updated_at' => now(),
            ]);

        if ($pris === 0) {
            return null;
        }

        $tour->refresh();

        // Allume l'indicateur « le MJ ecrit... » chez tous les joueurs.
        TurnStatusChanged::dispatch($tour);

        return $jeton;
    }

    /**
     * Rend le verrou sans resoudre : l'appel a echoue ou a ete refuse.
     *
     * L'ecriture est conditionnelle : seul un tour encore EN RESOLUTION peut
     * etre rendu. Un tour deja resolu est un tour paye et applique, et rien,
     * pas meme un echec tardif d'ouverture ou de compactage, ne doit le
     * rebasculer en echec : l'hote relancerait, et paierait une seconde fois
     * un tour dont la cloture serait appliquee deux fois.
     */
    public function liberer(Turn $tour, bool $echoue = false): void
    {
        $rendu = Turn::query()
            ->whereKey($tour->id)
            ->where('status', TurnStatus::EnResolution)
            ->update([
                'status' => ($echoue ? TurnStatus::Echoue : TurnStatus::Ouvert)->value,
                'lock_token' => null,
                'locked_at' => null,
                'updated_at' => now(),
            ]);

        if ($rendu === 0) {
            return;
        }

        $tour->refresh();

        TurnStatusChanged::dispatch($tour);
    }

    /**
     * Passe en echec un tour dont le verrou est perime.
     *
     * Un worker tue net (timeout, memoire, redeploiement) ne passe par aucun
     * `catch` : le tour restait en resolution pour toujours, et aucune action
     * de l'interface ne pouvait le rendre a la table. Au-dela du delai, plus
     * aucun worker ne peut etre vivant sur ce tour : on le rend a l'hote,
     * qui peut relancer.
     */
    public function echouerVerrouPerime(Turn $tour): bool
    {
        if ($tour->status !== TurnStatus::EnResolution) {
            return false;
        }

        $this->liberer($tour, echoue: true);

        return $tour->status === TurnStatus::Echoue;
    }

    private function ouvrirPremiereScene(Campaign $campagne): Scene
    {
        return $campagne->scenes()->create([
            'number' => 1,
            'title' => 'Prologue',
            'status' => 'en_cours',
        ]);
    }

    /**
     * Role d'un joueur dans la partie, pour savoir s'il peut forcer.
     */
    public function estHote(Campaign $campagne, User $joueur): bool
    {
        return $joueur->estHoteDe($campagne)
            || $campagne->members()
                ->whereKey($joueur->id)
                ->wherePivot('role', CampaignRole::Hote->value)
                ->exists();
    }
}
