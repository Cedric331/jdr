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
     * Les selections : garder les plus hauts, les plus bas, ou en retirer.
     *
     * `2d20kh1` est l'avantage de D&D, `2d20kl1` le desavantage, `4d6dl1`
     * le tirage de caracteristiques. L'avantage est exactement le calcul
     * qu'on ne doit pas laisser au MJ : il porte sur deux des, il s'applique
     * plusieurs fois par round, et une erreur y est invisible.
     */
    private const SELECTIONS = ['kh', 'kl', 'dh', 'dl'];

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
            $jets = [];

            for ($i = 0; $i < $lancer['nombre']; $i++) {
                $jets[] = random_int(1, $lancer['des']);
            }

            [$lancer['resultats'], $retires] = $this->selectionner($jets, $lancer);

            // Les des ECARTES sont conservés et affiches. Les faire
            // disparaitre rendrait le jet invérifiable, alors que les regles
            // imposent de montrer le de : un « 14 » sorti de 4d6 ne se
            // verifie pas sans voir les quatre des.
            if ($retires !== []) {
                $lancer['retires'] = $retires;
            }

            $total += array_sum($lancer['resultats']);

            // `nombre` a servi a lancer, `garder` et `combien` a choisir :
            // aucun des trois n'a sa place dans le resultat affiche.
            foreach (['nombre', 'garder', 'combien'] as $interne) {
                unset($lancer[$interne]);
            }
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
     * Les des gardes, et ceux qu'on ecarte.
     *
     * @param  array<int, int>  $jets
     * @param  array{garder?: string, combien?: int}  $lancer
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private function selectionner(array $jets, array $lancer): array
    {
        $mode = $lancer['garder'] ?? null;

        if ($mode === null) {
            return [$jets, []];
        }

        $combien = (int) ($lancer['combien'] ?? 1);

        // `dl2` retire les deux plus bas, donc GARDE tout sauf eux : les
        // deux familles se ramenent l'une a l'autre.
        $gardes = in_array($mode, ['kh', 'kl'], true)
            ? $combien
            : max(0, count($jets) - $combien);

        // On trie des COPIES indexees : il faut rendre les des dans l'ordre
        // ou ils sont sortis, pas dans l'ordre du tri. Un joueur qui compte
        // ses des sur l'ecran doit retrouver les siens.
        $ordre = $jets;
        arsort($ordre);

        if (in_array($mode, ['kl', 'dh'], true)) {
            $ordre = array_reverse($ordre, preserve_keys: true);
        }

        $indicesGardes = array_slice(array_keys($ordre), 0, $gardes);

        $retenus = [];
        $ecartes = [];

        foreach ($jets as $i => $jet) {
            in_array($i, $indicesGardes, true)
                ? $retenus[] = $jet
                : $ecartes[] = $jet;
        }

        return [$retenus, $ecartes];
    }

    /**
     * Un 20 naturel est une reussite critique, un 1 naturel un echec
     * critique (section 3).
     *
     * Cela n'a de sens que sur un jet de test : un seul d20 RETENU. Avec
     * avantage (`2d20kh1`), c'est le de garde qui decide, et c'est bien un
     * critique : rien ne serait plus faux que de refuser un 20 naturel parce
     * qu'il a ete obtenu avec avantage.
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

        // Un seul GARDE : avec avantage, deux des sont lances mais un seul
        // compte, et c'est lui qui decide du critique.
        if (count($d20) !== 1 || count($d20[0]['resultats']) !== 1) {
            return [false, false];
        }

        $naturel = $d20[0]['resultats'][0];

        return [$naturel === 20, $naturel === 1];
    }

    /**
     * Le suffixe de selection d'un terme : `kh1`, `kl1`, `dl1`...
     *
     * @return array{garder?: string, combien?: int}
     */
    private function sel(string $suffixe, int $nombre): array
    {
        if ($suffixe === '') {
            return [];
        }

        $mode = substr($suffixe, 0, 2);
        $combien = substr($suffixe, 2) === '' ? 1 : (int) substr($suffixe, 2);

        if ($combien < 1 || $combien >= $nombre) {
            throw new InvalidArgumentException(
                "Selection impossible : {$suffixe} sur {$nombre} des."
            );
        }

        return ['garder' => $mode, 'combien' => $combien];
    }

    /**
     * Analyse une expression du type « 1d20+5 », « 2d6 », « 1d8+1d4-2 »,
     * « 2d20kh1 » (avantage) ou « 4d6dl1 » (caracteristiques).
     *
     * @return array{0: array<int, array{nombre: int, des: int}>, 1: int}
     */
    private function analyser(string $expression): array
    {
        $normalisee = strtolower(str_replace(' ', '', trim($expression)));

        if ($normalisee === '') {
            throw new InvalidArgumentException('Expression de jet vide.');
        }

        $selection = '(?:'.implode('|', self::SELECTIONS).')\d*';

        if (preg_match('/^[+-]?(\d*d\d+(?:'.$selection.')?|\d+)([+-](\d*d\d+(?:'.$selection.')?|\d+))*$/', $normalisee) !== 1) {
            throw new InvalidArgumentException("Expression de jet invalide : {$expression}");
        }

        preg_match_all(
            '/([+-]?)(\d*)d(\d+)('.$selection.')?|([+-]?)(\d+)(?![d\d])/',
            $normalisee,
            $termes,
            PREG_SET_ORDER,
        );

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

                $lancers[] = [
                    'nombre' => $nombre,
                    'des' => $faces,
                    'resultats' => [],
                    ...$this->sel($terme[4] ?? '', $nombre),
                ];

                continue;
            }

            // Modificateur simple.
            $modificateur += (int) (($terme[5] ?? '').($terme[6] ?? '0'));
        }

        if ($lancers === []) {
            throw new InvalidArgumentException("Aucun de dans l'expression : {$expression}");
        }

        return [$lancers, $modificateur];
    }
}
