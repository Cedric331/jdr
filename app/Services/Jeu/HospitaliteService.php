<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Support\Facades\DB;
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
    }

    /**
     * Ce qui doit se passer AVANT qu'un compte ne disparaisse.
     *
     * Appele par l'evenement `deleting` du modele User : il couvre la
     * suppression depuis le compte comme depuis l'administration.
     */
    public function avantSuppressionDuCompte(User $joueur): void
    {
        foreach ($joueur->campaigns()->get() as $partie) {
            $this->fairePartirLePersonnage($partie, $joueur);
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
     * Le personnage d'un joueur qui part sort de l'histoire.
     *
     * « Disparu » plutot qu'un statut neuf : c'est un destin que le jeu
     * connait deja (plus jamais attendu, plus de ligne d'etat au MJ), et
     * la Chronique sait le dire.
     */
    private function fairePartirLePersonnage(Campaign $partie, User $joueur): void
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

        $personnage->update(['status' => CharacterStatus::Disparu]);

        $this->messages->systeme(
            $partie,
            "{$personnage->name} disparaît de l'histoire : son joueur a quitté la table. "
            .'Le maître du jeu en tirera les conséquences dans le récit.',
        );
    }
}
