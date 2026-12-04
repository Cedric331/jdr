<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Character;
use App\Systemes\Contrat\SystemeDeJeu;
use App\Systemes\Registre;
use Illuminate\Console\Command;

/**
 * Ce qu'une fiche affiche sans pouvoir l'expliquer.
 *
 * Un joueur qui ne sait pas ce que fait une ligne de sa fiche demande au
 * MJ. Cette question-la coute un tour de table ET des tokens, pour une
 * phrase que le pack porte deja. L'infobulle est donc une mesure
 * d'economie autant que de confort.
 *
 * Le trou ne se voit pas en lisant le code : il depend de ce que le MJ a
 * ECRIT sur la fiche, et il ne se decouvre qu'en survolant chaque ligne,
 * en pleine partie, au pire moment. D'ou cette commande, qui fait le tour
 * a la place du joueur.
 *
 * Elle ne corrige rien : elle nomme. Une ligne sans notice vient le plus
 * souvent d'un nom que le MJ a approche au lieu de le copier, et c'est a
 * l'administration de trancher entre corriger la fiche et completer le
 * pack.
 */
class InfobullesManquantesCommand extends Command
{
    protected $signature = 'jdr:infobulles-manquantes
        {personnage? : Identifiant d\'un personnage ; toutes les fiches sinon}';

    protected $description = 'Liste les lignes de fiche qui n\'ont aucune infobulle';

    public function handle(Registre $registre): int
    {
        $fiches = Character::query()
            ->whereNotNull('sheet')
            ->when(
                $this->argument('personnage') !== null,
                fn ($q) => $q->whereKey($this->argument('personnage')),
            )
            ->with('campaign.ruleset')
            ->get();

        if ($fiches->isEmpty()) {
            $this->warn('Aucune fiche a verifier.');

            return self::SUCCESS;
        }

        $total = 0;

        foreach ($fiches as $personnage) {
            $ruleset = $personnage->campaign?->ruleset;

            if ($ruleset === null) {
                continue;
            }

            $systeme = $registre->pourLaPartie($personnage->campaign);
            $fiche = (array) $personnage->sheet;

            $notices = $systeme->noticesDeFiche($fiche, $ruleset->id);
            $manquantes = array_values(array_diff(
                $this->lignes($systeme, $fiche),
                array_keys($notices),
            ));

            $total += count($manquantes);

            $this->line(sprintf(
                '<fg=cyan>%s</> (#%d, %s) : %d ligne(s) sans infobulle sur %d',
                $personnage->name,
                $personnage->id,
                $ruleset->slug,
                count($manquantes),
                count($manquantes) + count($notices),
            ));

            foreach ($manquantes as $ligne) {
                $this->line('    <fg=yellow>·</> '.$ligne);
            }
        }

        if ($total === 0) {
            $this->info('Toutes les lignes affichees portent leur explication.');

            return self::SUCCESS;
        }

        // Un code de sortie non nul : la commande peut ainsi servir de
        // garde-fou dans un enchainement, sans qu'on ait a lire sa sortie.
        $this->newLine();
        $this->warn($total.' ligne(s) laissent le joueur sans reponse.');

        return self::FAILURE;
    }

    /**
     * Ce que la fiche montre et qui devrait pouvoir s'expliquer.
     *
     * On interroge le systeme de jeu plutot que de deviner : c'est lui qui
     * sait ce que sa fiche affiche, et une liste recopiee ici vieillirait
     * a la premiere ligne ajoutee a l'ecran.
     *
     * @param  array<string, mixed>  $fiche
     * @return list<string>
     */
    private function lignes(SystemeDeJeu $systeme, array $fiche): array
    {
        $lignes = [];

        foreach ((array) ($fiche['aptitudes'] ?? []) as $aptitude) {
            $nom = trim((string) (is_array($aptitude) ? ($aptitude['nom'] ?? '') : $aptitude));

            if ($nom !== '') {
                $lignes[] = $nom;
            }
        }

        foreach ((array) ($fiche['etats'] ?? []) as $etat) {
            $nom = trim((string) $etat);

            if ($nom !== '') {
                $lignes[] = $nom;
            }
        }

        foreach (['mineurs', 'prepares'] as $rangee) {
            foreach ((array) data_get($fiche, "sorts.{$rangee}", []) as $sort) {
                $nom = trim((string) $sort);

                if ($nom !== '') {
                    $lignes[] = $nom;
                }
            }
        }

        foreach ((array) ($fiche['inventaire'] ?? []) as $objet) {
            // Un objet que le MJ a lui-meme annote porte deja sa note :
            // l'infobulle existe, elle ne vient simplement pas du pack.
            if (is_array($objet) && filled($objet['note'] ?? null)) {
                continue;
            }

            $nom = trim((string) (is_array($objet) ? ($objet['nom'] ?? '') : $objet));

            if ($nom !== '') {
                $lignes[] = $nom;
            }
        }

        return array_values(array_unique($lignes));
    }
}
