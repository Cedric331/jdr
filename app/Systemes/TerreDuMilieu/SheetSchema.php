<?php

declare(strict_types=1);

namespace App\Systemes\TerreDuMilieu;

use App\Services\Dice\DiceRoller;

/**
 * Le schema d'une fiche de personnage, et les regles qui la gouvernent.
 *
 * Tout ce qui est CHIFFRE ici vient des regles et n'est pas negociable :
 * les six d20 tires une seule fois, les bonus de peuple, les PV a
 * 10 + Endurance, la Defense a 12 + Dexterite, la fortune de depart. L'IA
 * habille le personnage ; elle ne decide aucun de ces nombres.
 *
 * C'est aussi ce qui permet de valider ce qu'elle renvoie : une fiche qui
 * ne respecte pas ces regles est corrigee par le serveur, pas acceptee.
 */
class SheetSchema
{
    public const CARACTERISTIQUES = [
        'force', 'endurance', 'dexterite', 'intelligence', 'perception', 'charisme',
    ];

    /** Emplacements portes avant tout bonus de Force (regles, section 7). */
    public const EMPLACEMENTS_DE_BASE = 5;

    /**
     * La colonne « Solidite » du tableau des armes (regles, section 7),
     * lue par le de de degats, qui est la colonne d'a cote.
     *
     * Les deux dernieres lignes du tableau n'y figurent pas : le baton de
     * mage (1d6, solidite 20) et l'arme legendaire (de propre, 30 ou plus)
     * depassent leur classe, et c'est pour cela que la correction ne joue
     * que vers le haut.
     */
    public const SOLIDITE_PAR_DE = [4 => 8, 6 => 10, 8 => 12, 10 => 14, 12 => 15];

    /** Idem pour les armures, lues par leur protection. */
    public const SOLIDITE_PAR_PROTECTION = [1 => 10, 2 => 15, 3 => 20];

    /** Le bouclier n'a pas de protection : il donne +2 en Defense. */
    public const SOLIDITE_BOUCLIER = 10;

    /** Les petits objets se rangent par lots (regles, section 7). */
    public const PETITS_OBJETS_PAR_EMPLACEMENT = 5;

    /**
     * Bonus de peuple, appliques APRES la repartition (regles, section 2).
     *
     * « Homme » ne figure pas ici : son bonus est au choix du joueur
     * (+2 a une caracteristique, +1 a une autre), il est donc porte par la
     * fiche elle-meme.
     *
     * @var array<string, array<string, int>>
     */
    public const BONUS_DE_PEUPLE = [
        'dunadan' => ['endurance' => 2, 'perception' => 1, 'charisme' => 1],
        'elfe' => ['dexterite' => 2, 'perception' => 2, 'charisme' => 1],
        'nain' => ['endurance' => 3, 'force' => 2, 'charisme' => -1],
        'hobbit' => ['dexterite' => 3, 'endurance' => 2, 'force' => -2],
        'orque' => ['endurance' => 2, 'perception' => 2, 'charisme' => -2],
        'uruk-hai' => ['force' => 3, 'endurance' => 3, 'charisme' => -1],
    ];

    /**
     * Multiplicateur de fortune de depart (regles, section 6).
     *
     * @var array<string, float>
     */
    public const MULTIPLICATEURS_DE_ROLE = [
        'esclave' => 0.5, 'vagabond' => 0.5, 'paria' => 0.5,
        'soldat' => 1.0, 'artisan' => 1.0, 'paysan' => 1.0, 'pisteur' => 1.0,
        'chef de bande' => 3.0, 'marchand' => 3.0, 'erudit' => 3.0,
        'noble' => 10.0, 'capitaine' => 10.0, 'seigneur' => 10.0,
        'roi' => 50.0, 'prince' => 50.0, 'grand seigneur' => 50.0,
    ];

    /**
     * Les sept questions de creation (regles, section 2.1) :
     * « peuple, origine, epoque, lieu de depart, role ou metier, motivation,
     * ambiance souhaitee », avec « choix proposes, reponse libre possible ».
     *
     * D'ou des listes de SUGGESTIONS et non des enumerations fermees : le
     * joueur doit pouvoir repondre autre chose. Seuls les peuples du tableau
     * des bonus ont un effet chiffre ; un peuple absent « recoit des bonus
     * fixes par le MJ avant le tirage ».
     */
    public const CHAMPS_DE_CREATION = [
        'peuple', 'origine', 'epoque', 'lieu_depart', 'role', 'motivation',
        'ambiance', 'nom',
        // Homme ou femme, au choix du joueur, delegable (6 decembre 2026).
        // Aucun effet chiffre : il guide le nom, la description et le recit.
        'genre',
        // Ajoutes par la version 2 des regles : l'age (section 2) et les
        // deux talents (section 18). Tous deux ont un effet CHIFFRE, l'age
        // sur les caracteristiques et les talents sur les jets concernes.
        'age', 'talents',
    ];

    /** @var array<int, string> */
    public const PEUPLES = [
        'Homme', 'Dunadan', 'Elfe', 'Nain', 'Hobbit', 'Orque', 'Uruk-hai',
    ];

    /**
     * Lieux cites par les regles (sections 6 et 15). On ne propose que ce
     * que le document nomme : inventer une geographie irait contre la
     * section 15, qui impose de respecter la carte de Tolkien.
     *
     * @var array<int, string>
     */
    public const LIEUX = [
        'Hobbitebourg (la Comte)', 'Bree', 'Fondcombe', 'La Moria',
        'Caras Galadhon (Lorien)', 'Isengard', 'Edoras (Rohan)',
        'Minas Tirith (Gondor)', 'Osgiliath', 'Les Monts Brumeux',
        'Le Mordor',
    ];

    /** @var array<int, string> */
    public const EPOQUES = [
        'Troisieme Age, avant la Guerre de l\'Anneau',
        'Troisieme Age, pendant la Guerre de l\'Anneau',
        'Troisieme Age, apres la Guerre de l\'Anneau',
        'Deuxieme Age',
        'Quatrieme Age',
    ];

    /** @var array<int, string> */
    public const AMBIANCES = [
        'Aventure et grands espaces',
        'Sombre et dangereuse',
        'Enquete et intrigue',
        'Guerre et batailles',
        'Voyage et decouverte',
        'Legere, presque bucolique',
    ];

    /**
     * Categories d'age par peuple, et bornes de vie (regles, section 2).
     *
     * L'ordre compte : la recherche se fait par sous-chaine, comme pour les
     * bonus, et « numenoreen » doit etre teste avant « homme », qu'il
     * contient. Les bornes sont des DEBUTS de categorie ; la derniere vaut
     * jusqu'au maximum.
     *
     * @var array<string, array{majorite: int, paliers: array<string, int>, max: int, venerable: int|null}>
     */
    public const AGES_PAR_PEUPLE = [
        'numenoreen' => [
            'majorite' => 18,
            'paliers' => ['jeune' => 18, 'adulte' => 30, 'mur' => 60, 'age' => 85],
            'max' => 120,
            'venerable' => 105,
        ],
        'dunadan' => [
            'majorite' => 20,
            'paliers' => ['jeune' => 20, 'adulte' => 40, 'mur' => 90, 'age' => 120],
            'max' => 160,
            'venerable' => 140,
        ],
        'hobbit' => [
            'majorite' => 33,
            'paliers' => ['jeune' => 33, 'adulte' => 45, 'mur' => 70, 'age' => 90],
            'max' => 130,
            'venerable' => 110,
        ],
        'nain' => [
            'majorite' => 40,
            'paliers' => ['jeune' => 40, 'adulte' => 80, 'mur' => 150, 'age' => 200],
            'max' => 260,
            'venerable' => 240,
        ],
        'uruk-hai' => [
            'majorite' => 10,
            'paliers' => ['jeune' => 10, 'adulte' => 15, 'mur' => 35, 'age' => 55],
            'max' => 80,
            'venerable' => 70,
        ],
        'orque' => [
            'majorite' => 12,
            'paliers' => ['jeune' => 12, 'adulte' => 20, 'mur' => 45, 'age' => 65],
            'max' => 100,
            'venerable' => 85,
        ],
        // Les Elfes ne vieillissent pas : leur age n'ajoute qu'experience et
        // sagesse, d'ou des categories qui leur sont propres et aucun
        // maximum. `max` a 0 vaut « immortel ».
        'elfe' => [
            'majorite' => 50,
            'paliers' => ['jeune' => 50, 'adulte' => 200, 'ancien' => 1000, 'tres-ancien' => 3000],
            'max' => 0,
            'venerable' => null,
        ],
        'homme' => [
            'majorite' => 16,
            'paliers' => ['jeune' => 16, 'adulte' => 25, 'mur' => 45, 'age' => 60],
            'max' => 100,
            'venerable' => 80,
        ],
    ];

    /**
     * Effets de l'age, appliques APRES les bonus de peuple (section 2).
     *
     * @var array<string, array<string, int>>
     */
    public const EFFETS_DE_L_AGE = [
        'jeune' => ['endurance' => 1, 'dexterite' => 1, 'intelligence' => -1, 'charisme' => -1],
        'adulte' => [],
        'mur' => ['intelligence' => 1, 'charisme' => 1],
        'age' => ['intelligence' => 2, 'charisme' => 2, 'force' => -1, 'dexterite' => -1, 'endurance' => -1],
        'venerable' => ['intelligence' => 3, 'charisme' => 3, 'force' => -2, 'dexterite' => -2, 'endurance' => -2],
        // Aucun declin physique chez les Elfes.
        'ancien' => ['intelligence' => 1, 'charisme' => 1, 'perception' => 1],
        'tres-ancien' => ['intelligence' => 2, 'charisme' => 2, 'perception' => 1],
    ];

    /**
     * Les six domaines de talents et leurs exemples (regles, section 18).
     *
     * Des EXEMPLES, pas une liste fermee : le joueur choisit « deux talents
     * coherents avec son peuple, son origine et son role », et c'est le MJ
     * qui refuse un talent incoherent. Les proposer en clair evite au joueur
     * d'avoir a deviner ce que le document autorise.
     *
     * @var array<string, array<int, string>>
     */
    public const TALENTS_PAR_DOMAINE = [
        'Combat' => ['Épée', 'Hache', 'Arc', 'Lance', 'Combat à mains nues', 'Bouclier'],
        'Survie' => ['Pistage', 'Chasse', 'Herboristerie', 'Orientation', 'Connaissance des bêtes'],
        'Mobilité' => ['Discrétion', 'Équitation', 'Escalade', 'Natation', 'Navigation'],
        'Artisanat' => ['Forge', 'Menuiserie', 'Taille de pierre', 'Cuisine', 'Couture', 'Tannerie'],
        'Savoir' => ['Lecture et écriture', 'Histoire', 'Médecine', 'Stratégie', 'Cartographie'],
        'Social' => ['Marchandage', 'Commandement', 'Chant et contes', 'Déguisement', 'Intimidation'],
    ];

    /** Nombre de talents choisis a la creation (regles, section 18). */
    public const TALENTS_A_LA_CREATION = 2;

    /** Un talent vaut +3 aux jets ou il s'applique (section 18). */
    public const BONUS_DE_TALENT = 3;

    /**
     * Langues connues au depart, au niveau Maitrise (regles, section 19).
     *
     * @var array<string, array<int, string>>
     */
    public const LANGUES_DE_DEPART = [
        'numenoreen' => ['Parler commun', 'Sindarin'],
        'dunadan' => ['Parler commun', 'Sindarin'],
        'hobbit' => ['Parler commun'],
        'nain' => ['Khuzdul', 'Parler commun'],
        'uruk-hai' => ['Dialecte orque', 'Noir Parler (rudimentaire)'],
        'orque' => ['Dialecte orque', 'Noir Parler (rudimentaire)'],
        'elfe' => ['Sindarin', 'Parler commun'],
        'homme' => ['Parler commun', 'Langue de son peuple'],
    ];

    /**
     * Position de depart sur la barre Ombre et Lumiere (regles, section 20).
     *
     * @var array<string, int>
     */
    public const OMBRE_DE_DEPART = [
        'numenoreen' => 0,
        'dunadan' => 2,
        'hobbit' => 3,
        'nain' => 1,
        'uruk-hai' => -5,
        'orque' => -5,
        'elfe' => 3,
        'homme' => 0,
    ];

    /**
     * Les quatre niveaux de langue, du plus bas au plus haut (section 19).
     *
     * @var array<int, string>
     */
    public const NIVEAUX_DE_LANGUE = ['aucun', 'notions', 'courant', 'maitrise'];

    /**
     * Points d'apprentissage pour ATTEINDRE un niveau (section 19).
     *
     * Cumulatifs : 10 pour Notions, puis 20 de plus pour Courant, puis 40
     * de plus pour la Maitrise. Le compteur ne retombe jamais a zero, sinon
     * un joueur perdrait ses semaines d'etude en changeant de niveau.
     *
     * @var array<string, int>
     */
    public const POINTS_DE_LANGUE = [
        'aucun' => 0,
        'notions' => 10,
        'courant' => 30,
        'maitrise' => 70,
    ];

    /**
     * Points gagnes par semaine, selon la methode (section 19).
     *
     * @var array<string, int>
     */
    public const METHODES_DE_LANGUE = [
        'professeur' => 3,
        'immersion' => 2,
        'livres' => 1,
    ];

    /** Bonus hebdomadaire a partir de cette Intelligence (section 19). */
    public const INTELLIGENCE_QUI_AIDE = 15;

    /** Bornes de la barre Ombre et Lumiere (regles, section 20). */
    public const OMBRE_MIN = -10;

    public const OMBRE_MAX = 10;

    private const MIN_CARAC = 1;

    private const MAX_CARAC = 20;

    public function __construct(
        private readonly DiceRoller $des,
    ) {}

    /**
     * Les six valeurs, tirees UNE SEULE FOIS.
     *
     * Les regles sont explicites : aucune relance, y compris pour les
     * caracteristiques et la fortune de depart. C'est pour cela qu'elles
     * sont tirees ici, au debut, et transmises a l'IA comme une donnee.
     *
     * @return array{valeurs: array<int, int>, fortune: int, jets: array<string, mixed>}
     */
    public function tirageDeDepart(string $role): array
    {
        $caracs = [];
        $detailCaracs = [];

        foreach (range(1, 6) as $i) {
            $jet = $this->des->lancer('1d20', raison: 'Caracteristique de depart');
            $caracs[] = $jet->total;
            $detailCaracs[] = $jet->total;
        }

        $multiplicateur = $this->multiplicateurDeRole($role);
        $jetFortune = $this->des->lancer('1d100', raison: 'Fortune de depart');
        $fortune = (int) floor($jetFortune->total * $multiplicateur);

        return [
            'valeurs' => $caracs,
            'fortune' => $fortune,
            'jets' => [
                'caracteristiques' => $detailCaracs,
                'fortune_brute' => $jetFortune->total,
                'multiplicateur' => $multiplicateur,
            ],
        ];
    }

    /**
     * Rejoue la fortune d'un tirage existant pour un autre role.
     *
     * Les des ne se relancent jamais (section 2), mais le multiplicateur de
     * fortune suit le ROLE repondu : apres une generation echouee, un « roi »
     * redemande en « esclave » gardait une fortune de roi. Le d100 d'origine
     * reste, seul le multiplicateur est recalcule.
     *
     * @param  array<string, mixed>  $tirage
     * @return array<string, mixed>
     */
    public function tirageAvecRole(array $tirage, string $role): array
    {
        $brute = (int) data_get($tirage, 'jets.fortune_brute', 0);

        if ($brute <= 0) {
            // Tirage d'avant ce champ : rien a recalculer sans le d100.
            return $tirage;
        }

        $multiplicateur = $this->multiplicateurDeRole($role);

        $tirage['fortune'] = (int) floor($brute * $multiplicateur);
        data_set($tirage, 'jets.multiplicateur', $multiplicateur);

        return $tirage;
    }

    public function multiplicateurDeRole(string $role): float
    {
        $role = mb_strtolower(trim($role));

        foreach (self::MULTIPLICATEURS_DE_ROLE as $cle => $multiplicateur) {
            if (str_contains($role, $cle)) {
                return $multiplicateur;
            }
        }

        // Role inconnu : on retient le cas ordinaire plutot que d'enrichir
        // ou d'appauvrir le personnage par accident.
        return 1.0;
    }

    /**
     * @return array<string, int>
     */
    public function bonusDePeuple(string $peuple): array
    {
        $peuple = mb_strtolower(trim($peuple));

        foreach (self::BONUS_DE_PEUPLE as $cle => $bonus) {
            if (str_contains($peuple, $cle)) {
                return $bonus;
            }
        }

        return [];
    }

    /**
     * La cle de peuple reconnue dans une reponse libre.
     *
     * Le joueur repond ce qu'il veut, y compris un peuple qui n'existe pas :
     * on cherche donc une sous-chaine, et on retombe sur « homme » faute de
     * mieux, parce qu'une fiche sans age ni langue serait pire qu'une fiche
     * approximative. Les cles les plus specifiques passent en premier.
     */
    public function clePeuple(string $peuple): string
    {
        $peuple = mb_strtolower(trim($peuple));

        foreach (array_keys(self::AGES_PAR_PEUPLE) as $cle) {
            if (str_contains($peuple, $cle)) {
                return $cle;
            }
        }

        return 'homme';
    }

    /**
     * La categorie d'age d'un personnage, ou null si l'age est impossible.
     *
     * « Un age au-dela du maximum de son peuple, ou en dessous de la
     * majorite, est refuse » (section 2). On rend null plutot que de
     * corriger : c'est au joueur de donner un autre age, pas au serveur
     * d'en inventer un.
     */
    public function categorieDAge(string $peuple, int $age): ?string
    {
        $table = self::AGES_PAR_PEUPLE[$this->clePeuple($peuple)];

        if ($age < $table['majorite']) {
            return null;
        }

        if ($table['max'] > 0 && $age > $table['max']) {
            return null;
        }

        // Le venerable n'est pas une categorie du tableau des paliers :
        // c'est un seuil pose PAR-DESSUS la derniere, et il l'emporte.
        if ($table['venerable'] !== null && $age >= $table['venerable']) {
            return 'venerable';
        }

        $categorie = null;

        foreach ($table['paliers'] as $nom => $debut) {
            if ($age >= $debut) {
                $categorie = $nom;
            }
        }

        return $categorie;
    }

    /**
     * Pourquoi cet age est refuse, en une phrase, ou null s'il convient.
     *
     * Les regles demandent au MJ de l'expliquer « en une phrase » : autant
     * que le serveur la formule, elle ne depend que de deux nombres.
     */
    public function refusDAge(string $peuple, int $age): ?string
    {
        $cle = $this->clePeuple($peuple);
        $table = self::AGES_PAR_PEUPLE[$cle];

        if ($age < $table['majorite']) {
            return "Un {$cle} n'est majeur qu'à {$table['majorite']} ans.";
        }

        if ($table['max'] > 0 && $age > $table['max']) {
            return "Un {$cle} ne vit pas au-delà de {$table['max']} ans.";
        }

        return null;
    }

    /**
     * Effets de l'age sur les caracteristiques.
     *
     * @return array<string, int>
     */
    public function effetsDeLAge(string $peuple, int $age): array
    {
        $categorie = $this->categorieDAge($peuple, $age);

        return $categorie === null ? [] : (self::EFFETS_DE_L_AGE[$categorie] ?? []);
    }

    /**
     * Les langues connues au depart, au niveau Maitrise (section 19).
     *
     * @return array<int, string>
     */
    public function languesDeDepart(string $peuple): array
    {
        return self::LANGUES_DE_DEPART[$this->clePeuple($peuple)] ?? ['Parler commun'];
    }

    /**
     * Le niveau qu'atteint un total de points (section 19).
     *
     * Le serveur compte, le MJ raconte. Lui laisser l'arithmetique
     * l'obligerait a retenir un total d'un tour sur l'autre et a le
     * renvoyer, ce qui coute des tokens de SORTIE a chaque semaine d'etude,
     * pour un calcul qu'il fait mal.
     */
    public function niveauDeLangue(int $points): string
    {
        $atteint = 'aucun';

        foreach (self::POINTS_DE_LANGUE as $niveau => $seuil) {
            if ($points >= $seuil) {
                $atteint = $niveau;
            }
        }

        return $atteint;
    }

    /**
     * Points gagnes en etudiant, pour une methode et des semaines.
     *
     * « Bonus si Intelligence de 15 ou plus : +1 » : il s'ajoute PAR
     * SEMAINE, comme la methode elle-meme.
     */
    public function pointsDEtude(string $methode, int $semaines, int $intelligence): int
    {
        $parSemaine = self::METHODES_DE_LANGUE[mb_strtolower(trim($methode))] ?? 0;

        if ($parSemaine === 0) {
            return 0;
        }

        if ($intelligence >= self::INTELLIGENCE_QUI_AIDE) {
            $parSemaine++;
        }

        return $parSemaine * max(0, $semaines);
    }

    /**
     * Une langue de la fiche, sous sa forme complete.
     *
     * Les anciennes fiches portent de simples chaines, parfois suffixees
     * (« Rohirrique (Notions) ») : on les releve plutot que de les perdre.
     * Une langue connue sans precision est maitrisee, ce qui est le cas des
     * langues de depart.
     *
     * @param  mixed  $brute
     * @return array{nom: string, niveau: string, points: int}
     */
    public function langueNormalisee($brute): array
    {
        if (is_array($brute)) {
            $nom = trim((string) ($brute['nom'] ?? ''));
            $points = max(0, (int) ($brute['points'] ?? 0));
            $niveau = (string) ($brute['niveau'] ?? '');

            if (! in_array($niveau, self::NIVEAUX_DE_LANGUE, true)) {
                $niveau = $this->niveauDeLangue($points);
            }

            // Le niveau pose explicitement fait foi, et le compteur se cale
            // dessus : sans cela, une langue de depart « maitrise » a zero
            // point retomberait a « aucun » a la premiere etude.
            $points = max($points, self::POINTS_DE_LANGUE[$niveau]);

            return ['nom' => $nom, 'niveau' => $niveau, 'points' => $points];
        }

        $texte = trim((string) $brute);
        $niveau = 'maitrise';

        if (preg_match('/^(.*?)\s*\((aucun|notions|courant|maitrise|maîtrise)\)\s*$/iu', $texte, $m) === 1) {
            $texte = trim($m[1]);
            $niveau = mb_strtolower(str_replace('î', 'i', $m[2]));
        }

        return [
            'nom' => $texte,
            'niveau' => $niveau,
            'points' => self::POINTS_DE_LANGUE[$niveau] ?? 0,
        ];
    }

    /** Position de depart sur la barre Ombre et Lumiere (section 20). */
    public function ombreDeDepart(string $peuple): int
    {
        return self::OMBRE_DE_DEPART[$this->clePeuple($peuple)] ?? 0;
    }

    /**
     * Remet une fiche d'accord avec les regles.
     *
     * Appliquee a ce que renvoie l'IA : les valeurs tirees sont imposees,
     * les bonus de peuple appliques, les bornes respectees, et les valeurs
     * derivees recalculees. Ce que l'IA a invente de contraire est ecrase.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<int, int>  $valeursTirees
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    public function normaliser(array $fiche, array $valeursTirees, int $fortune): array
    {
        $corrections = [];

        $repartition = $this->repartition($fiche, $valeursTirees, $corrections);

        $peuple = (string) ($fiche['peuple'] ?? '');

        $bonus = $this->bonusDePeuple($peuple);

        foreach ($bonus as $carac => $valeur) {
            $repartition[$carac] = $repartition[$carac] + $valeur;
        }

        // L'age vient APRES les bonus de peuple, les regles sont explicites
        // sur l'ordre (section 2). Un age impossible ne donne aucun effet :
        // il a deja ete refuse a la saisie, et en inventer un ici
        // fabriquerait un personnage que le joueur n'a pas demande.
        $age = (int) ($fiche['age'] ?? 0);

        if ($age > 0) {
            foreach ($this->effetsDeLAge($peuple, $age) as $carac => $valeur) {
                $repartition[$carac] = $repartition[$carac] + $valeur;
            }
        }

        // Maximum 20, minimum 1, apres bonus ET age (regles, section 2).
        foreach ($repartition as $carac => $valeur) {
            $repartition[$carac] = max(self::MIN_CARAC, min(self::MAX_CARAC, $valeur));
        }

        $fiche['caracteristiques'] = $repartition;

        // PV = 10 + Endurance. Un personnage neuf est au maximum.
        $pvMax = 10 + $repartition['endurance'];
        $pvActuels = (int) data_get($fiche, 'pv.actuels', $pvMax);
        $fiche['pv'] = [
            'actuels' => max(0, min($pvMax, $pvActuels)),
            'max' => $pvMax,
        ];

        // Defense = 12 + Dexterite + bonus du bouclier.
        $fiche['defense'] = 12 + $repartition['dexterite'] + $this->bonusDeBouclier($fiche);

        // La fortune a ete tiree par le serveur : elle ne se discute pas.
        if ((int) ($fiche['argent_pa'] ?? -1) !== $fortune) {
            $corrections[] = 'Fortune de depart remise a la valeur tiree.';
        }
        $fiche['argent_pa'] = $fortune;

        // L'age, les talents, les langues et la barre Ombre et Lumiere font
        // partie de la fiche des la creation (section 2). Le serveur les
        // tient : l'IA habille, elle ne decide pas de ces valeurs-la, pas
        // plus que des six des.
        $fiche['age'] = $age > 0 ? $age : null;
        $fiche['age_categorie'] = $age > 0 ? $this->categorieDAge($peuple, $age) : null;

        $talents = array_values(array_filter(
            array_map('trim', (array) ($fiche['talents'] ?? [])),
            static fn (string $t): bool => $t !== '',
        ));

        if (count($talents) > self::TALENTS_A_LA_CREATION) {
            $corrections[] = 'Talents ramenes a '.self::TALENTS_A_LA_CREATION.'.';
            $talents = array_slice($talents, 0, self::TALENTS_A_LA_CREATION);
        }

        $fiche['talents'] = $talents;

        // Les langues portent leur niveau ET leur compteur de points : une
        // simple liste de noms ne permettrait pas de suivre une courbe
        // d'apprentissage. Les anciennes fiches sont relevees au passage.
        $langues = [];

        foreach ((array) ($fiche['langues'] ?? []) as $brute) {
            $langue = $this->langueNormalisee($brute);

            if ($langue['nom'] !== '') {
                $langues[] = $langue;
            }
        }

        if ($langues === []) {
            foreach ($this->languesDeDepart($peuple) as $nom) {
                $langues[] = $this->langueNormalisee($nom);
            }
        }

        $fiche['langues'] = $langues;

        $ombre = array_key_exists('ombre_lumiere', $fiche)
            ? (int) $fiche['ombre_lumiere']
            : $this->ombreDeDepart($peuple);

        $fiche['ombre_lumiere'] = max(self::OMBRE_MIN, min(self::OMBRE_MAX, $ombre));

        $fiche['niveau'] = max(1, (int) ($fiche['niveau'] ?? 1));
        $fiche['xp'] = max(0, (int) ($fiche['xp'] ?? 0));
        $fiche['inventaire'] = self::solidiserLEquipement(
            array_values((array) ($fiche['inventaire'] ?? [])),
            $corrections,
        );
        $fiche['etats'] = array_values((array) ($fiche['etats'] ?? []));
        $fiche['sequelles'] = array_values((array) ($fiche['sequelles'] ?? []));

        return [$fiche, $corrections];
    }

    /**
     * La SOLIDITE d'une arme ou d'une armure, telle que la table la fixe.
     *
     * La section 7 ne donne pas un catalogue d'objets : elle donne des
     * CLASSES, et chaque classe a son de de degats et sa solidite. Le MJ
     * compose librement le nom (« hache d'armes a fer large », « couteau
     * de cuisine a large lame »), mais le couple des deux chiffres, lui,
     * est dans le tableau et ne se negocie pas.
     *
     * Il l'inventait, et toujours vers le bas : sur deux fiches reelles,
     * SIX objets sur six portaient une solidite fausse, une hache 1d8 a 8
     * au lieu de 12, un gilet de cuir a 5 au lieu de 10. Ce n'est pas un
     * detail d'affichage : la solidite perd 1 point par echec critique,
     * par coup critique recu et par coup de 10 degats, et a 0 l'objet est
     * BRISE. Une armure a 5 au lieu de 10 se brise deux fois plus vite,
     * et personne a la table n'avait de quoi s'en apercevoir.
     *
     * On ne corrige que vers le HAUT. Les deux dernieres lignes du tableau
     * (baton de mage, arme et armure legendaires) portent des solidites
     * superieures a leur classe : ecraser la valeur du MJ rendrait un
     * objet exceptionnel ordinaire, ce qui serait une faute symetrique.
     *
     * @param  array<int, mixed>  $inventaire
     * @param  array<int, string>  $corrections
     * @return array<int, mixed>
     */
    public static function solidiserLEquipement(array $inventaire, array &$corrections): array
    {
        foreach ($inventaire as $i => $objet) {
            if (! is_array($objet)) {
                continue;
            }

            $attendue = self::soliditeDeLaTable($objet);

            if ($attendue === null) {
                continue;
            }

            $declaree = isset($objet['solidite']) ? (int) $objet['solidite'] : null;

            if ($declaree !== null && $declaree >= $attendue) {
                continue;
            }

            if ($declaree !== null) {
                $corrections[] = sprintf(
                    'Solidite de « %s » portee de %d a %d (section 7).',
                    (string) ($objet['nom'] ?? 'objet'),
                    $declaree,
                    $attendue,
                );
            }

            $inventaire[$i]['solidite'] = $attendue;
        }

        return $inventaire;
    }

    /**
     * La ligne du tableau qui correspond a cet objet, s'il en a une.
     *
     * Une arme se reconnait a son de, une armure a sa protection : ce sont
     * les deux colonnes du tableau, et la fiche les porte deja.
     *
     * @param  array<string, mixed>  $objet
     */
    private static function soliditeDeLaTable(array $objet): ?int
    {
        if (isset($objet['degats'])) {
            $de = strtolower(trim((string) $objet['degats']));

            // « 1d6 + pouvoirs » : on lit le de, le reste appartient au MJ.
            preg_match('/\b1d(\d+)\b/', $de, $m);

            return self::SOLIDITE_PAR_DE[(int) ($m[1] ?? 0)] ?? null;
        }

        if (isset($objet['protection'])) {
            return self::SOLIDITE_PAR_PROTECTION[(int) $objet['protection']] ?? null;
        }

        // Le bouclier n'a ni de ni protection : il donne +2 en Defense.
        $nom = mb_strtolower((string) ($objet['nom'] ?? ''));

        return str_contains($nom, 'bouclier') ? self::SOLIDITE_BOUCLIER : null;
    }

    /**
     * Impose les six valeurs tirees, quelle que soit la repartition rendue.
     *
     * L'IA choisit OU les placer, selon le concept du joueur. Elle ne
     * choisit pas lesquelles : un personnage ne gagne pas trois points
     * parce que le MJ a ete genereux.
     *
     * @param  array<string, mixed>  $fiche
     * @param  array<int, int>  $valeursTirees
     * @param  array<int, string>  $corrections
     * @return array<string, int>
     */
    private function repartition(array $fiche, array $valeursTirees, array &$corrections): array
    {
        $proposee = [];

        foreach (self::CARACTERISTIQUES as $carac) {
            $proposee[$carac] = (int) data_get($fiche, "caracteristiques.{$carac}", 0);
        }

        $attendues = $valeursTirees;
        $rendues = array_values($proposee);
        sort($attendues);
        sort($rendues);

        if ($attendues === $rendues) {
            return $proposee;
        }

        $corrections[] = 'Repartition des caracteristiques remise sur les valeurs tirees.';

        // L'ordre rendu par l'IA traduit son intention : on garde le rang de
        // chaque caracteristique et on y reinjecte les vraies valeurs, de la
        // plus forte a la plus faible.
        arsort($proposee);
        $valeurs = $valeursTirees;
        rsort($valeurs);

        $corrigee = [];
        foreach (array_keys($proposee) as $index => $carac) {
            $corrigee[$carac] = $valeurs[$index] ?? 10;
        }

        return $corrigee;
    }

    /**
     * La charge portee, en emplacements (regles, section 7).
     *
     * « Le personnage porte au maximum 5 + Force / 2 emplacements (arrondi
     * a l'inferieur). Une arme, une armure ou un objet encombrant occupe
     * 1 emplacement ; les petits objets se rangent par lots de 5 dans un
     * emplacement. Au-dela : -3 a tous les jets. »
     *
     * Elle n'est JAMAIS stockee sur la fiche : elle se deduit de la Force
     * et de l'inventaire, et un compte fige deviendrait faux au premier
     * objet ramasse ou perdu.
     *
     * @param  array<string, mixed>  $fiche
     * @return array{occupes: int, max: int, surcharge: bool}
     */
    public static function charge(array $fiche): array
    {
        $force = max(0, (int) data_get($fiche, 'caracteristiques.force', 0));
        $max = self::EMPLACEMENTS_DE_BASE + intdiv($force, 2);

        $encombrants = 0;
        $petits = 0;

        foreach ((array) ($fiche['inventaire'] ?? []) as $objet) {
            if (! is_array($objet)) {
                $petits++;

                continue;
            }

            $quantite = max(1, (int) ($objet['quantite'] ?? 1));

            if (self::estEncombrant($objet)) {
                $encombrants += $quantite;

                continue;
            }

            $petits += $quantite;
        }

        $occupes = $encombrants
            + (int) ceil($petits / self::PETITS_OBJETS_PAR_EMPLACEMENT);

        return [
            'occupes' => $occupes,
            'max' => $max,
            'surcharge' => $occupes > $max,
        ];
    }

    /**
     * Une arme, une armure, ou ce que le MJ a marque comme encombrant.
     *
     * Les degats et la protection suffisent a reconnaitre les deux
     * premiers : la fiche les porte deja, et exiger un drapeau de plus
     * rendrait fausses toutes les fiches ecrites jusqu'ici.
     *
     * @param  array<string, mixed>  $objet
     */
    private static function estEncombrant(array $objet): bool
    {
        return ! empty($objet['encombrant'])
            || isset($objet['degats'])
            || isset($objet['protection']);
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    private function bonusDeBouclier(array $fiche): int
    {
        foreach ((array) ($fiche['inventaire'] ?? []) as $objet) {
            $nom = mb_strtolower((string) (is_array($objet) ? ($objet['nom'] ?? '') : $objet));

            if (str_contains($nom, 'bouclier')) {
                return 2;
            }
        }

        return 0;
    }

    /**
     * Le bonus de peuple, redige pour le joueur.
     *
     * Il s'affiche a cote du choix : savoir qu'un Nain gagne +3 Endurance
     * fait partie de la decision, et le joueur ne devrait pas avoir a
     * ouvrir les regles pour le decouvrir.
     */
    public function bonusLisible(string $peuple): ?string
    {
        if (mb_strtolower(trim($peuple)) === 'homme') {
            return '+2 a une caracteristique au choix, +1 a une autre';
        }

        $bonus = $this->bonusDePeuple($peuple);

        if ($bonus === []) {
            return null;
        }

        $libelles = [];

        foreach ($bonus as $carac => $valeur) {
            $libelles[] = sprintf('%+d %s', $valeur, ucfirst($carac));
        }

        return implode(', ', $libelles);
    }

    /**
     * Les roles connus, groupes par multiplicateur de fortune.
     *
     * Le role n'est pas qu'une etiquette : il decide de la fortune de
     * depart (regles, section 6). Le joueur doit le voir en choisissant.
     *
     * @return array<string, array<int, string>>
     */
    public function rolesParFortune(): array
    {
        $groupes = [];

        foreach (self::MULTIPLICATEURS_DE_ROLE as $role => $multiplicateur) {
            $cle = rtrim(rtrim(number_format($multiplicateur, 1, ',', ''), '0'), ',');
            $groupes[$cle][] = ucfirst($role);
        }

        return $groupes;
    }

    /**
     * Schema JSON transmis a l'IA pour qu'elle rende une fiche exploitable.
     *
     * @return array<string, mixed>
     */
    public function schemaPourLIa(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'nom' => ['type' => 'string'],
                'peuple' => ['type' => 'string'],
                'origine' => ['type' => 'string'],
                'role' => ['type' => 'string'],
                'statut' => ['type' => 'string', 'description' => 'Rang dans sa societe.'],
                'caracteristiques' => [
                    'type' => 'object',
                    'description' => 'Repartition des six valeurs TIREES, sans en changer aucune.',
                    'properties' => array_fill_keys(
                        self::CARACTERISTIQUES,
                        ['type' => 'integer'],
                    ),
                    'required' => self::CARACTERISTIQUES,
                ],
                'inventaire' => [
                    'type' => 'array',
                    'description' => 'Arme principale, arme secondaire, armure adaptee au role, '
                        .'rations pour 3 jours, et deux ou trois objets utiles. '
                        // Ce jeu n'a pas de catalogue d'objets : la `note`
                        // est la SEULE chose qui puisse expliquer un objet
                        // au joueur. Sans elle, il demande au MJ en pleine
                        // partie ce que fait son propre materiel, ce qui
                        // coute un tour et des tokens pour une phrase qui
                        // tenait ici, payee une fois.
                        .'Donne une `note` courte a tout objet dont l\'usage n\'est pas '
                        .'evident a la seule lecture de son nom : c\'est elle que le '
                        .'joueur lit au survol, et sans elle il te posera la question '
                        .'en pleine partie. '
                        // Les regles ne donnent pas un catalogue mais des
                        // CLASSES : le nom est libre, le couple de et
                        // solidite vient du tableau. Le serveur corrige une
                        // solidite trop basse, mais il ne peut pas deviner
                        // la classe : « 1d8 » ou « 1d10 » pour une hache
                        // reste le choix du MJ, et il doit le faire en
                        // regardant le tableau.
                        .'Toute arme et toute armure doivent se rattacher a une LIGNE '
                        .'du tableau de la section 7 : tu composes le nom librement, '
                        .'mais le de de degats et la protection sont ceux de sa classe. '
                        .'Invente ce que l\'aventure demande, en l\'appuyant toujours '
                        .'sur une ligne existante.',
                    'items' => ['type' => 'object'],
                ],
                'passe' => [
                    'type' => 'string',
                    'description' => 'Le passe du personnage en trois a cinq phrases : '
                        .'d\'ou il vient, ce qu\'il a vecu, ce qui l\'a mis sur la route. '
                        .'Appuie-toi sur les reponses du joueur sans les contredire.',
                ],
                'talents' => [
                    'type' => 'array',
                    // Le serveur impose ceux que le joueur a repondus ; ce
                    // champ n'existe que pour le cas ou il n'en a pas donne,
                    // constate sur les fiches creees hors formulaire guide :
                    // sans lui, personne ne posait les talents, et le +3 de
                    // la section 18 n'existait pour aucun jet.
                    'description' => 'Les deux talents de depart (section 18, +3 aux jets '
                        .'concernes). Reprends EXACTEMENT ceux que le joueur a choisis ; '
                        .'s\'il n\'en a pas donne, choisis-en deux coherents avec son role.',
                    'items' => ['type' => 'string'],
                ],
                'appearance' => [
                    'type' => 'string',
                    'description' => 'Description physique en ANGLAIS, une phrase, pour la '
                        .'coherence des illustrations.',
                ],
                'compact_line' => [
                    'type' => 'string',
                    'description' => 'Ligne d\'etat courte, du type « Elwen : PV 24/24 · XP 0 · 32 pa ».',
                ],
                'resume' => [
                    'type' => 'string',
                    'description' => 'Deux phrases presentant le personnage au joueur.',
                ],
                'message_au_joueur' => [
                    'type' => 'string',
                    'description' => 'Ce que tu dis au joueur en lui remettant sa fiche. '
                        .'Tu expliques tes choix de repartition, et tu SIGNALES ce que tu '
                        .'as du corriger ou interpreter : un peuple qui n\'existe pas en '
                        .'Terre du Milieu, un lieu introuvable, une epoque incoherente. '
                        .'Dis-le franchement et propose une alternative, le joueur pourra '
                        .'te repondre.',
                ],
            ],
            'required' => ['nom', 'peuple', 'role', 'caracteristiques', 'inventaire'],
        ];
    }
}
