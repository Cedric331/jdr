<?php

declare(strict_types=1);

namespace App\Systemes\Dnd5e;

/**
 * La fiche de personnage de D&D 5e : ce qui s'y trouve, et ce qui s'en
 * deduit.
 *
 * LA FRONTIERE, parce qu'elle a demande une decision et qu'elle gouverne
 * tout le reste de la phase C.
 *
 * Ce qui vit ICI est la GRAMMAIRE du jeu : la formule du modificateur, le
 * bonus de maitrise par niveau, les paliers d'experience, les quinze etats,
 * la caracteristique de chaque competence. Ces tables ne sont pas du
 * contenu : elles ne changent pas d'une edition du SRD a l'autre, elles
 * tiennent en quelques lignes, et surtout le serveur doit pouvoir valider
 * une fiche sans aller lire la base a chaque PV applique.
 *
 * Ce qui vit EN BASE est le CONTENU : les sorts, les monstres, les
 * aptitudes de classe, les tables de progression. Il est versionne, une
 * partie l'epingle, et le MJ le consulte par outil.
 *
 * Entre les deux, une regle : ce qui est propre a UNE classe ou a UNE race
 * est recopie dans la fiche au moment ou le personnage l'acquiert. La fiche
 * porte alors sa propre table d'emplacements et ses propres aptitudes, et
 * le serveur n'a plus besoin de les relire. C'est aussi ce qui fait qu'une
 * partie epinglee ne voit pas sa classe changer sous elle.
 */
class FicheDnd5e
{
    /** Les six, dans l'ordre ou le document les presente. */
    public const CARACTERISTIQUES = [
        'force', 'dexterite', 'constitution',
        'intelligence', 'sagesse', 'charisme',
    ];

    /**
     * Les noms affiches, accentues, tels que le document les ecrit.
     *
     * Les CLES sont sans accent : elles servent d'identifiants, entrent
     * dans des comparaisons et doivent rester stables. Les libelles sont a
     * part, et verifies contre le pack par le meme test que les tables :
     * un « Athletisme » sans accent sur une fiche de jeu francaise se
     * remarque tout de suite.
     *
     * @var array<string, string>
     */
    public const LIBELLES = [
        'force' => 'Force',
        'dexterite' => 'Dextérité',
        'constitution' => 'Constitution',
        'intelligence' => 'Intelligence',
        'sagesse' => 'Sagesse',
        'charisme' => 'Charisme',

        'acrobaties' => 'Acrobaties',
        'arcanes' => 'Arcanes',
        'athletisme' => 'Athlétisme',
        'discretion' => 'Discrétion',
        'dressage' => 'Dressage',
        'escamotage' => 'Escamotage',
        'histoire' => 'Histoire',
        'intimidation' => 'Intimidation',
        'intuition' => 'Intuition',
        'investigation' => 'Investigation',
        'medecine' => 'Médecine',
        'nature' => 'Nature',
        'perception' => 'Perception',
        'persuasion' => 'Persuasion',
        'religion' => 'Religion',
        'representation' => 'Représentation',
        'survie' => 'Survie',
        'tromperie' => 'Tromperie',
    ];

    /** Abreviations employees partout dans le document. */
    public const ABREVIATIONS = [
        'force' => 'FOR', 'dexterite' => 'DEX', 'constitution' => 'CON',
        'intelligence' => 'INT', 'sagesse' => 'SAG', 'charisme' => 'CHA',
    ];

    public const MIN_CARAC = 1;

    public const MAX_CARAC = 30;

    /** Plafond a la CREATION : les 20+ viennent de la magie et des dons. */
    public const MAX_CARAC_CREATION = 20;

    /**
     * Les dix-huit competences et la caracteristique dont elles dependent.
     *
     * Cette table est ce qui permet au serveur de calculer un modificateur
     * de competence : le MJ n'a pas a se souvenir que Discretion depend de
     * la Dexterite et Intimidation du Charisme.
     */
    public const COMPETENCES = [
        'acrobaties' => 'dexterite',
        'arcanes' => 'intelligence',
        'athletisme' => 'force',
        'discretion' => 'dexterite',
        'dressage' => 'sagesse',
        'escamotage' => 'dexterite',
        'histoire' => 'intelligence',
        'intimidation' => 'charisme',
        'intuition' => 'sagesse',
        'investigation' => 'intelligence',
        'medecine' => 'sagesse',
        'nature' => 'intelligence',
        'perception' => 'sagesse',
        'persuasion' => 'charisme',
        'religion' => 'intelligence',
        'representation' => 'charisme',
        'survie' => 'sagesse',
        'tromperie' => 'charisme',
    ];

    /**
     * Les quinze etats du document.
     *
     * Leur EFFET n'est pas ici : il est en base, consultable par
     * `consulter_entree`. Ce qui est ici, c'est la liste fermee, parce
     * qu'un etat invente par le MJ ne serait applique par personne.
     */
    public const ETATS = [
        'a-terre', 'agrippe', 'assourdi', 'aveugle', 'charme', 'effraye',
        'empoisonne', 'entrave', 'etourdi', 'inconscient', 'invisible',
        'neutralise', 'paralyse', 'petrifie', 'epuisement',
    ];

    /** L'epuisement se compte en niveaux, de 1 a 6 ; a 6, la mort. */
    public const EPUISEMENT_MAX = 6;

    /**
     * Le bonus de maitrise par niveau.
     *
     * Il entre dans les jets d'attaque, les sauvegardes et les competences
     * maitrisees : c'est le calcul le plus frequent du jeu, et celui qu'il
     * serait le plus couteux de laisser au MJ.
     */
    public const BONUS_DE_MAITRISE = [
        1 => 2, 2 => 2, 3 => 2, 4 => 2,
        5 => 3, 6 => 3, 7 => 3, 8 => 3,
        9 => 4, 10 => 4, 11 => 4, 12 => 4,
        13 => 5, 14 => 5, 15 => 5, 16 => 5,
        17 => 6, 18 => 6, 19 => 6, 20 => 6,
    ];

    public const NIVEAU_MAX = 20;

    /**
     * Les paliers d'experience.
     *
     * La table est gardee alors que la progression se fait AUX PALIERS,
     * decides par le MJ : elle sert a l'affichage et au glossaire, et un
     * joueur qui voit « niveau 4 » doit pouvoir situer ou il en est.
     */
    public const PALIERS_XP = [
        1 => 0, 2 => 300, 3 => 900, 4 => 2700, 5 => 6500,
        6 => 14000, 7 => 23000, 8 => 34000, 9 => 48000, 10 => 64000,
        11 => 85000, 12 => 100000, 13 => 120000, 14 => 140000, 15 => 165000,
        16 => 195000, 17 => 225000, 18 => 265000, 19 => 305000, 20 => 355000,
    ];

    /** Les neuf rangs de sorts. */
    public const RANGS_DE_SORTS = 9;

    /**
     * Les neuf races du SRD, et le bonus que chacune donne.
     *
     * Cette table est RECOPIEE du pack, et c'est assume : le serveur doit
     * pouvoir composer une fiche sans aller lire la base pour chaque point
     * de caracteristique. Mais une copie qui derive est un mensonge, alors
     * un test lit `08_donnees_json/fr-FR/5e-SRD-Races.json` et verifie
     * chaque ligne. Si le pack change, le test echoue : c'est la meme
     * discipline que les citations du glossaire de la Terre du Milieu.
     *
     * Les sous-races ajoutent leur bonus a celui de leur race.
     */
    public const RACES = [
        'nain' => ['cle' => 'dwarf', 'bonus' => ['constitution' => 2]],
        'elfe' => ['cle' => 'elf', 'bonus' => ['dexterite' => 2]],
        'halfelin' => ['cle' => 'halfling', 'bonus' => ['dexterite' => 2]],
        'humain' => ['cle' => 'human', 'bonus' => [
            'force' => 1, 'dexterite' => 1, 'constitution' => 1,
            'intelligence' => 1, 'sagesse' => 1, 'charisme' => 1,
        ]],
        'drakeide' => ['cle' => 'dragonborn', 'bonus' => ['force' => 2, 'charisme' => 1]],
        'gnome' => ['cle' => 'gnome', 'bonus' => ['intelligence' => 2]],
        'demi-elfe' => ['cle' => 'half-elf', 'bonus' => ['charisme' => 2]],
        'demi-orc' => ['cle' => 'half-orc', 'bonus' => ['force' => 2, 'constitution' => 1]],
        'tieffelin' => ['cle' => 'tiefling', 'bonus' => ['intelligence' => 1, 'charisme' => 2]],
    ];

    /** Les sous-races du SRD, et le bonus qu'elles AJOUTENT. */
    public const SOUS_RACES = [
        'nain des collines' => ['cle' => 'hill-dwarf', 'race' => 'nain', 'bonus' => ['sagesse' => 1]],
        'haut-elfe' => ['cle' => 'high-elf', 'race' => 'elfe', 'bonus' => ['intelligence' => 1]],
        'pied-leger' => ['cle' => 'lightfoot-halfling', 'race' => 'halfelin', 'bonus' => ['charisme' => 1]],
        'gnome des roches' => ['cle' => 'rock-gnome', 'race' => 'gnome', 'bonus' => ['constitution' => 1]],
    ];

    /**
     * Les douze classes, leur de de vie et leurs deux sauvegardes.
     *
     * Verifiees par le meme test que les races. Le reste d'une classe (ses
     * aptitudes, sa table d'emplacements) reste EN BASE : c'est du contenu,
     * il est versionne, et une partie epinglee ne doit pas le voir changer.
     */
    public const CLASSES = [
        'barbare' => ['cle' => 'barbarian', 'de' => 12, 'sauvegardes' => ['force', 'constitution']],
        'barde' => ['cle' => 'bard', 'de' => 8, 'sauvegardes' => ['dexterite', 'charisme']],
        'clerc' => ['cle' => 'cleric', 'de' => 8, 'sauvegardes' => ['sagesse', 'charisme']],
        'druide' => ['cle' => 'druid', 'de' => 8, 'sauvegardes' => ['intelligence', 'sagesse']],
        'guerrier' => ['cle' => 'fighter', 'de' => 10, 'sauvegardes' => ['force', 'constitution']],
        'moine' => ['cle' => 'monk', 'de' => 8, 'sauvegardes' => ['force', 'dexterite']],
        'paladin' => ['cle' => 'paladin', 'de' => 10, 'sauvegardes' => ['sagesse', 'charisme']],
        'rodeur' => ['cle' => 'ranger', 'de' => 10, 'sauvegardes' => ['force', 'dexterite']],
        'roublard' => ['cle' => 'rogue', 'de' => 8, 'sauvegardes' => ['dexterite', 'intelligence']],
        'ensorceleur' => ['cle' => 'sorcerer', 'de' => 6, 'sauvegardes' => ['constitution', 'charisme']],
        'occultiste' => ['cle' => 'warlock', 'de' => 8, 'sauvegardes' => ['sagesse', 'charisme']],
        'magicien' => ['cle' => 'wizard', 'de' => 6, 'sauvegardes' => ['intelligence', 'sagesse']],
    ];

    /**
     * Le niveau ou chaque classe GAGNE l'incantation.
     *
     * C'est `spellcasting.level` du pack (5e-SRD-Classes.json), verifie par
     * le meme test de fidelite que les races. Une classe absente ne lance
     * JAMAIS de sorts. Constate sur une fiche reelle le 8 decembre 2026 :
     * un rodeur de niveau 1 rendu avec deux emplacements et deux sorts
     * prepares, quand le document ne lui donne rien avant le niveau 2. Le
     * tour de magie d'un trait racial (« Sort mineur » du haut-elfe) reste
     * legitime, lui : il ne passe ni par un emplacement ni par un sort
     * prepare.
     */
    public const INCANTATION = [
        'barde' => 1,
        'clerc' => 1,
        'druide' => 1,
        'ensorceleur' => 1,
        'magicien' => 1,
        'occultiste' => 1,
        'paladin' => 2,
        'rodeur' => 2,
    ];

    /**
     * Le niveau ou cette classe commence a lancer des sorts, nul si jamais.
     */
    public static function debutDIncantation(string $classe): ?int
    {
        return self::INCANTATION[self::normaliserLeNom($classe)] ?? null;
    }

    /** Les neuf alignements, pour que le joueur choisisse sans deviner. */
    public const ALIGNEMENTS = [
        'Loyal Bon', 'Neutre Bon', 'Chaotique Bon',
        'Loyal Neutre', 'Neutre', 'Chaotique Neutre',
        'Loyal Mauvais', 'Neutre Mauvais', 'Chaotique Mauvais',
    ];

    /**
     * Redresse les objets d'inventaire dont la cle du nom a derive.
     *
     * Le schema exige `nom`, et le serveur ne s'en remet pas a la
     * vigilance du modele : au banc du 8 decembre 2026, Haiku a rendu huit
     * objets sous la cle `objet`, et tout ce qui lit l'inventaire (survol,
     * garde des acquisitions, charge, livre) devenait muet sans que rien
     * n'echoue. Les synonymes connus sont ramenes a `nom` ; une chaine nue
     * reste une chaine, elle est toleree partout.
     *
     * @param  array<int, mixed>  $inventaire
     * @return array<int, mixed>
     */
    public static function redresserLesObjets(array $inventaire): array
    {
        return array_values(array_map(static function (mixed $objet): mixed {
            if (! is_array($objet) || trim((string) ($objet['nom'] ?? '')) !== '') {
                return $objet;
            }

            foreach (['objet', 'name', 'item', 'titre', 'intitule'] as $synonyme) {
                if (trim((string) ($objet[$synonyme] ?? '')) !== '') {
                    $objet['nom'] = trim((string) $objet[$synonyme]);
                    unset($objet[$synonyme]);

                    break;
                }
            }

            return $objet;
        }, $inventaire));
    }

    /**
     * Le nom normalise d'une race ou d'une classe repondue librement.
     *
     * Le joueur repond ce qu'il veut : « Nain », « nain », « NAIN ». On
     * rapproche sans accent et sans casse, parce qu'un refus sur une
     * majuscule serait incomprehensible.
     */
    public static function normaliserLeNom(string $brut): string
    {
        $sans = iconv('UTF-8', 'ASCII//TRANSLIT', mb_strtolower(trim($brut)));

        return trim(preg_replace('/[^a-z -]/', '', $sans ?: '') ?? '');
    }

    /**
     * Le bonus total d'une race, sous-race comprise.
     *
     * @return array<string, int>
     */
    public static function bonusDeRace(string $race, string $sousRace = ''): array
    {
        $bonus = self::RACES[self::normaliserLeNom($race)]['bonus'] ?? [];
        $ajout = self::SOUS_RACES[self::normaliserLeNom($sousRace)]['bonus'] ?? [];

        foreach ($ajout as $carac => $valeur) {
            $bonus[$carac] = ($bonus[$carac] ?? 0) + $valeur;
        }

        return $bonus;
    }

    /**
     * @return array{de: int, sauvegardes: array<int, string>}|null
     */
    public static function classe(string $nom): ?array
    {
        $trouvee = self::CLASSES[self::normaliserLeNom($nom)] ?? null;

        return $trouvee === null
            ? null
            : ['de' => $trouvee['de'], 'sauvegardes' => $trouvee['sauvegardes']];
    }

    /**
     * Le modificateur d'une caracteristique.
     *
     * `(valeur - 10) / 2`, arrondi vers le BAS, y compris pour les valeurs
     * inferieures a 10 : 9 donne -1, pas 0. L'arrondi de PHP sur un entier
     * negatif va vers zero, d'ou le passage explicite par `floor`.
     */
    public static function modificateur(int $valeur): int
    {
        return (int) floor(($valeur - 10) / 2);
    }

    public static function bonusDeMaitrise(int $niveau): int
    {
        return self::BONUS_DE_MAITRISE[max(1, min(self::NIVEAU_MAX, $niveau))];
    }

    /**
     * Tout ce que la fiche permet de CALCULER, et qui n'est donc jamais
     * ecrit en base : les modificateurs, les sauvegardes, les competences,
     * la perception passive.
     *
     * Les stocker les ferait diverger de leur source au premier point de
     * caracteristique gagne, exactement comme la charge portee en Terre du
     * Milieu.
     *
     * @param  array<string, mixed>  $fiche
     * @return array<string, mixed>
     */
    public static function deduit(array $fiche): array
    {
        $niveau = max(1, (int) ($fiche['niveau'] ?? 1));
        $maitrise = self::bonusDeMaitrise($niveau);

        $modificateurs = [];

        foreach (self::CARACTERISTIQUES as $carac) {
            $modificateurs[$carac] = self::modificateur(
                (int) data_get($fiche, "caracteristiques.{$carac}", 10),
            );
        }

        $sauvegardesMaitrisees = array_map(
            'strval',
            (array) data_get($fiche, 'maitrises.sauvegardes', []),
        );

        $sauvegardes = [];

        foreach (self::CARACTERISTIQUES as $carac) {
            $sauvegardes[$carac] = $modificateurs[$carac]
                + (in_array($carac, $sauvegardesMaitrisees, true) ? $maitrise : 0);
        }

        $competencesMaitrisees = array_map(
            'strval',
            (array) data_get($fiche, 'maitrises.competences', []),
        );

        // L'expertise double le bonus de maitrise : c'est l'aptitude du
        // roublard et du barde, et le MJ l'oublierait un jet sur deux.
        $expertises = array_map('strval', (array) data_get($fiche, 'maitrises.expertises', []));

        $competences = [];

        foreach (self::COMPETENCES as $competence => $carac) {
            $rang = in_array($competence, $expertises, true)
                ? 2
                : (in_array($competence, $competencesMaitrisees, true) ? 1 : 0);

            $competences[$competence] = $modificateurs[$carac] + $rang * $maitrise;
        }

        return [
            // Les noms accentues voyagent avec les chiffres : l'ecran les
            // affiche, et il ne doit pas en tenir une seconde copie.
            'libelles' => self::LIBELLES,
            'modificateurs' => $modificateurs,
            'bonus_maitrise' => $maitrise,
            'sauvegardes' => $sauvegardes,
            'competences' => $competences,
            // Le score passif sert a chaque scene : c'est contre lui que se
            // joue la Discretion de ce qui se cache. 10 + le modificateur.
            'perception_passive' => 10 + $competences['perception'],
            'initiative' => $modificateurs['dexterite'],
        ];
    }

    /**
     * Le schema que l'IA remplit pour rendre une fiche.
     *
     * Elle habille et repartit ; elle ne tire pas, ne fixe pas les PV, ne
     * calcule aucun modificateur. Tout cela est recalcule par le serveur
     * juste apres, et ce qu'elle aurait propose est ecrase sans bruit.
     *
     * @return array<string, mixed>
     */
    public static function schemaPourLIa(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'nom' => ['type' => 'string'],
                'race' => ['type' => 'string'],
                'sous_race' => ['type' => 'string'],
                'classe' => ['type' => 'string'],
                'historique' => ['type' => 'string'],
                // A ne pas confondre avec `historique`, qui est le
                // background du jeu (acolyte, soldat) : ici c'est le recit.
                'passe' => [
                    'type' => 'string',
                    'description' => 'Le passe du personnage en trois a cinq phrases : '
                        .'d\'ou il vient, ce qu\'il a vecu, ce qui l\'a mis sur la route. '
                        .'Appuie-toi sur les reponses du joueur sans les contredire.',
                ],
                'alignement' => [
                    'type' => 'string',
                    'description' => 'Par exemple « Chaotique Bon », « Loyal Neutre ».',
                ],
                'caracteristiques' => [
                    'type' => 'object',
                    'description' => 'Repartition des six valeurs TIREES, sans en '
                        .'changer aucune. Les bonus de race sont ajoutes par le '
                        .'serveur : ne les ajoute pas toi-meme.',
                    'properties' => array_fill_keys(
                        self::CARACTERISTIQUES,
                        ['type' => 'integer'],
                    ),
                    'required' => self::CARACTERISTIQUES,
                ],
                'de_de_vie' => [
                    'type' => 'integer',
                    'description' => 'Faces du de de vie de la classe : 6, 8, 10 ou 12. '
                        .'Le serveur en deduit les points de vie.',
                ],
                'armure' => [
                    'type' => 'object',
                    'description' => 'L\'armure portee, si le personnage en porte une. '
                        .'Le serveur en deduit la classe d\'armure : ne la calcule pas.',
                    'properties' => [
                        'nom' => ['type' => 'string'],
                        'base' => ['type' => 'integer', 'description' => 'CA de base de l\'armure.'],
                        'dex_max' => [
                            'type' => 'integer',
                            'description' => 'Plafond du bonus de Dexterite : 2 pour une '
                                .'armure intermediaire, 0 pour une lourde. Omets ce champ '
                                .'pour une armure legere ou aucune armure.',
                        ],
                        'bouclier' => ['type' => 'boolean'],
                    ],
                ],
                'maitrises' => [
                    'type' => 'object',
                    'properties' => [
                        'sauvegardes' => [
                            'type' => 'array',
                            'description' => 'Les deux caracteristiques de la classe, '
                                .'en minuscules : « force », « dexterite »...',
                            'items' => ['type' => 'string'],
                        ],
                        'competences' => [
                            'type' => 'array',
                            'description' => 'Competences maitrisees, en minuscules '
                                .'sans accent : « athletisme », « discretion »...',
                            'items' => ['type' => 'string'],
                        ],
                        'expertises' => [
                            'type' => 'array',
                            'description' => 'Competences a double maitrise, s\'il y en a.',
                            'items' => ['type' => 'string'],
                        ],
                        'armes' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'armures' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'outils' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                ],
                'langues' => ['type' => 'array', 'items' => ['type' => 'string']],
                'aptitudes' => [
                    'type' => 'array',
                    'description' => 'Les aptitudes de niveau 1, celles de la classe et '
                        .'celles de la race. Donne pour chacune son NOM et sa source, '
                        .'pas son texte : le serveur sait aller le chercher.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'nom' => ['type' => 'string'],
                            'source' => [
                                'type' => 'string',
                                'description' => 'L\'adresse de l\'entree, par exemple '
                                    .'« Aptitude de classe/barbarian-rage ».',
                            ],
                            'note' => [
                                'type' => 'string',
                                'description' => 'Deux usages. Le CHOIX que l\'aptitude '
                                    .'demande, quand elle en demande un : type d\'ennemi '
                                    .'jure, environnement privilegie, style de combat. '
                                    .'Et la DESCRIPTION complete (effet en jeu) pour '
                                    .'toute aptitude qui n\'est pas une entree du pack : '
                                    .'sans elle, la ligne est muette au survol et sera '
                                    .'refusee.',
                            ],
                        ],
                        'required' => ['nom'],
                    ],
                ],
                'sorts' => [
                    'type' => 'object',
                    'description' => 'Seulement pour un lanceur de sorts.',
                    'properties' => [
                        'caracteristique' => [
                            'type' => 'string',
                            'description' => 'Celle qui porte la magie de la classe : '
                                .'« intelligence », « sagesse » ou « charisme ».',
                        ],
                        'mineurs' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Noms EXACTS de sorts du pack, '
                                .'jamais inventes.',
                        ],
                        'prepares' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => 'Noms EXACTS de sorts du pack, '
                                .'jamais inventes.',
                        ],
                        'emplacements' => [
                            'type' => 'object',
                            'description' => 'Emplacements MAXIMUM par rang, UNIQUEMENT '
                                .'si la classe lance des sorts a ce niveau : un magicien '
                                .'niveau 1 a { "1": 2 }, un rodeur ou un paladin niveau 1 '
                                .'n\'en a AUCUN, leur incantation commence au niveau 2. '
                                .'Un tour de magie racial va dans `mineurs`, sans '
                                .'emplacement ni sort prepare.',
                        ],
                    ],
                ],
                'inventaire' => [
                    'type' => 'array',
                    'description' => 'L\'equipement de depart de la classe et de '
                        .'l\'historique.',
                    // Les proprietes sont NOMMEES : laisse libre (« object »
                    // nu), Haiku ecrivait `objet` au lieu de `nom`, et tout
                    // ce qui lit l'inventaire (survol, garde, charge, livre)
                    // devenait muet (banc du 8 decembre 2026). Le serveur
                    // normalise en plus les synonymes, ceinture et
                    // bretelles.
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'nom' => ['type' => 'string'],
                            'quantite' => ['type' => 'integer'],
                            'note' => [
                                'type' => 'string',
                                'description' => 'Obligatoire pour tout objet '
                                    .'qui n\'est pas une entree du pack.',
                            ],
                        ],
                        'required' => ['nom'],
                    ],
                ],
                'argent_po' => ['type' => 'integer', 'description' => 'En pieces d\'or.'],
                'traits' => ['type' => 'string'],
                'ideal' => ['type' => 'string'],
                'lien' => ['type' => 'string'],
                'defaut' => ['type' => 'string'],
                'appearance' => [
                    'type' => 'string',
                    'description' => 'Description physique en ANGLAIS, une phrase, pour '
                        .'la coherence des illustrations.',
                ],
                'resume' => [
                    'type' => 'string',
                    'description' => 'Deux phrases presentant le personnage au joueur.',
                ],
                'message_au_joueur' => [
                    'type' => 'string',
                    'description' => 'Ce que tu dis au joueur en lui remettant sa fiche. '
                        .'Tu expliques tes choix de repartition, et tu SIGNALES ce que tu '
                        .'as du corriger ou interpreter : une classe qui n\'existe pas '
                        .'dans le SRD, une race absente. Dis-le franchement et propose '
                        .'une alternative, le joueur pourra te repondre.',
                ],
            ],
            'required' => ['nom', 'race', 'classe', 'caracteristiques', 'de_de_vie'],
        ];
    }
}
