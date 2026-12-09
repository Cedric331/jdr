<?php

declare(strict_types=1);

namespace App\Systemes\Dnd5e;

use App\Enums\CharacterStatus;

/**
 * Ce que D&D ajoute a un tour de table, et ce que le serveur en fait.
 *
 * La ligne du projet s'applique ici sans changement : le MJ raconte, le
 * serveur compte. Il declare qu'un sort de rang 2 est lance, le serveur
 * decremente l'emplacement ; il declare un repos long, le serveur rend les
 * PV, les emplacements et la moitie des des de vie. Lui laisser ces totaux
 * l'obligerait a les retenir d'un tour sur l'autre et a les renvoyer, ce qui
 * se paie en tokens de SORTIE, les plus chers, pour une arithmetique qu'il
 * fait mal.
 *
 * LA DIFFERENCE QUI COMPTE, et qu'il ne faut pas transposer de l'autre jeu :
 * en Terre du Milieu, 0 PV TUE. En D&D, 0 PV rend INCONSCIENT, et la mort
 * vient de trois jets de sauvegarde rates, ou d'un coup assez fort pour
 * depasser le maximum de points de vie. Appliquer ici la regle de Tolkien
 * tuerait un personnage sur deux a son premier combat.
 */
class TourDnd5e
{
    /** Trois echecs, et c'est fini. */
    public const ECHECS_MORTELS = 3;

    /** Trois succes, et le personnage est stabilise. */
    public const SUCCES_STABILISANTS = 3;

    /**
     * Les champs que ce jeu ajoute a `cloturer_tour`.
     *
     * Sans cout : les definitions d'outils sont le premier bloc du prefixe
     * mis en cache, relu et jamais reecrit.
     *
     * @return array<string, mixed>
     */
    public function champsDeCloture(): array
    {
        return [
            'argent_po' => [
                'type' => 'integer',
                'description' => 'Nouveau total en pieces d\'or.',
            ],
            'pv_temporaires' => [
                'type' => 'integer',
                'description' => 'Nouveaux PV temporaires. Ils absorbent les degats '
                    .'en premier, NE SE CUMULENT PAS (on garde le plus eleve) et ne '
                    .'se soignent pas.',
            ],
            'etats' => [
                'type' => 'array',
                'description' => 'La liste COMPLETE des etats en cours apres ce tour. '
                    .'Valeurs acceptees : '.implode(', ', FicheDnd5e::ETATS).'. '
                    .'Un etat absent de cette liste est leve.',
                'items' => ['type' => 'string'],
            ],
            'epuisement' => [
                'type' => 'integer',
                'description' => 'Niveau d\'epuisement, de 0 a 6. A 6, le personnage '
                    .'meurt.',
            ],
            'jets_de_mort' => [
                'type' => 'object',
                'description' => 'Sauvegardes contre la mort, a 0 PV. Declare le NOMBRE '
                    .'total de succes et d\'echecs ; le serveur decide de la mort a '
                    .'trois echecs et de la stabilisation a trois succes. Un 1 naturel '
                    .'compte pour deux echecs, un 20 naturel rend 1 PV.',
                'properties' => [
                    'succes' => ['type' => 'integer'],
                    'echecs' => ['type' => 'integer'],
                ],
            ],
            'concentration' => [
                'type' => 'string',
                'description' => 'Le sort sur lequel le personnage se concentre. Chaine '
                    .'VIDE pour rompre la concentration. Un seul sort a la fois, et '
                    .'elle se perd sur des degats si la sauvegarde de Constitution '
                    .'echoue.',
            ],
            'emplacements_depenses' => [
                'type' => 'object',
                'description' => 'Emplacements de sorts consommes ce tour, par rang : '
                    .'{ "2": 1 }. Le serveur tient le compte restant : ne le renvoie '
                    .'jamais toi-meme.',
            ],
            'emplacements_rendus' => [
                'type' => 'object',
                'description' => 'Emplacements de sorts RECUPERES ce tour hors repos '
                    .'long, par rang : { "1": 1 }. C\'est ce qu\'il faut pour la '
                    .'Restauration arcanique du magicien, et pour toute aptitude qui '
                    .'rend un emplacement. Le serveur borne au maximum de la fiche.',
            ],
            'repos' => [
                'type' => 'string',
                'enum' => ['court', 'long'],
                'description' => 'Un repos COURT rend les des de vie depenses (declare '
                    .'`des_de_vie_depenses`) ; un repos LONG rend tous les PV, tous les '
                    .'emplacements, la moitie des des de vie, et retire un niveau '
                    .'d\'epuisement. Le serveur applique tout cela.',
            ],
            'des_de_vie_depenses' => [
                'type' => 'integer',
                'description' => 'Des de vie depenses pendant un repos court. Les PV '
                    .'regagnes sont declares dans `pv`.',
            ],
            'niveau' => [
                'type' => 'integer',
                'description' => 'Nouveau niveau, aux grandes etapes de l\'histoire. '
                    .'Un seul niveau a la fois : la progression se fait par paliers que '
                    .'TU decides, il n\'y a pas d\'experience a compter. Le serveur '
                    .'recalcule les points de vie, le bonus de maitrise et les des de '
                    .'vie.',
            ],
            'aptitudes_ajoutees' => [
                'type' => 'array',
                'description' => 'Aptitudes acquises a ce niveau. Donne leur NOM et leur '
                    .'adresse, pas leur texte.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'nom' => ['type' => 'string'],
                        'source' => ['type' => 'string'],
                    ],
                    'required' => ['nom'],
                ],
            ],
            'sorts_prepares' => [
                'type' => 'array',
                'description' => 'La liste COMPLETE des sorts prepares apres ce tour, '
                    .'si elle change. Noms EXACTS du pack, jamais inventes : un sort '
                    .'hors pack n\'a pas d\'infobulle, le joueur ne saura jamais ce '
                    .'qu\'il fait. Si le sort voulu n\'y est pas, prends-en un du '
                    .'pack a l\'effet proche, et decris son effet dans ta narration.',
                'items' => ['type' => 'string'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    public function appliquer(array $fiche, array $declare): array
    {
        $correctif = [];
        $refus = [];

        // L'ordre compte : la montee de niveau d'abord, parce qu'elle change
        // les points de vie maximum et le bonus de maitrise dont tout le
        // reste depend ; le repos ensuite, qui rend ce que le niveau vient
        // de fixer.
        $fiche = $this->monterDeNiveau($fiche, $declare, $correctif, $refus);
        $fiche = $this->reposer($fiche, $declare, $correctif, $refus);

        $this->argent($fiche, $declare, $correctif, $refus);
        $this->pointsDeVieTemporaires($fiche, $declare, $correctif);
        $this->etats($fiche, $declare, $correctif, $refus);
        $this->epuisement($fiche, $declare, $correctif, $refus);
        $this->jetsDeMort($fiche, $declare, $correctif, $refus);
        $this->concentration($fiche, $declare, $correctif);
        $this->emplacements($fiche, $declare, $correctif, $refus);
        $this->sortsPrepares($fiche, $declare, $correctif);
        $this->aptitudes($fiche, $declare, $correctif);

        return [$correctif, $refus];
    }

    /**
     * Le destin que la fiche impose, quoi qu'ait declare le MJ.
     *
     * Trois chemins vers la mort en D&D, et aucun ne depend de la vigilance
     * du MJ : trois sauvegardes ratees, six niveaux d'epuisement, ou des
     * points de vie negatifs au-dela du maximum. Zero point de vie, en
     * revanche, ne tue PAS : il rend inconscient.
     *
     * @param  array<string, mixed>  $fiche
     */
    public function destinImpose(array $fiche, CharacterStatus $declare): ?CharacterStatus
    {
        if ((int) data_get($fiche, 'jets_de_mort.echecs', 0) >= self::ECHECS_MORTELS) {
            return CharacterStatus::Mort;
        }

        if ((int) data_get($fiche, 'epuisement', 0) >= FicheDnd5e::EPUISEMENT_MAX) {
            return CharacterStatus::Mort;
        }

        return null;
    }

    /**
     * La ligne d'etat, injectee a CHAQUE tour et jamais mise en cache.
     *
     * Elle est payee plein tarif, multipliee par le nombre de personnages :
     * elle ne porte que ce que le MJ doit avoir sous les yeux sans le
     * demander, et tout ce qui est vide n'y apparait pas.
     *
     * @param  array<string, mixed>  $fiche
     */
    public function ligneDEtat(string $nom, array $fiche): string
    {
        $morceaux = [];

        $actuels = (int) data_get($fiche, 'pv.actuels', 0);
        $max = (int) data_get($fiche, 'pv.max', 0);
        $temporaires = (int) data_get($fiche, 'pv.temporaires', 0);

        $morceaux[] = "PV {$actuels}/{$max}".($temporaires > 0 ? " +{$temporaires}" : '');
        $morceaux[] = 'CA '.(int) data_get($fiche, 'ca', 10);

        // A 0 PV, c'est le compte des sauvegardes qui decide de tout : il
        // passe avant le reste.
        if ($actuels === 0) {
            $echecs = (int) data_get($fiche, 'jets_de_mort.echecs', 0);
            $succes = (int) data_get($fiche, 'jets_de_mort.succes', 0);
            $morceaux[] = "mourant {$succes}✓/{$echecs}✗";
        }

        $emplacements = $this->emplacementsLisibles($fiche);

        if ($emplacements !== null) {
            $morceaux[] = $emplacements;
        }

        $concentration = trim((string) data_get($fiche, 'concentration.sort', ''));

        if ($concentration !== '') {
            $morceaux[] = "concentre sur {$concentration}";
        }

        $epuisement = (int) data_get($fiche, 'epuisement', 0);

        if ($epuisement > 0) {
            $morceaux[] = "epuisement {$epuisement}";
        }

        foreach ((array) data_get($fiche, 'etats', []) as $etat) {
            $morceaux[] = (string) $etat;
        }

        $restants = (int) data_get($fiche, 'des_de_vie.restants', 0);
        $total = (int) data_get($fiche, 'des_de_vie.total', 0);

        // Les des de vie ne comptent qu'au repos court : on ne les montre
        // que lorsqu'il en manque, c'est-a-dire quand ils sont en jeu.
        if ($total > 0 && $restants < $total) {
            $morceaux[] = "des de vie {$restants}/{$total}";
        }

        return $nom.' : '.implode(' · ', $morceaux);
    }

    /*
    |---------------------------------------------------------------------
    | Ce que le serveur compte a la place du MJ
    |---------------------------------------------------------------------
    */

    /**
     * La montee de niveau, aux paliers que le MJ decide.
     *
     * Decision actee : pas d'experience comptee. Le MJ fait monter la table
     * aux grandes etapes de l'histoire ; le serveur recalcule les points de
     * vie, le bonus de maitrise et les des de vie, qui en decoulent tous.
     *
     * Un seul niveau a la fois : un saut de trois niveaux est presque
     * toujours une erreur de frappe, et le laisser passer doublerait les
     * points de vie d'une table sans que personne l'ait voulu.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     * @param  array<int, string>  $refus
     * @return array<string, mixed>
     */
    private function monterDeNiveau(array $fiche, array $declare, array &$correctif, array &$refus): array
    {
        if (! array_key_exists('niveau', $declare)) {
            return $fiche;
        }

        $actuel = max(1, (int) data_get($fiche, 'niveau', 1));
        $voulu = (int) $declare['niveau'];

        if ($voulu === $actuel) {
            return $fiche;
        }

        if ($voulu < $actuel) {
            $refus[] = "Un personnage ne redescend pas de niveau ({$actuel} vers {$voulu}).";

            return $fiche;
        }

        if ($voulu > $actuel + 1) {
            $refus[] = "Montee de plus d'un niveau refusee ({$actuel} vers {$voulu}).";

            return $fiche;
        }

        if ($voulu > FicheDnd5e::NIVEAU_MAX) {
            $refus[] = 'Le niveau '.FicheDnd5e::NIVEAU_MAX.' est le dernier.';

            return $fiche;
        }

        $fiche['niveau'] = $voulu;
        $correctif['niveau'] = $voulu;

        // Les points de vie gagnes : la moyenne du de arrondie au
        // superieur, plus le modificateur de Constitution. Le MJ pourrait
        // les lancer, mais il faudrait alors qu'il retienne le total.
        $face = (int) data_get($fiche, 'des_de_vie.face', 8);
        $modCon = FicheDnd5e::modificateur((int) data_get($fiche, 'caracteristiques.constitution', 10));
        $gagnes = max(1, intdiv($face, 2) + 1 + $modCon);

        $maxAvant = (int) data_get($fiche, 'pv.max', 0);

        $correctif['pv'] = [
            // Les PV actuels montent d'autant : on ne soigne pas en montant
            // de niveau, mais on ne blesse pas non plus.
            'actuels' => (int) data_get($fiche, 'pv.actuels', 0) + $gagnes,
            'max' => $maxAvant + $gagnes,
            'temporaires' => (int) data_get($fiche, 'pv.temporaires', 0),
        ];

        $correctif['des_de_vie'] = [
            'face' => $face,
            'total' => $voulu,
            // Le de gagne est disponible tout de suite.
            'restants' => min($voulu, (int) data_get($fiche, 'des_de_vie.restants', 0) + 1),
        ];

        $fiche['pv'] = $correctif['pv'];
        $fiche['des_de_vie'] = $correctif['des_de_vie'];

        return $fiche;
    }

    /**
     * Le repos, court ou long.
     *
     * C'est le calcul le plus mecanique du jeu, et celui que le MJ oublie
     * le plus volontiers : rendre les emplacements de sorts et la moitie
     * des des de vie, au niveau pres, n'a aucun interet narratif.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     * @param  array<int, string>  $refus
     * @return array<string, mixed>
     */
    private function reposer(array $fiche, array $declare, array &$correctif, array &$refus): array
    {
        $repos = mb_strtolower(trim((string) ($declare['repos'] ?? '')));

        if ($repos === '') {
            return $fiche;
        }

        if (! in_array($repos, ['court', 'long'], true)) {
            $refus[] = "Repos inconnu : {$repos} (court ou long).";

            return $fiche;
        }

        $total = max(1, (int) data_get($fiche, 'des_de_vie.total', 1));
        $restants = (int) data_get($fiche, 'des_de_vie.restants', $total);

        if ($repos === 'court') {
            // Un repos court ne rend RIEN tout seul : il permet de depenser
            // des des de vie. Les PV regagnes sont declares a part.
            $depenses = max(0, (int) ($declare['des_de_vie_depenses'] ?? 0));

            if ($depenses > $restants) {
                $refus[] = "Des de vie depenses ({$depenses}) alors qu'il en reste {$restants}.";
                $depenses = $restants;
            }

            if ($depenses > 0) {
                $correctif['des_de_vie'] = [
                    'face' => (int) data_get($fiche, 'des_de_vie.face', 8),
                    'total' => $total,
                    'restants' => $restants - $depenses,
                ];
                $fiche['des_de_vie'] = $correctif['des_de_vie'];
            }

            return $fiche;
        }

        // Repos LONG : tous les PV, tous les emplacements, la moitie des
        // des de vie (au moins un), et un niveau d'epuisement en moins.
        $max = (int) data_get($fiche, 'pv.max', 0);

        $correctif['pv'] = [
            'actuels' => $max,
            'max' => $max,
            // Les PV temporaires ne survivent pas a un repos long.
            'temporaires' => 0,
        ];

        $correctif['des_de_vie'] = [
            'face' => (int) data_get($fiche, 'des_de_vie.face', 8),
            'total' => $total,
            'restants' => min($total, $restants + max(1, intdiv($total, 2))),
        ];

        $emplacements = (array) data_get($fiche, 'sorts.emplacements', []);

        if ($emplacements !== []) {
            foreach ($emplacements as $rang => $etat) {
                $emplacements[$rang]['restants'] = (int) ($etat['max'] ?? 0);
            }

            $correctif['sorts.emplacements'] = $emplacements;
            data_set($fiche, 'sorts.emplacements', $emplacements);
        }

        $epuisement = (int) data_get($fiche, 'epuisement', 0);

        if ($epuisement > 0) {
            $correctif['epuisement'] = $epuisement - 1;
            $fiche['epuisement'] = $correctif['epuisement'];
        }

        // Un mourant qui se repose n'est plus mourant : le compte des
        // sauvegardes repart a zero, sinon un echec d'il y a trois seances
        // tuerait au prochain coup recu.
        $correctif['jets_de_mort'] = ['succes' => 0, 'echecs' => 0];

        $fiche['pv'] = $correctif['pv'];
        $fiche['des_de_vie'] = $correctif['des_de_vie'];

        return $fiche;
    }

    /**
     * Les emplacements de sorts depenses.
     *
     * Le MJ declare CE QU'IL DEPENSE, le serveur tient le reste. Lui faire
     * renvoyer le compte restant l'obligerait a le retenir, et un oubli
     * rendrait des emplacements deja consommes.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     * @param  array<int, string>  $refus
     */
    private function emplacements(array $fiche, array $declare, array &$correctif, array &$refus): void
    {
        $depenses = (array) ($declare['emplacements_depenses'] ?? []);
        $rendus = (array) ($declare['emplacements_rendus'] ?? []);

        if ($depenses === [] && $rendus === []) {
            return;
        }

        $emplacements = (array) data_get($fiche, 'sorts.emplacements', []);

        if ($emplacements === []) {
            $refus[] = 'Emplacements depenses par un personnage qui n\'en a aucun.';

            return;
        }

        // Si un repos long vient d'etre applique, c'est l'etat REPOSE qu'il
        // faut decrementer : sans cela, on depenserait sur l'ancien compte.
        if (isset($correctif['sorts.emplacements'])) {
            $emplacements = $correctif['sorts.emplacements'];
        }

        $change = false;

        foreach ($depenses as $rang => $nombre) {
            $rang = (int) $rang;
            $nombre = max(0, (int) $nombre);

            if ($nombre === 0) {
                continue;
            }

            if (! isset($emplacements[$rang])) {
                $refus[] = "Aucun emplacement de rang {$rang} sur cette fiche.";

                continue;
            }

            $restants = (int) ($emplacements[$rang]['restants'] ?? 0);

            if ($nombre > $restants) {
                $refus[] = "Rang {$rang} : {$nombre} emplacements depenses, "
                    ."{$restants} disponible(s).";
                $nombre = $restants;
            }

            if ($nombre > 0) {
                $emplacements[$rang]['restants'] = $restants - $nombre;
                $change = true;
            }
        }

        // Ce qui est RENDU hors repos long : la Restauration arcanique du
        // magicien en premier lieu, des le niveau 1. Elle manquait, et le
        // MJ n'avait aucun moyen de rendre l'emplacement qu'il venait
        // d'accorder dans sa narration : il annonçait la fiche corrigee,
        // elle restait a zero, et la table ne pouvait que le croire.
        foreach ($rendus as $rang => $nombre) {
            $rang = (int) $rang;
            $nombre = max(0, (int) $nombre);

            if ($nombre === 0) {
                continue;
            }

            if (! isset($emplacements[$rang])) {
                $refus[] = "Aucun emplacement de rang {$rang} sur cette fiche.";

                continue;
            }

            $max = (int) ($emplacements[$rang]['max'] ?? 0);
            $restants = (int) ($emplacements[$rang]['restants'] ?? 0);

            // Borne au maximum de la fiche : un rendu genereux ne doit pas
            // donner plus d'emplacements que le personnage n'en possede.
            $nouveau = min($max, $restants + $nombre);

            if ($nouveau !== $restants) {
                $emplacements[$rang]['restants'] = $nouveau;
                $change = true;
            }
        }

        if ($change) {
            $correctif['sorts.emplacements'] = $emplacements;
        }
    }

    /**
     * Les sauvegardes contre la mort.
     *
     * Le MJ declare le compte, le serveur en tire les consequences : trois
     * echecs tuent, trois succes stabilisent. Ces deux seuils ne dependent
     * pas de sa vigilance, exactement comme la mort a 0 PV en Terre du
     * Milieu.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     * @param  array<int, string>  $refus
     */
    private function jetsDeMort(array $fiche, array $declare, array &$correctif, array &$refus): void
    {
        // Des PV retrouves effacent le compte : on ne meurt pas d'un echec
        // date d'avant la potion de soins.
        //
        // Les PV viennent de `$declare` et non du correctif : c'est le
        // MOTEUR qui les applique, pas ce systeme, et il le fait apres.
        $pvApres = array_key_exists('pv', $declare)
            ? (int) $declare['pv']
            : (int) data_get($correctif, 'pv.actuels', data_get($fiche, 'pv.actuels', 0));

        if ($pvApres > 0 && (array) data_get($fiche, 'jets_de_mort', []) !== []) {
            $correctif['jets_de_mort'] = ['succes' => 0, 'echecs' => 0];

            return;
        }

        if (! isset($declare['jets_de_mort']) || ! is_array($declare['jets_de_mort'])) {
            return;
        }

        $succes = max(0, (int) ($declare['jets_de_mort']['succes'] ?? 0));
        $echecs = max(0, (int) ($declare['jets_de_mort']['echecs'] ?? 0));

        if ($succes > self::SUCCES_STABILISANTS || $echecs > self::ECHECS_MORTELS + 1) {
            $refus[] = "Compte de sauvegardes impossible ({$succes} succes, {$echecs} echecs).";
        }

        $correctif['jets_de_mort'] = [
            'succes' => min(self::SUCCES_STABILISANTS, $succes),
            'echecs' => min(self::ECHECS_MORTELS, $echecs),
        ];
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     * @param  array<int, string>  $refus
     */
    private function argent(array $fiche, array $declare, array &$correctif, array &$refus): void
    {
        if (! array_key_exists('argent_po', $declare)) {
            return;
        }

        $voulu = (int) $declare['argent_po'];

        if ($voulu < 0) {
            $refus[] = "argent_po negatif ({$voulu}).";

            return;
        }

        $correctif['argent_po'] = $voulu;
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     */
    private function pointsDeVieTemporaires(array $fiche, array $declare, array &$correctif): void
    {
        if (! array_key_exists('pv_temporaires', $declare)) {
            return;
        }

        $pv = (array) data_get($correctif, 'pv', data_get($fiche, 'pv', []));
        $pv['temporaires'] = max(0, (int) $declare['pv_temporaires']);

        $correctif['pv'] = $pv;
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     * @param  array<int, string>  $refus
     */
    private function etats(array $fiche, array $declare, array &$correctif, array &$refus): void
    {
        if (! isset($declare['etats']) || ! is_array($declare['etats'])) {
            return;
        }

        $proposes = array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $e): string => mb_strtolower(trim((string) $e)),
                $declare['etats'],
            ),
            static fn (string $e): bool => $e !== '',
        )));

        $inventes = array_diff($proposes, FicheDnd5e::ETATS);

        if ($inventes !== []) {
            // Un etat invente ne serait applique par personne : ni la ligne
            // d'etat, ni l'encart de combat, ni le MJ au tour suivant.
            $refus[] = 'Etats inconnus : '.implode(', ', $inventes).'.';
        }

        $correctif['etats'] = array_values(array_intersect($proposes, FicheDnd5e::ETATS));
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     * @param  array<int, string>  $refus
     */
    private function epuisement(array $fiche, array $declare, array &$correctif, array &$refus): void
    {
        if (! array_key_exists('epuisement', $declare)) {
            return;
        }

        $voulu = (int) $declare['epuisement'];

        if ($voulu < 0 || $voulu > FicheDnd5e::EPUISEMENT_MAX) {
            $refus[] = "Niveau d'epuisement hors bornes ({$voulu}, de 0 a "
                .FicheDnd5e::EPUISEMENT_MAX.').';
        }

        $correctif['epuisement'] = max(0, min(FicheDnd5e::EPUISEMENT_MAX, $voulu));
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     */
    private function concentration(array $fiche, array $declare, array &$correctif): void
    {
        if (! array_key_exists('concentration', $declare)) {
            return;
        }

        $sort = trim((string) $declare['concentration']);

        // Un seul sort a la fois : poser le nouveau rompt l'ancien, et la
        // chaine vide rompt tout court.
        $correctif['concentration'] = $sort === '' ? null : ['sort' => $sort];
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     */
    private function sortsPrepares(array $fiche, array $declare, array &$correctif): void
    {
        if (! isset($declare['sorts_prepares']) || ! is_array($declare['sorts_prepares'])) {
            return;
        }

        $correctif['sorts.prepares'] = array_values(array_filter(
            array_map(static fn (mixed $s): string => trim((string) $s), $declare['sorts_prepares']),
            static fn (string $s): bool => $s !== '',
        ));
    }

    /**
     * Les aptitudes s'AJOUTENT, elles ne remplacent pas : le MJ n'a pas a
     * relister celles que le personnage avait deja, et un oubli les
     * effacerait.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $declare
     * @param  array<string, mixed>  $correctif
     */
    private function aptitudes(array $fiche, array $declare, array &$correctif): void
    {
        if (! isset($declare['aptitudes_ajoutees']) || ! is_array($declare['aptitudes_ajoutees'])) {
            return;
        }

        $existantes = (array) data_get($fiche, 'aptitudes', []);
        $connues = array_map(
            static fn (mixed $a): string => mb_strtolower(trim((string) (is_array($a) ? ($a['nom'] ?? '') : $a))),
            $existantes,
        );

        $change = false;

        foreach ($declare['aptitudes_ajoutees'] as $aptitude) {
            $nom = trim((string) (is_array($aptitude) ? ($aptitude['nom'] ?? '') : $aptitude));

            if ($nom === '' || in_array(mb_strtolower($nom), $connues, true)) {
                continue;
            }

            $existantes[] = [
                'nom' => $nom,
                'source' => is_array($aptitude) ? trim((string) ($aptitude['source'] ?? '')) : '',
            ];
            $connues[] = mb_strtolower($nom);
            $change = true;
        }

        if ($change) {
            $correctif['aptitudes'] = array_values($existantes);
        }
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    private function emplacementsLisibles(array $fiche): ?string
    {
        $parRang = [];

        foreach ((array) data_get($fiche, 'sorts.emplacements', []) as $rang => $etat) {
            $max = (int) ($etat['max'] ?? 0);

            if ($max > 0) {
                $parRang[] = $rang.':'.(int) ($etat['restants'] ?? 0).'/'.$max;
            }
        }

        return $parRang === [] ? null : 'empl. '.implode(' ', $parRang);
    }
}
