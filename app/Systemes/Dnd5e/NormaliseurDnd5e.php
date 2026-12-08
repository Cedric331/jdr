<?php

declare(strict_types=1);

namespace App\Systemes\Dnd5e;

/**
 * Ce que le serveur impose a une fiche de D&D.
 *
 * Rien de ce que rend l'IA n'est ecrit tel quel. Elle habille et repartit ;
 * elle ne tire pas, ne fixe pas les points de vie, ne calcule aucun
 * modificateur. Chaque correction est rendue a part pour etre journalisee :
 * une fiche redressee en silence cache un prompt qui derive.
 */
class NormaliseurDnd5e
{
    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    public function normaliser(array $fiche, array $tirage, array $reponses): array
    {
        $corrections = [];

        $fiche['niveau'] = max(1, min(FicheDnd5e::NIVEAU_MAX, (int) ($fiche['niveau'] ?? 1)));

        // La race et la classe REPONDUES par le joueur s'imposent a ce que
        // rend l'IA. Sans cela, un joueur qui demande un nain recevrait les
        // bonus d'un humain parce que le MJ a interprete autrement, et les
        // chiffres de sa fiche ne seraient pas ceux de son choix.
        foreach (['race', 'classe'] as $champ) {
            $voulu = trim((string) ($reponses[$champ] ?? ''));

            if ($voulu !== '' && mb_strtolower(trim((string) ($fiche[$champ] ?? ''))) !== mb_strtolower($voulu)) {
                $corrections[] = ucfirst($champ)." remis sur la reponse du joueur : {$voulu}.";
                $fiche[$champ] = $voulu;
            }
        }

        // Le de de vie et les sauvegardes appartiennent a la CLASSE, pas au
        // gout du MJ : des que la classe de la fiche se resout, la table du
        // document s'impose. C'est ce qui rend la classe deleguable : meme
        // choisie par le MJ, ses chiffres restent ceux des regles.
        $connue = FicheDnd5e::classe((string) ($fiche['classe'] ?? ''));

        if ($connue !== null) {
            if ((int) ($fiche['de_de_vie'] ?? 0) !== $connue['de']) {
                $corrections[] = 'De de vie remis sur celui de la classe : d'.$connue['de'].'.';
                $fiche['de_de_vie'] = $connue['de'];
            }

            $rendues = array_map(
                static fn (mixed $s): string => mb_strtolower(trim((string) $s)),
                (array) data_get($fiche, 'maitrises.sauvegardes', []),
            );
            sort($rendues);
            $attendues = $connue['sauvegardes'];
            sort($attendues);

            if ($rendues !== $attendues) {
                $corrections[] = 'Sauvegardes remises sur celles de la classe : '
                    .implode(', ', $connue['sauvegardes']).'.';
                data_set($fiche, 'maitrises.sauvegardes', $connue['sauvegardes']);
            }
        }

        $fiche['caracteristiques'] = $this->caracteristiques($fiche, $tirage, $reponses, $corrections);
        $deduit = FicheDnd5e::deduit($fiche);

        $fiche = $this->pointsDeVie($fiche, $deduit, $corrections);
        $fiche = $this->classeDArmure($fiche, $deduit, $corrections);
        $fiche = $this->maitrises($fiche, $corrections);
        $fiche = $this->magie($fiche, $corrections);

        $fiche['etats'] = $this->etats($fiche, $corrections);
        $fiche['epuisement'] = max(0, min(
            FicheDnd5e::EPUISEMENT_MAX,
            (int) ($fiche['epuisement'] ?? 0),
        ));

        // La concentration ne se porte pas sur rien : un champ a moitie
        // rempli ferait croire au MJ qu'un sort tient encore.
        $sortConcentre = trim((string) data_get($fiche, 'concentration.sort', ''));
        $fiche['concentration'] = $sortConcentre === ''
            ? null
            : ['sort' => $sortConcentre];

        $fiche['xp'] = max(0, (int) ($fiche['xp'] ?? 0));
        $fiche['argent_po'] = max(0, (int) ($fiche['argent_po'] ?? 0));
        // Le nom d'un objet vit sous `nom`, quoi que le modele ait ecrit :
        // sous une autre cle, l'objet est muet au survol, invisible de la
        // garde et absent du compte de charge (banc du 8 decembre 2026).
        $fiche['inventaire'] = FicheDnd5e::redresserLesObjets(
            (array) ($fiche['inventaire'] ?? []),
        );
        $fiche['langues'] = array_values(array_unique(array_filter(
            array_map(static fn (mixed $l): string => trim((string) $l), (array) ($fiche['langues'] ?? [])),
            static fn (string $l): bool => $l !== '',
        )));
        $fiche['aptitudes'] = array_values(array_filter(
            (array) ($fiche['aptitudes'] ?? []),
            static fn (mixed $a): bool => is_array($a) && trim((string) ($a['nom'] ?? '')) !== '',
        ));

        $fiche = $this->imposerLesChoixDuJoueur($fiche, $reponses, $corrections);

        return [$fiche, $corrections];
    }

    /**
     * Les choix de creation du JOUEUR s'imposent a ce que rend l'IA.
     *
     * Les regles disent « Choisissez » au joueur : ses competences et ses
     * choix d'aptitudes de niveau 1 (ennemi jure, terrain, style, ancetre)
     * sont a lui. Laisser l'IA les reinterpreter reviendrait a ce qu'un
     * joueur choisisse Perception et recoive Dressage, sans aucun moyen de
     * s'en apercevoir avant la premiere seance.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $reponses
     * @param  array<int, string>  $corrections
     * @return array<string, mixed>
     */
    private function imposerLesChoixDuJoueur(array $fiche, array $reponses, array &$corrections): array
    {
        $choisies = array_values(array_filter(array_map(
            static fn (mixed $c): string => FicheDnd5e::normaliserLeNom(trim((string) $c)),
            (array) ($reponses['competences'] ?? []),
        ), static fn (string $c): bool => isset(FicheDnd5e::COMPETENCES[$c])));

        if ($choisies !== []) {
            $rendues = array_map(
                static fn (mixed $c): string => FicheDnd5e::normaliserLeNom(trim((string) $c)),
                (array) data_get($fiche, 'maitrises.competences', []),
            );

            // L'historique ajoute ses propres maitrises : on impose celles
            // de la classe sans perdre celles que le MJ a posees en plus.
            $completes = array_values(array_unique([...$choisies, ...$rendues]));

            if (array_diff($choisies, $rendues) !== []) {
                $corrections[] = 'Competences remises sur le choix du joueur.';
            }

            data_set($fiche, 'maitrises.competences', $completes);
        }

        // Le choix se pose dans la NOTE de l'aptitude concernee, celle que
        // la fiche affiche a cote du nom. Aptitude absente : on la cree,
        // avec son adresse du pack, plutot que de perdre le choix.
        $portes = [
            'ennemi_jure' => ['Ennemi juré', 'Ennemi juré (1 ennemi)', 'Aptitude de classe/favored-enemy-1-type'],
            'terrain' => ['Explorateur-né', 'Explorateur-né (1 type d\'environnement)', 'Aptitude de classe/natural-explorer-1-terrain-type'],
            'style_de_combat' => ['Style de combat', 'Style de combat', 'Aptitude de classe/fighter-fighting-style'],
            // L'ancetre vit dans la sous-classe Lignee draconique : c'est
            // elle qui porte le paragraphe, l'aptitude n'a pas d'entree.
            'ancetre_draconique' => ['Ancêtre draconique', 'Ancêtre draconique', 'Sous-classe/draconic'],
        ];

        foreach ($portes as $champ => [$prefixe, $nomComplet, $source]) {
            $valeur = trim((string) ($reponses[$champ] ?? ''));

            if ($valeur === '') {
                continue;
            }

            $posee = false;

            foreach ((array) ($fiche['aptitudes'] ?? []) as $i => $aptitude) {
                if (is_array($aptitude) && str_starts_with(
                    FicheDnd5e::normaliserLeNom((string) ($aptitude['nom'] ?? '')),
                    FicheDnd5e::normaliserLeNom($prefixe),
                )) {
                    if (trim((string) ($aptitude['note'] ?? '')) !== $valeur) {
                        $fiche['aptitudes'][$i]['note'] = $valeur;
                        $corrections[] = "{$prefixe} remis sur le choix du joueur : {$valeur}.";
                    }

                    $posee = true;

                    break;
                }
            }

            if (! $posee) {
                $fiche['aptitudes'][] = ['nom' => $nomComplet, 'source' => $source, 'note' => $valeur];
                $corrections[] = "{$prefixe} ajoute avec le choix du joueur : {$valeur}.";
            }
        }

        $fiche['aptitudes'] = array_values((array) ($fiche['aptitudes'] ?? []));

        // La langue supplementaire de la race est un choix du joueur, comme
        // les competences : si la fiche rendue ne la porte pas, le serveur
        // l'ajoute. Validee contre la liste du pack avant l'envoi, elle n'a
        // rien a reverifier ici.
        $langue = trim((string) ($reponses['langue_supplementaire'] ?? ''));

        if ($langue !== '') {
            $langues = (array) ($fiche['langues'] ?? []);
            $connues = array_map(
                static fn (mixed $l): string => mb_strtolower(trim((string) $l)),
                $langues,
            );

            if (! in_array(mb_strtolower($langue), $connues, true)) {
                $langues[] = $langue;
                $corrections[] = "Langue supplementaire remise sur le choix du joueur : {$langue}.";
            }

            $fiche['langues'] = array_values($langues);
        }

        return $fiche;
    }

    /**
     * Impose le capital tire, puis ajoute le bonus de race.
     *
     * Le tirage est un CAPITAL, la somme des six jets (decision du
     * 5 decembre 2026). Si le joueur a place ses points lui-meme, sa
     * repartition fait foi, comme sa race : elle a ete validee aux bornes
     * et au capital avant l'envoi. Sinon l'IA place, mais le total et les
     * bornes restent au serveur : un personnage ne gagne pas trois points
     * parce que le MJ a ete genereux. Et le bonus de race est ajoute ICI,
     * pas par elle : il vient du tirage, que le serveur a fige.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @param  array<int, string>  $corrections
     * @return array<string, int>
     */
    private function caracteristiques(array $fiche, array $tirage, array $reponses, array &$corrections): array
    {
        $capital = array_sum(array_map('intval', (array) data_get($tirage, 'valeurs', [])));

        $proposee = [];

        foreach (FicheDnd5e::CARACTERISTIQUES as $carac) {
            $proposee[$carac] = (int) data_get($fiche, "caracteristiques.{$carac}", 0);
        }

        $placees = array_map('intval', (array) ($reponses['repartition'] ?? []));

        if ($placees !== []) {
            $imposee = [];

            foreach (FicheDnd5e::CARACTERISTIQUES as $carac) {
                $imposee[$carac] = $placees[$carac] ?? CreationDnd5e::REPARTITION_MIN;
            }

            if ($proposee !== $imposee) {
                $corrections[] = 'Caracteristiques remises sur la repartition du joueur.';
            }

            $proposee = $imposee;
        } else {
            $proposee = $this->ramenerAuCapital($proposee, $capital, $corrections);
        }

        // Race repondue : son bonus a ete fige dans le tirage, avec les des.
        // Race DELEGUEE : le bonus suit la race que le MJ a choisie sur la
        // fiche, sans quoi un nain du MJ n'aurait pas ses +2 en Constitution.
        $bonusRace = trim((string) ($reponses['race'] ?? '')) === ''
            ? FicheDnd5e::bonusDeRace(
                (string) ($fiche['race'] ?? ''),
                (string) ($fiche['sous_race'] ?? ''),
            )
            : (array) data_get($tirage, 'bonus_race', []);

        foreach ($bonusRace as $carac => $bonus) {
            if (isset($proposee[$carac])) {
                $proposee[$carac] += (int) $bonus;
            }
        }

        foreach ($proposee as $carac => $valeur) {
            $proposee[$carac] = max(
                FicheDnd5e::MIN_CARAC,
                min(FicheDnd5e::MAX_CARAC_CREATION, $valeur),
            );
        }

        // Remis dans l'ordre du document : une fiche se lit toujours FOR,
        // DEX, CON, INT, SAG, CHA.
        $ordonnees = [];

        foreach (FicheDnd5e::CARACTERISTIQUES as $carac) {
            $ordonnees[$carac] = $proposee[$carac] ?? 10;
        }

        return $ordonnees;
    }

    /**
     * Ramene une repartition de l'IA aux bornes et au capital exact.
     *
     * L'ecart se rend ou se reprend point par point, en commencant par les
     * caracteristiques les plus dotees : c'est la que l'IA a mis ses
     * priorites quand il manque, et c'est la que loge l'exces quand il
     * deborde. Son classement est ainsi conserve, ses nombres non.
     *
     * @param  array<string, int>  $proposee
     * @param  array<int, string>  $corrections
     * @return array<string, int>
     */
    private function ramenerAuCapital(array $proposee, int $capital, array &$corrections): array
    {
        $avant = $proposee;

        foreach ($proposee as $carac => $valeur) {
            $proposee[$carac] = max(
                CreationDnd5e::REPARTITION_MIN,
                min(CreationDnd5e::REPARTITION_MAX, $valeur),
            );
        }

        $ecart = $capital - array_sum($proposee);

        while ($ecart !== 0) {
            $bouge = false;

            $ordre = $proposee;
            arsort($ordre);

            foreach (array_keys($ordre) as $carac) {
                if ($ecart > 0 && $proposee[$carac] < CreationDnd5e::REPARTITION_MAX) {
                    $proposee[$carac]++;
                    $ecart--;
                    $bouge = true;
                } elseif ($ecart < 0 && $proposee[$carac] > CreationDnd5e::REPARTITION_MIN) {
                    $proposee[$carac]--;
                    $ecart++;
                    $bouge = true;
                }

                if ($ecart === 0) {
                    break;
                }
            }

            // Capital hors de portee des bornes : impossible avec 6 fois
            // 4d6, mais une boucle sans garde-fou reste une boucle.
            if (! $bouge) {
                break;
            }
        }

        if ($proposee !== $avant) {
            $corrections[] = "Repartition ramenee au capital de {$capital} points.";
        }

        return $proposee;
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $deduit
     * @param  array<int, string>  $corrections
     * @return array<string, mixed>
     */
    private function pointsDeVie(array $fiche, array $deduit, array &$corrections): array
    {
        $face = (int) ($fiche['de_de_vie'] ?? 8);

        if (! in_array($face, [6, 8, 10, 12], true)) {
            $corrections[] = "De de vie impossible (d{$face}), ramene a d8.";
            $face = 8;
        }

        $niveau = (int) $fiche['niveau'];
        $modCon = (int) data_get($deduit, 'modificateurs.constitution', 0);

        // Niveau 1 : le MAXIMUM du de, plus le modificateur de Constitution.
        // Au-dela, la moyenne arrondie au superieur par niveau. Le serveur
        // compte, le MJ n'a pas a retenir un total d'un tour sur l'autre.
        $pvMax = $face + $modCon
            + ($niveau - 1) * (intdiv($face, 2) + 1 + $modCon);

        // Un personnage a toujours au moins 1 PV par niveau : une
        // Constitution desastreuse ne le tue pas a la creation.
        $pvMax = max($niveau, $pvMax);

        $actuels = array_key_exists('actuels', (array) ($fiche['pv'] ?? []))
            ? (int) data_get($fiche, 'pv.actuels')
            : $pvMax;

        $fiche['pv'] = [
            'actuels' => max(0, min($pvMax, $actuels)),
            'max' => $pvMax,
            // Les PV temporaires absorbent en premier, ne se cumulent pas
            // et ne se soignent pas : ils vivent a part.
            'temporaires' => max(0, (int) data_get($fiche, 'pv.temporaires', 0)),
        ];

        $fiche['de_de_vie'] = $face;

        $restants = array_key_exists('restants', (array) ($fiche['des_de_vie'] ?? []))
            ? (int) data_get($fiche, 'des_de_vie.restants')
            : $niveau;

        $fiche['des_de_vie'] = [
            'face' => $face,
            'total' => $niveau,
            'restants' => max(0, min($niveau, $restants)),
        ];

        return $fiche;
    }

    /**
     * La classe d'armure.
     *
     * Calculee quand la fiche dit ce que le personnage PORTE, et seulement
     * alors : sans armure connue, on garde ce que le MJ a declare, borne.
     * Une CA inventee par le serveur serait pire qu'une CA declaree.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<string, mixed>  $deduit
     * @param  array<int, string>  $corrections
     * @return array<string, mixed>
     */
    private function classeDArmure(array $fiche, array $deduit, array &$corrections): array
    {
        $modDex = (int) data_get($deduit, 'modificateurs.dexterite', 0);
        $armure = (array) ($fiche['armure'] ?? []);
        $bouclier = (bool) ($armure['bouclier'] ?? false);

        if (($armure['base'] ?? null) !== null) {
            $base = (int) $armure['base'];

            // `dex_max` absent veut dire « pas de plafond » : c'est le cas
            // d'une armure legere ou de l'absence d'armure.
            $dex = array_key_exists('dex_max', $armure)
                ? min($modDex, (int) $armure['dex_max'])
                : $modDex;

            $calculee = $base + $dex + ($bouclier ? 2 : 0);

            if ((int) ($fiche['ca'] ?? 0) !== $calculee && isset($fiche['ca'])) {
                $corrections[] = "Classe d'armure recalculee : {$calculee}.";
            }

            $fiche['ca'] = $calculee;

            return $fiche;
        }

        // Sans armure connue : 10 + Dexterite, plus le bouclier. C'est la
        // regle par defaut, et elle vaut mieux qu'un nombre venu de nulle
        // part.
        $declaree = (int) ($fiche['ca'] ?? 0);
        $fiche['ca'] = $declaree > 0
            ? max(1, min(30, $declaree))
            : 10 + $modDex + ($bouclier ? 2 : 0);

        return $fiche;
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<int, string>  $corrections
     * @return array<string, mixed>
     */
    private function maitrises(array $fiche, array &$corrections): array
    {
        $nettoyer = static fn (mixed $liste): array => array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $v): string => mb_strtolower(trim((string) $v)),
                (array) $liste,
            ),
            static fn (string $v): bool => $v !== '',
        )));

        $sauvegardes = array_values(array_intersect(
            $nettoyer(data_get($fiche, 'maitrises.sauvegardes', [])),
            FicheDnd5e::CARACTERISTIQUES,
        ));

        $competences = $nettoyer(data_get($fiche, 'maitrises.competences', []));
        $inconnues = array_diff($competences, array_keys(FicheDnd5e::COMPETENCES));

        if ($inconnues !== []) {
            // Une competence inventee ne serait calculee par personne : le
            // joueur verrait un nom sur sa fiche et aucun bonus au jet.
            $corrections[] = 'Competences inconnues retirees : '.implode(', ', $inconnues).'.';
            $competences = array_values(array_diff($competences, $inconnues));
        }

        // L'expertise ne porte que sur une competence DEJA maitrisee.
        $expertises = array_values(array_intersect(
            $nettoyer(data_get($fiche, 'maitrises.expertises', [])),
            $competences,
        ));

        $fiche['maitrises'] = [
            'sauvegardes' => $sauvegardes,
            'competences' => $competences,
            'expertises' => $expertises,
            'armes' => $nettoyer(data_get($fiche, 'maitrises.armes', [])),
            'armures' => $nettoyer(data_get($fiche, 'maitrises.armures', [])),
            'outils' => $nettoyer(data_get($fiche, 'maitrises.outils', [])),
        ];

        return $fiche;
    }

    /**
     * La magie : emplacements, degre de difficulte et bonus d'attaque.
     *
     * Le DD et le bonus d'attaque se CALCULENT (8 + maitrise + mod, et
     * maitrise + mod). Les laisser au MJ, c'est deux nombres a retenir d'un
     * tour sur l'autre et a renvoyer, payes en tokens de sortie.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<int, string>  $corrections
     * @return array<string, mixed>
     */
    private function magie(array $fiche, array &$corrections): array
    {
        $sorts = (array) ($fiche['sorts'] ?? []);
        $carac = mb_strtolower(trim((string) ($sorts['caracteristique'] ?? '')));

        if ($carac === '' || ! in_array($carac, FicheDnd5e::CARACTERISTIQUES, true)) {
            // Pas un lanceur de sorts, ou une caracteristique impossible :
            // la rubrique disparait plutot que de rester a moitie remplie.
            if ($carac !== '') {
                $corrections[] = "Caracteristique de magie inconnue : {$carac}.";
            }

            $fiche['sorts'] = null;

            return $fiche;
        }

        $deduit = FicheDnd5e::deduit($fiche);
        $mod = (int) data_get($deduit, "modificateurs.{$carac}", 0);
        $maitrise = (int) $deduit['bonus_maitrise'];

        $emplacements = [];

        foreach ((array) ($sorts['emplacements'] ?? []) as $rang => $valeur) {
            $rang = (int) $rang;

            if ($rang < 1 || $rang > FicheDnd5e::RANGS_DE_SORTS) {
                continue;
            }

            // Deux formes acceptees : « 2 » a la creation, quand seul le
            // maximum existe, et « {max, restants} » en cours de partie,
            // quand des emplacements ont ete depenses.
            $max = max(0, (int) (is_array($valeur) ? ($valeur['max'] ?? 0) : $valeur));
            $restants = is_array($valeur) ? (int) ($valeur['restants'] ?? $max) : $max;

            $emplacements[$rang] = [
                'max' => $max,
                'restants' => max(0, min($max, $restants)),
            ];
        }

        ksort($emplacements);

        $prepares = array_values(array_filter(
            array_map(static fn (mixed $s): string => trim((string) $s), (array) ($sorts['prepares'] ?? [])),
            static fn (string $s): bool => $s !== '',
        ));

        // L'incantation appartient a la table de progression de la classe,
        // pas au gout du MJ : un rodeur de niveau 1 n'a ni emplacement ni
        // sort prepare, quoi qu'en dise la fiche rendue (constate en vraie
        // partie le 8 decembre 2026). Le refus l'a deja dit au MJ ; ce
        // filet s'applique s'il n'a pas corrige, parce qu'une regle qui
        // depend de la vigilance du modele n'est pas une regle. Les tours
        // de magie (`mineurs`) restent : un trait racial peut en donner.
        $debut = FicheDnd5e::debutDIncantation((string) ($fiche['classe'] ?? ''));
        $niveau = max(1, (int) ($fiche['niveau'] ?? 1));

        if (isset(FicheDnd5e::CLASSES[FicheDnd5e::normaliserLeNom((string) ($fiche['classe'] ?? ''))])
            && ($debut === null || $niveau < $debut)
            && ($emplacements !== [] || $prepares !== [])) {
            $corrections[] = $debut === null
                ? 'Emplacements et sorts prepares retires : la classe ne lance pas de sorts.'
                : "Emplacements et sorts prepares retires : l'incantation de la classe "
                    ."commence au niveau {$debut}.";
            $emplacements = [];
            $prepares = [];
        }

        $fiche['sorts'] = [
            'caracteristique' => $carac,
            'dd_sauvegarde' => 8 + $maitrise + $mod,
            'bonus_attaque' => $maitrise + $mod,
            'mineurs' => array_values(array_filter(
                array_map(static fn (mixed $s): string => trim((string) $s), (array) ($sorts['mineurs'] ?? [])),
                static fn (string $s): bool => $s !== '',
            )),
            'prepares' => $prepares,
            'emplacements' => $emplacements,
        ];

        return $fiche;
    }

    /**
     * @param  array<string, mixed>  $fiche
     * @param  array<int, string>  $corrections
     * @return array<int, string>
     */
    private function etats(array $fiche, array &$corrections): array
    {
        $proposes = array_values(array_unique(array_filter(
            array_map(
                static fn (mixed $e): string => mb_strtolower(trim((string) $e)),
                (array) ($fiche['etats'] ?? []),
            ),
            static fn (string $e): bool => $e !== '',
        )));

        $connus = array_values(array_intersect($proposes, FicheDnd5e::ETATS));
        $inventes = array_diff($proposes, FicheDnd5e::ETATS);

        if ($inventes !== []) {
            // Un etat invente ne serait applique par personne : ni le MJ au
            // tour suivant, ni la ligne d'etat, ni l'encart de combat.
            $corrections[] = 'Etats inconnus retires : '.implode(', ', $inventes).'.';
        }

        return $connus;
    }
}
