<?php

declare(strict_types=1);

namespace App\Services\Jeu;

use App\Enums\CharacterStatus;
use App\Events\CharacterUpdated;
use App\Models\CharacterRevision;
use App\Systemes\Registre;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Annule une modification de fiche.
 *
 * Le MJ se trompe : il retire un objet que le joueur n'avait pas, applique
 * des degats deja encaisses. Sans retour en arriere, la seule issue est de
 * corriger la fiche a la main en esperant retrouver les bons chiffres.
 *
 * L'annulation est elle-meme TRACEE : on ne reecrit pas l'histoire, on
 * ajoute une revision qui remet les valeurs d'avant. Une correction fautive
 * reste donc visible, et peut a son tour etre annulee.
 */
class SheetRollback
{
    public function __construct(
        private readonly Registre $systemes,
    ) {}

    public function annuler(CharacterRevision $revision): void
    {
        if (! $revision->estAnnulable()) {
            throw new RuntimeException(
                'Cette révision date d\'avant l\'enregistrement de l\'état précédent : '
                .'elle se lit, mais ne s\'annule pas.'
            );
        }

        $personnage = $revision->character;

        DB::transaction(function () use ($revision, $personnage): void {
            $fiche = $personnage->sheet;
            $statut = $personnage->status;
            $retabli = [];

            foreach ($revision->before as $chemin => $valeur) {
                $retabli[$chemin] = $valeur;

                if ($chemin === 'statut') {
                    $statut = CharacterStatus::from((string) $valeur);

                    continue;
                }

                // Une correction faite depuis l'administration remplace la
                // fiche entiere : elle ne se decrit pas chemin par chemin.
                if ($chemin === 'sheet') {
                    $fiche = (array) $valeur;

                    continue;
                }

                // Les deux chemins d'inventaire decrivaient une operation :
                // on remet la liste entiere telle qu'elle etait.
                if ($chemin === 'inventaire_ajoute' || $chemin === 'inventaire_retire') {
                    $fiche['inventaire'] = $valeur;

                    continue;
                }

                data_set($fiche, $chemin, $valeur);
            }

            // La mort reste definitive : remonter les PV ne ressuscite
            // personne (regles, section 5).
            if ((int) data_get($fiche, 'pv.actuels', 1) <= 0) {
                $statut = CharacterStatus::Mort;
            }

            // Et l'annulation non plus. Elle retablit des chiffres, pas un
            // destin : la mort et la perte (section 20) ne se defont pas,
            // meme depuis l'administration. C'est le meme principe que la
            // garde de `cloturer_tour`, et il ne depend pas du chemin pris.
            if (in_array($personnage->status, [CharacterStatus::Mort, CharacterStatus::Perdu], true)) {
                $statut = $personnage->status;
            }

            $personnage->forceFill([
                'sheet' => $fiche,
                'status' => $statut,
                'version' => $personnage->version + 1,
                'compact_line' => $this->systemes
                    ->pourLaPartie($personnage->campaign)
                    ->ligneDEtat($personnage->name, $fiche),
            ])->save();

            $personnage->revisions()->create([
                'turn_id' => $revision->turn_id,
                'diff' => $retabli,
                'before' => $revision->diff,
                'reason' => "Annulation de la révision #{$revision->id}",
                'source' => 'admin',
            ]);
        });

        CharacterUpdated::dispatch($personnage->fresh());
    }
}
