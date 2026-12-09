<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Mail\TableConfiee;
use App\Models\Campaign;
use App\Models\Invitation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * L'hospitalite d'une table, et ce qu'il advient d'elle quand un compte
 * s'en va.
 *
 * Politique arbitree par Cedric le 6 decembre 2026 :
 *
 * - l'hote peut CONFIER la table a un autre joueur, a tout moment ;
 * - quand un hote supprime son compte, la table ne disparait plus avec lui
 *   (c'etait la cascade de `campaigns.owner_id`, et elle emportait
 *   l'histoire de tous les autres sans un mot) : elle passe a un joueur AU
 *   HASARD, qui pourra la confier a son tour ;
 * - le personnage d'un joueur qui part passe a « disparu » : plus jamais
 *   attendu, plus de ligne d'etat envoyee au MJ, et un message systeme
 *   previent la table pour que la fiction l'evacue. Sans cela, le MJ
 *   composait pour toujours avec un vivant fantome ;
 * - une table ou il ne reste personne d'autre part avec le compte, comme
 *   avant : la cascade fait ce travail.
 */
class HospitaliteService
{
    public function __construct(
        private readonly MessageService $messages,
    ) {}

    /**
     * Confie la table a un autre joueur.
     *
     * L'ancien hote reste a la table, en joueur ordinaire : confier n'est
     * pas partir.
     */
    public function transferer(Campaign $partie, User $nouvelHote, ?User $ancienHote = null): void
    {
        $estMembre = $partie->members()->whereKey($nouvelHote->id)->exists();

        if (! $estMembre) {
            throw new RuntimeException('Ce joueur n\'est pas a la table.');
        }

        if ($partie->owner_id === $nouvelHote->id) {
            throw new RuntimeException('Ce joueur est deja l\'hote.');
        }

        DB::transaction(function () use ($partie, $nouvelHote, $ancienHote): void {
            $partie->owner_id = $nouvelHote->id;
            $partie->save();

            $partie->members()->updateExistingPivot($nouvelHote->id, [
                'role' => CampaignRole::Hote->value,
            ]);

            if ($ancienHote !== null) {
                $partie->members()->updateExistingPivot($ancienHote->id, [
                    'role' => CampaignRole::Joueur->value,
                ]);
            }
        });

        if ($partie->status !== CampaignStatus::Terminee) {
            $this->messages->systeme(
                $partie,
                "{$nouvelHote->name} devient l'hôte de la table."
                .($ancienHote !== null ? " {$ancienHote->name} reste à la table, en joueur." : ''),
            );
        }

        // L'heritier ne l'a pas forcement demande : quand un compte part,
        // la table lui tombe dessus. Il se reveille responsable du budget
        // qu'elle depense et de sa fin, il faut qu'il le sache.
        if (app(PreferencesDeNotification::class)->veut($nouvelHote, 'table', $partie)) {
            Mail::to($nouvelHote)->queue(new TableConfiee(
                titre: $partie->title,
                prenom: $nouvelHote->name,
                ancienHote: $ancienHote?->name,
                lienPartie: route('parties.show', $partie->slug),
            ));
        }
    }

    /**
     * Ce qui doit se passer AVANT qu'un compte ne disparaisse.
     *
     * Appele par l'evenement `deleting` du modele User : il couvre la
     * suppression depuis le compte comme depuis l'administration.
     */
    public function avantSuppressionDuCompte(User $joueur): void
    {
        // La promesse de la page de confidentialite est « votre nom
        // disparait », et les cles etrangeres a NULL n'y suffisent pas :
        // des messages SYSTEME l'ont ecrit en toutes lettres (« X rejoint
        // la table », « X devient l'hote »). On ne touche qu'a eux : les
        // messages des joueurs sont leur parole, pas la notre, et la
        // conserver anonymisee est exactement ce que la page annonce.
        $this->effacerLeNomDesMessagesSysteme($joueur);

        // Les invitations qui portent son adresse : une adresse supprimee
        // ne doit pas survivre dans une table d'invitations.
        Invitation::query()->where('email', $joueur->email)->delete();

        foreach ($joueur->campaigns()->get() as $partie) {
            $this->confierLePersonnageAuMj($partie, $joueur);
        }

        foreach (Campaign::query()->where('owner_id', $joueur->id)->get() as $partie) {
            $heritier = $partie->members()
                ->whereKeyNot($joueur->id)
                ->inRandomOrder()
                ->first();

            if ($heritier === null) {
                // Personne d'autre a la table : elle part avec le compte,
                // par la cascade de la cle etrangere.
                continue;
            }

            $this->transferer($partie, $heritier);

            if ($partie->status !== CampaignStatus::Terminee) {
                $this->messages->systeme(
                    $partie,
                    'L\'hôte a quitté la table en supprimant son compte : '
                    ."{$heritier->name} en hérite, et pourra la confier à son tour.",
                );
            }
        }
    }

    /**
     * Retire le nom du partant des messages systeme de ses tables.
     *
     * Seulement le nom COMPLET, et seulement dans les messages systeme :
     * un prenom commun remplace a l'aveugle dans la prose des joueurs
     * abimerait des phrases qui ne parlent pas de lui. Le remplacant est
     * neutre et lisible : le recit garde son sens, le nom n'y est plus.
     */
    private function effacerLeNomDesMessagesSysteme(User $joueur): void
    {
        $parties = Campaign::query()
            ->where('owner_id', $joueur->id)
            ->orWhereHas('members', fn ($q) => $q->whereKey($joueur->id))
            ->pluck('id');

        if ($parties->isEmpty()) {
            return;
        }

        Message::query()
            ->whereIn('campaign_id', $parties)
            ->where('author_type', AuthorType::Systeme)
            ->where('content', 'like', '%'.$joueur->name.'%')
            ->each(function (Message $message) use ($joueur): void {
                $message->updateQuietly([
                    'content' => str_replace($joueur->name, 'un joueur parti', $message->content),
                ]);
            });
    }

    /**
     * Le personnage d'un joueur qui part passe au MAITRE DU JEU.
     *
     * Pas « disparu » : un personnage au fond d'un gouffre ne peut pas
     * s'evaporer d'un tour a l'autre sans entacher la narration (decision
     * de Cedric, 6 decembre 2026). Il devient un PNJ comme un autre : il
     * reste VIVANT, garde sa fiche, le MJ recoit sa ligne d'etat marquee
     * « tu le menes » et le fera evoluer ou sortir de l'histoire comme bon
     * lui semble. Il ne compte plus comme PJ : il n'est plus attendu aux
     * tours, ne retient pas la fin de partie quand les vrais PJ tombent,
     * et n'entre plus a la Chronique, qui est l'affaire des joueurs.
     */
    private function confierLePersonnageAuMj(Campaign $partie, User $joueur): void
    {
        if ($partie->status === CampaignStatus::Terminee) {
            return;
        }

        $personnage = $partie->characters()
            ->where('user_id', $joueur->id)
            ->where('kind', CharacterKind::Pj)
            ->where('status', CharacterStatus::Vivant)
            ->first();

        if ($personnage === null) {
            return;
        }

        $personnage->update(['kind' => CharacterKind::Pnj]);

        $this->messages->systeme(
            $partie,
            "Le joueur de {$personnage->name} a quitté la table. Le personnage reste "
            .'dans l\'histoire : le maître du jeu le mène désormais, et décidera de '
            .'son destin.',
        );
    }
}
