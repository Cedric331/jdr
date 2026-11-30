<?php

declare(strict_types=1);

namespace App\Services\Dice;

use InvalidArgumentException;

/**
 * Lanceur de des, cote SERVEUR.
 *
 * Les regles sont explicites (section 1) : « tous les jets sont faits avec
 * un script et affiches ». L'IA ne lance donc jamais un de elle-meme, elle
 * demande un jet par l'outil `lancer_des`. Aucun resultat n'est modifie, et
 * il n'existe pas de relance.
 */
class DiceRoller
{
    /** Un seul d20 dans l'expression : les criitques s'appliquent. */
    private const DE_DE_TEST = 20;

    /**
     * @param  int|null  $difficulte  Annoncee AVANT le jet (section 1)
     */
    public function lancer(
        string $expression,
        ?int $difficulte = null,
        ?string $raison = null,
    ): RollResult {
        [$lancers, $modificateur] = $this->analyser($expression);

        $total = $modificateur;

        foreach ($lancers as &$lancer) {
            $lancer['resultats'] = [];

            for ($i = 0; $i < $lancer['nombre']; $i++) {
                $resultat = random_int(1, $lancer['des']);
                $lancer['resultats'][] = $resultat;
                $total += $resultat;
            }

            unset($lancer['nombre']);
        }
        unset($lancer);

        [$reussiteCritique, $echecCritique] = $this->critiques($lancers);

        return new RollResult(
            expression: $expression,
            lancers: array_values($lancers),
            modificateur: $modificateur,
            total: $total,
            difficulte: $difficulte,
            reussiteCritique: $reussiteCritique,
            echecCritique: $echecCritique,
            raison: $raison,
        );
    }

    /**
     * Jet d'opposition : chacun lance, le plus haut total l'emporte.
     *
     * @return array{initiateur: RollResult, adversaire: RollResult, gagnant: string}
     */
    public function opposer(
        string $expressionInitiateur,
        string $expressionAdversaire,
        ?string $raison = null,
    ): array {
        $initiateur = $this->lancer($expressionInitiateur, raison: $raison);
        $adversaire = $this->lancer($expressionAdversaire, raison: $raison);

        return [
            'initiateur' => $initiateur,
            'adversaire' => $adversaire,
            // En cas d'egalite, l'initiateur ne l'emporte pas : c'est a
            // l'adversaire que profite le statu quo.
            'gagnant' => $initiateur->total > $adversaire->total
                ? 'initiateur'
                : 'adversaire',
        ];
    }

    /**
     * Un 20 naturel est une reussite critique, un 1 naturel un echec
     * critique (section 3).
     *
     * Cela n'a de sens que sur un jet de test : un seul d20. Sur 2d20 ou sur
     * un jet de degats, « naturel » ne veut rien dire.
     *
     * @param  array<int, array{des: int, resultats: array<int, int>}>  $lancers
     * @return array{0: bool, 1: bool}
     */
    private function critiques(array $lancers): array
    {
        $d20 = array_values(array_filter(
            $lancers,
            fn (array $l) => $l['des'] === self::DE_DE_TEST,
        ));

        if (count($d20) !== 1 || count($d20[0]['resultats']) !== 1) {
            return [false, false];
        }

        $naturel = $d20[0]['resultats'][0];

        return [$naturel === 20, $naturel === 1];
    }

    /**
     * Analyse une expression du type « 1d20+5 », « 2d6 », « 1d8+1d4-2 ».
     *
     * @return array{0: array<int, array{nombre: int, des: int}>, 1: int}
     */
    private function analyser(string $expression): array
    {
        $normalisee = strtolower(str_replace(' ', '', trim($expression)));

        if ($normalisee === '') {
            throw new InvalidArgumentException('Expression de jet vide.');
        }

        if (preg_match('/^[+-]?(\d*d\d+|\d+)([+-](\d*d\d+|\d+))*$/', $normalisee) !== 1) {
            throw new InvalidArgumentException("Expression de jet invalide : {$expression}");
        }

        preg_match_all('/([+-]?)(\d*)d(\d+)|([+-]?)(\d+)(?!d)/', $normalisee, $termes, PREG_SET_ORDER);

        $lancers = [];
        $modificateur = 0;

        foreach ($termes as $terme) {
            // Terme avec des : [1] signe, [2] nombre, [3] faces.
            if (($terme[3] ?? '') !== '') {
                $nombre = $terme[2] === '' ? 1 : (int) $terme[2];
                $faces = (int) $terme[3];

                if ($nombre < 1 || $nombre > 100) {
                    throw new InvalidArgumentException('Entre 1 et 100 des par jet.');
                }

                if ($faces < 2 || $faces > 1000) {
                    throw new InvalidArgumentException("De a {$faces} faces impossible.");
                }

                if ($terme[1] === '-') {
                    throw new InvalidArgumentException('Un de ne se soustrait pas ; utilisez un modificateur.');
                }

                $lancers[] = ['nombre' => $nombre, 'des' => $faces, 'resultats' => []];

                continue;
            }

            // Modificateur simple.
            $modificateur += (int) (($terme[4] ?? '').($terme[5] ?? '0'));
        }

        if ($lancers === []) {
            throw new InvalidArgumentException("Aucun de dans l'expression : {$expression}");
        }

        return [$lancers, $modificateur];
    }
}
