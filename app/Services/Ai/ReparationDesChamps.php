<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Repare les champs d'un appel d'outil pollues par la syntaxe du modele.
 *
 * Observe en production sur une creation de fiche : le modele a ecrit la
 * valeur de `resume`, puis a continue DANS LA MEME chaine JSON avec
 * `</resume> <parameter name="traits">...`, sa syntaxe interne d'appel
 * d'outil. Le joueur lisait ces balises au milieu de sa propre fiche, et le
 * champ `traits` restait vide alors que son texte etait la.
 *
 * On ne jette rien : la coupe rend au champ son texte, et ce qui suit est
 * rendu aux champs que le modele nommait lui-meme, s'ils sont vides. Le
 * declencheur est etroit, la balise fermante du champ LUI-MEME ou une
 * balise `parameter`, deux choses qu'aucun texte legitime ne porte : le
 * prompt interdit au MJ toute marque de mise en forme.
 */
final class ReparationDesChamps
{
    private function __construct() {}

    /**
     * @param  array<string|int, mixed>  $entree
     * @return array<string|int, mixed>
     */
    public static function reparer(array $entree): array
    {
        foreach ($entree as $cle => $valeur) {
            if (is_array($valeur)) {
                $entree[$cle] = self::reparer($valeur);

                continue;
            }

            if (is_string($valeur) && is_string($cle)) {
                $entree = self::reparerChamp($entree, $cle, $valeur);
            }
        }

        return $entree;
    }

    /**
     * Retire d'un texte les balises d'outil qui n'auraient jamais du y
     * paraitre. Pour un texte deja ecrit en base, c'est la seule reparation
     * possible : les champs d'origine n'existent plus autour de lui.
     */
    public static function nettoyer(string $texte): string
    {
        $texte = (string) preg_replace('/<\/?parameter[^>]*>/iu', '', $texte);
        $texte = (string) preg_replace('/<\/[a-z0-9_]+>/iu', '', $texte);

        return trim((string) preg_replace('/[ \t]{2,}/u', ' ', $texte));
    }

    /**
     * @param  array<string|int, mixed>  $entree
     * @return array<string|int, mixed>
     */
    private static function reparerChamp(array $entree, string $cle, string $valeur): array
    {
        $motif = '/<\/'.preg_quote($cle, '/').'>|<parameter\s+name=/iu';

        if (preg_match($motif, $valeur, $coupe, PREG_OFFSET_CAPTURE) !== 1) {
            return $entree;
        }

        // Offsets en OCTETS des deux cotes : PREG_OFFSET_CAPTURE compte
        // ainsi, donc la coupe passe par substr, jamais mb_substr.
        $position = (int) $coupe[0][1];

        $entree[$cle] = self::nettoyer(substr($valeur, 0, $position));

        preg_match_all(
            '/<parameter\s+name=["\']?([a-z0-9_]+)["\']?>(.*?)(?=<parameter\s+name=|$)/isu',
            substr($valeur, $position),
            $segments,
            PREG_SET_ORDER,
        );

        foreach ($segments as $segment) {
            $texte = self::nettoyer($segment[2]);

            // Un champ deja rempli garde sa valeur : lui, le modele l'a
            // transmis par le bon chemin, et le debris n'est qu'une redite.
            if ($texte === '' || trim((string) ($entree[$segment[1]] ?? '')) !== '') {
                continue;
            }

            $entree[$segment[1]] = $texte;
        }

        return $entree;
    }
}
