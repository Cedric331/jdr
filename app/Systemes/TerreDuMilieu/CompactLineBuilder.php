<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Services\Rules\SheetSchema;

/**
 * Construit la ligne d'etat d'un personnage.
 *
 * Cette ligne est injectee a CHAQUE tour, dans le dernier bloc du prompt,
 * donc jamais mise en cache : elle est payee plein tarif, multipliee par le
 * nombre de personnages presents. Elle doit rester courte.
 *
 * Les regles en imposent le contenu (section 1, « ligne de suivi ») :
 * PV, XP, argent, et les consommables qui comptent.
 */
class CompactLineBuilder
{
    /** Au-dela, on tronque : une ligne d'etat n'est pas un inventaire. */
    private const LONGUEUR_MAX = 180;

    /**
     * Consommables dignes d'etre suivis a chaque tour. Le reste se demande
     * avec `consulter_fiche`.
     */
    private const CONSOMMABLES = ['flèches', 'fleches', 'rations', 'torches'];

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function construire(string $nom, array $fiche): string
    {
        $morceaux = [];

        $pvActuels = (int) data_get($fiche, 'pv.actuels', 0);
        $pvMax = (int) data_get($fiche, 'pv.max', 0);
        $morceaux[] = "PV {$pvActuels}/{$pvMax}";

        $morceaux[] = 'XP '.(int) data_get($fiche, 'xp', 0);
        $morceaux[] = (int) data_get($fiche, 'argent_pa', 0).' pa';

        foreach ($this->consommables($fiche) as $libelle) {
            $morceaux[] = $libelle;
        }

        // Une blessure grave vaut -3 a tous les jets : le MJ doit l'avoir
        // sous les yeux sans avoir a demander la fiche.
        if ($pvMax > 0 && $pvActuels <= (int) floor($pvMax / 4)) {
            $morceaux[] = 'blessé';
        }

        // La surcharge vaut le meme -3 (section 7). Un mot, et seulement
        // quand elle survient : afficher « 4/13 emplacements » a chaque tour
        // couterait pour une information dont le MJ n'a rien a faire tant
        // que le sac n'est pas plein.
        if (SheetSchema::charge($fiche)['surcharge']) {
            $morceaux[] = 'surchargé';
        }

        foreach ((array) data_get($fiche, 'etats', []) as $etat) {
            $morceaux[] = (string) $etat;
        }

        $ligne = $nom.' : '.implode(' · ', $morceaux);

        return mb_strlen($ligne) > self::LONGUEUR_MAX
            ? mb_substr($ligne, 0, self::LONGUEUR_MAX - 1).'…'
            : $ligne;
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @return array<int, string>
     */
    private function consommables(array $fiche): array
    {
        $trouves = [];

        foreach ((array) data_get($fiche, 'inventaire', []) as $objet) {
            if (! is_array($objet) || ! isset($objet['quantite'])) {
                continue;
            }

            $nom = mb_strtolower((string) ($objet['nom'] ?? ''));

            foreach (self::CONSOMMABLES as $suivi) {
                if (str_contains($nom, $suivi)) {
                    $trouves[] = ($objet['nom'] ?? $suivi).' '.(int) $objet['quantite'];

                    break;
                }
            }
        }

        return $trouves;
    }
}
