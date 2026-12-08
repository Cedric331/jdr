<?php

declare(strict_types=1);

namespace App\Systemes\Dnd5e;

use App\Services\Dice\DiceRoller;

/**
 * La creation d'un personnage de D&D 5e.
 *
 * Meme discipline qu'en Terre du Milieu, et pour la meme raison : le
 * SERVEUR tire, l'IA repartit et habille. Une fiche regenerable jusqu'a
 * satisfaction serait une relance deguisee, et D&D n'en admet pas plus que
 * Tolkien une fois les des jetes.
 *
 * Les caracteristiques se tirent en 4d6 dont on retire le moindre, decision
 * actee : c'est la methode la plus proche de ce que fait deja l'autre jeu,
 * et le joueur voit ses vingt-quatre des.
 */
class CreationDnd5e
{
    /** Six caracteristiques, six jets. */
    public const JETS = 6;

    /** L'expression du tirage : quatre des, on garde les trois meilleurs. */
    public const EXPRESSION = '4d6dl1';

    /*
     * Le tirage est un CAPITAL (decision du 5 decembre 2026) : la somme des
     * six jets, que le joueur repartit lui-meme avant l'envoi au MJ, ou que
     * le MJ repartit s'il delegue. Les bornes sont celles de 4d6 dont on
     * retire le moindre : rien sous 3, rien au-dela de 18 avant le bonus de
     * race, sinon la somme n'aurait plus le sens d'un tirage.
     */
    public const REPARTITION_MIN = 3;

    public const REPARTITION_MAX = 18;

    /** Les champs de reponse gardes, et leur longueur maximale. */
    public const CHAMPS = [
        'race' => 60,
        'sous_race' => 60,
        'classe' => 60,
        // Homme ou femme, au choix du joueur, delegable comme le reste
        // (demande de Cedric, 6 decembre 2026). Pas d'effet chiffre : il
        // guide le nom, la description et le recit.
        'genre' => 10,
        'historique' => 120,
        'alignement' => 60,
        'nom' => 60,
        'motivation' => 120,
        'ambiance' => 120,
        // Les choix de classe de niveau 1 (regles : « Choisissez... »).
        'ennemi_jure' => 80,
        'terrain' => 40,
        'style_de_combat' => 40,
        'ancetre_draconique' => 40,
        // Le choix de la RACE : « une langue supplementaire de votre
        // choix » (humain, demi-elfe, haut-elfe).
        'langue_supplementaire' => 40,
    ];

    /**
     * Les competences au CHOIX du joueur, classe par classe.
     *
     * Les regles le disent au joueur, pas au MJ (« Choisissez deux
     * competences parmi... », section Maitrises de chaque classe) : c'est
     * donc l'ecran de creation qui demande, et la fiche recoit ce choix
     * tel quel. Les cles sont celles de la fiche ; `parmi` vide veut dire
     * TOUTES, c'est le barde (« trois competences de votre choix »). Un
     * test confronte chaque liste au document du pack.
     *
     * @var array<string, array{nombre: int, parmi: list<string>}>
     */
    public const COMPETENCES_PAR_CLASSE = [
        'barbare' => ['nombre' => 2, 'parmi' => ['athletisme', 'dressage', 'intimidation', 'nature', 'perception', 'survie']],
        'barde' => ['nombre' => 3, 'parmi' => []],
        'clerc' => ['nombre' => 2, 'parmi' => ['histoire', 'intuition', 'medecine', 'persuasion', 'religion']],
        'druide' => ['nombre' => 2, 'parmi' => ['arcanes', 'dressage', 'intuition', 'medecine', 'nature', 'perception', 'religion', 'survie']],
        'guerrier' => ['nombre' => 2, 'parmi' => ['acrobaties', 'dressage', 'athletisme', 'histoire', 'intuition', 'intimidation', 'perception', 'survie']],
        'moine' => ['nombre' => 2, 'parmi' => ['acrobaties', 'athletisme', 'histoire', 'intuition', 'religion', 'discretion']],
        'paladin' => ['nombre' => 2, 'parmi' => ['athletisme', 'intuition', 'intimidation', 'medecine', 'persuasion', 'religion']],
        'rodeur' => ['nombre' => 3, 'parmi' => ['dressage', 'athletisme', 'intuition', 'investigation', 'nature', 'perception', 'discretion', 'survie']],
        'roublard' => ['nombre' => 4, 'parmi' => ['acrobaties', 'athletisme', 'tromperie', 'intuition', 'intimidation', 'investigation', 'perception', 'representation', 'persuasion', 'escamotage', 'discretion']],
        'ensorceleur' => ['nombre' => 2, 'parmi' => ['arcanes', 'tromperie', 'intuition', 'intimidation', 'persuasion', 'religion']],
        'occultiste' => ['nombre' => 2, 'parmi' => ['arcanes', 'tromperie', 'histoire', 'intimidation', 'investigation', 'nature', 'religion']],
        'magicien' => ['nombre' => 2, 'parmi' => ['arcanes', 'histoire', 'intuition', 'investigation', 'medecine', 'religion']],
    ];

    /**
     * Ce que chaque competence couvre, en une ligne.
     *
     * Le joueur choisit sans connaitre le jeu : un nom seul (« Intuition »)
     * ne dit ni ce qu'on tente avec, ni quelle caracteristique le porte.
     * Aides au choix, pas des regles : les regles vivent dans le pack, et
     * la fiche citera leurs textes.
     *
     * @var array<string, string>
     */
    public const AIDES_COMPETENCES = [
        'acrobaties' => 'DEX · garder l\'équilibre, bondir, amortir une chute.',
        'arcanes' => 'INT · reconnaître sorts, symboles et créatures magiques.',
        'athletisme' => 'FOR · grimper, nager, sauter, agripper.',
        'discretion' => 'DEX · se faufiler sans être vu ni entendu.',
        'dressage' => 'SAG · calmer, comprendre et guider les bêtes.',
        'escamotage' => 'DEX · doigts agiles : vol à la tire, tours de main.',
        'histoire' => 'INT · royaumes, guerres et légendes du passé.',
        'intimidation' => 'CHA · faire plier par la menace ou la présence.',
        'intuition' => 'SAG · flairer le mensonge et les intentions.',
        'investigation' => 'INT · recouper les indices, percer les mécanismes.',
        'medecine' => 'SAG · stabiliser un mourant, reconnaître un mal.',
        'nature' => 'INT · plantes, bêtes et climats.',
        'perception' => 'SAG · voir, entendre, remarquer. La plus sollicitée du jeu.',
        'persuasion' => 'CHA · convaincre avec tact et bonne foi.',
        'religion' => 'INT · dieux, rites, morts-vivants.',
        'representation' => 'CHA · musique, théâtre, récit : captiver un public.',
        'survie' => 'SAG · pister, s\'orienter, chasser, lire le terrain.',
        'tromperie' => 'CHA · mentir avec aplomb, déguiser la vérité.',
    ];

    /**
     * Des METIERS d'avant l'aventure, en inspiration.
     *
     * Le SRD ne porte qu'un historique (Acolyte) : le reste est une liste
     * d'inspirations narratives, pas des entrees de regles. Le champ reste
     * libre, et c'est le MJ qui en tire compétences et equipement de
     * depart, sur le modele que le document donne.
     *
     * @var list<string>
     */
    public const METIERS_SUGGERES = [
        'Acolyte', 'Soldat', 'Criminel', 'Érudit', 'Artisan', 'Noble',
        'Marin', 'Charlatan', 'Ermite', 'Artiste', 'Enfant des rues',
        'Héros du peuple',
    ];

    /**
     * Des motivations, en inspiration : le champ reste libre.
     *
     * C'est la motivation qui noue le groupe a l'ouverture : une liste
     * aide celui qui seche, sans brider celui qui sait.
     *
     * @var list<string>
     */
    public const MOTIVATIONS_SUGGEREES = [
        'Venger un tort', 'Retrouver un proche disparu', 'Payer une dette',
        'Fuir son passé', 'Gagner gloire et chansons', 'Faire fortune',
        'Servir son dieu', 'Percer un secret ancien', 'Protéger les siens',
        'Voir le monde',
    ];

    /**
     * Les choix d'aptitudes de niveau 1 que les regles donnent au JOUEUR.
     *
     * Seules les listes FERMEES d'options sont la : l'ennemi jure et le
     * terrain du rodeur, le style de combat du guerrier, l'ancetre
     * draconique de l'ensorceleur. Le domaine du clerc et le patron de
     * l'occultiste n'offrent qu'une option dans ce document, un choix a
     * une branche n'est pas un choix. Les sorts restent proposes par le
     * MJ et s'ajustent par l'echange de creation : un selecteur de sorts
     * est un chantier a part.
     *
     * @var array<string, list<array{cle: string, libelle: string, question: string, options: list<string>}>>
     */
    public const CHOIX_PAR_CLASSE = [
        'rodeur' => [
            [
                'cle' => 'ennemi_jure',
                'libelle' => 'Ennemi juré',
                'question' => 'Quel type d\'ennemi avez-vous appris à traquer ?',
                // L'EFFET du choix, dit avant de choisir : sans lui, le
                // joueur devine au nom, et le nom ne dit rien.
                'aide' => 'Vous êtes avantagé pour pister ce type d\'ennemi et '
                    .'vous rappeler ce qu\'on sait de lui, et vous apprenez '
                    .'une de ses langues.',
                'options' => [
                    'aberrations', 'artificiels', 'bêtes', 'célestes', 'dragons',
                    'élémentaires', 'fées', 'fiélons', 'géants', 'monstruosités',
                    'morts-vivants', 'plantes', 'vases',
                    // L'apostrophe typographique est celle du document : le
                    // test de fidelite compare au mot pres.
                    'deux races d’humanoïdes (précisez lesquelles en description)',
                ],
                'descriptions' => [
                    'aberrations' => 'venues d\'ailleurs : flagelleurs, tyrannœils.',
                    'artificiels' => 'créatures fabriquées : golems, animés.',
                    'bêtes' => 'animaux, ordinaires ou géants.',
                    'célestes' => 'anges et serviteurs des plans supérieurs.',
                    'dragons' => 'les grands reptiles et leur parentèle.',
                    'élémentaires' => 'feu, eau, air et terre incarnés.',
                    'fées' => 'esprits malicieux des bois et d\'ailleurs.',
                    'fiélons' => 'démons et diables des plans inférieurs.',
                    'géants' => 'ogres, trolls et vrais géants.',
                    'monstruosités' => 'prédateurs contre-nature : griffons, basilics.',
                    'morts-vivants' => 'squelettes, goules, vampires.',
                    'plantes' => 'végétaux animés et moisissures voraces.',
                    'vases' => 'limons et gelées des profondeurs.',
                    'deux races d’humanoïdes (précisez lesquelles en description)' => 'par exemple les gnolls et les orcs.',
                ],
            ],
            [
                'cle' => 'terrain',
                'libelle' => 'Explorateur-né',
                'question' => 'Quel terrain connaissez-vous comme votre poche ?',
                'aide' => 'Dans ce terrain, votre maîtrise est doublée sur les '
                    .'tests liés, votre groupe voyage sans se perdre ni '
                    .'ralentir, et vous trouvez le double de nourriture.',
                'options' => ['arctique', 'désert', 'forêt', 'littoral', 'marais', 'montagne', 'plaine'],
            ],
        ],
        'guerrier' => [
            [
                'cle' => 'style_de_combat',
                'libelle' => 'Style de combat',
                'question' => 'Dans quel style de combat vous êtes-vous spécialisé ?',
                'aide' => 'Un bonus permanent, dès le niveau 1, qui dessine '
                    .'votre façon de vous battre.',
                'options' => ['Archerie', 'Défense', 'Duel', 'Armes à deux mains', 'Protection', 'Combat à deux armes'],
                'descriptions' => [
                    'Archerie' => '+2 aux attaques à distance.',
                    'Défense' => '+1 à la classe d\'armure quand vous portez une armure.',
                    'Duel' => '+2 aux dégâts avec une arme tenue à une main, seule.',
                    'Armes à deux mains' => 'relancez les 1 et 2 aux dégâts d\'une arme à deux mains.',
                    'Protection' => 'avec un bouclier, gênez les attaques visant un allié proche.',
                    'Combat à deux armes' => 'la seconde arme ajoute votre modificateur à ses dégâts.',
                ],
            ],
        ],
        'ensorceleur' => [
            [
                'cle' => 'ancetre_draconique',
                'libelle' => 'Ancêtre draconique',
                'question' => 'Quel dragon coule dans votre sang ?',
                // Precis, pas vendeur : au niveau 1, le choix du type fixe
                // la langue et le capital sympathie aupres des dragons ;
                // ses degats ne portent les aptitudes qu'a partir du
                // niveau 6 (affinite elementaire). Promettre un souffle
                // etait faux.
                'aide' => 'Vous parlez le draconique, et votre prestance '
                    .'impressionne les dragons. Le type choisi comptera en '
                    .'grandissant : vos sorts de ce type frapperont plus '
                    .'fort, et vous apprendrez à y résister.',
                'options' => [
                    'Noir (acide)', 'Bleu (foudre)', 'Vert (poison)', 'Rouge (feu)',
                    'Blanc (froid)', 'Or (feu)', 'Argent (froid)', 'Bronze (foudre)',
                    'Cuivre (acide)', 'Airain (feu)',
                ],
            ],
        ],
    ];

    /**
     * La langue supplementaire que la race ou la sous-race ACCORDE.
     *
     * « Vous parlez, lisez et ecrivez une langue supplementaire de votre
     * choix » : le document le dit au JOUEUR, et le MJ la posait sans
     * demander (constate le 8 decembre 2026 : « Nain » inscrit d'office
     * sur un haut-elfe). Les listes sont RECOPIEES du pack et verifiees
     * par le test de fidelite, comme les bonus de race : l'humain a
     * l'elfe en option, le demi-elfe et le haut-elfe non, ils le parlent
     * deja.
     *
     * @var array<string, list<string>>
     */
    public const LANGUE_PAR_RACE = [
        'humain' => [
            'Nain', 'Elfe', 'Géant', 'Gnome', 'Gobelin', 'Halfelin', 'Orc',
            'Abyssal', 'Céleste', 'Draconique', 'Profond', 'Infernal',
            'Primordial', 'Sylvain', 'Commun des profondeurs',
        ],
        'demi-elfe' => [
            'Nain', 'Géant', 'Gnome', 'Gobelin', 'Halfelin', 'Orc',
            'Abyssal', 'Céleste', 'Draconique', 'Profond', 'Infernal',
            'Primordial', 'Sylvain', 'Commun des profondeurs',
        ],
    ];

    /** @var array<string, list<string>> */
    public const LANGUE_PAR_SOUS_RACE = [
        'haut-elfe' => [
            'Nain', 'Géant', 'Gnome', 'Gobelin', 'Halfelin', 'Orc',
            'Abyssal', 'Céleste', 'Draconique', 'Profond', 'Infernal',
            'Primordial', 'Sylvain', 'Commun des profondeurs',
        ],
    ];

    /**
     * Les langues qu'une race ou une sous-race donnee offre au choix,
     * vide si aucune. La sous-race l'emporte : c'est elle qui porte le
     * trait chez le haut-elfe.
     *
     * @return list<string>
     */
    public static function languesOffertes(string $race, string $sousRace = ''): array
    {
        $race = FicheDnd5e::normaliserLeNom($race);
        $sousRace = FicheDnd5e::normaliserLeNom($sousRace);

        return self::LANGUE_PAR_SOUS_RACE[$sousRace]
            ?? self::LANGUE_PAR_RACE[$race]
            ?? [];
    }

    /**
     * Ce que chaque race implique en jeu, en une phrase.
     *
     * Le bonus chiffre est deja affiche a cote du nom ; la phrase dit le
     * reste, ce que les chiffres ne montrent pas : vision dans le noir,
     * resistances, chance du halfelin. Aides au choix, pas des regles.
     */
    public const DESCRIPTIONS_RACES = [
        'nain' => 'Robuste, taillé pour la mine et la guerre : voit dans le noir, résiste au poison.',
        'elfe' => 'Gracieux, sens aiguisés, ne dort qu\'à moitié : voit dans le noir, résiste au charme.',
        'halfelin' => 'Petit, discret et chanceux : relance les 1 au dé. Brave malgré sa taille.',
        'humain' => 'Le polyvalent : +1 partout, à l\'aise dans toutes les classes.',
        'drakeide' => 'Descendant des dragons : un souffle élémentaire, et de la prestance.',
        'gnome' => 'Petit, vif, curieux de tout : rusé face à la magie, voit dans le noir.',
        'demi-elfe' => 'Entre deux mondes : charismatique, doué en tout ce qu\'il choisit, résiste au charme.',
        'demi-orc' => 'Puissant et tenace : reste debout là où un autre tombe, critiques dévastateurs.',
        'tieffelin' => 'Sang infernal : résiste au feu, un peu de magie innée. Inquiétant, fascinant.',
    ];

    /**
     * Ce que chaque classe implique en jeu, en une phrase.
     *
     * Le joueur choisit sa classe pour toute la campagne, souvent sans
     * connaitre le jeu : un nom seul (« occultiste ») ne dit ni ce qu'on y
     * fait ni la place qu'on tient dans le groupe. Ce sont des aides au
     * choix, pas des regles : les regles, elles, vivent dans le pack.
     */
    public const DESCRIPTIONS_CLASSES = [
        'barbare' => 'Guerrier porté par la rage : encaisse énormément et frappe fort. Attaquant de première ligne.',
        'barde' => 'Musicien touche-à-tout : sa magie inspire les alliés et embrouille les ennemis. Soutien, à l\'aise partout où l\'on parle.',
        'clerc' => 'Serviteur d\'un dieu : soigne, protège, repousse les morts-vivants. Le soutien le plus solide, capable de tenir la mêlée.',
        'druide' => 'Gardien de la nature : se change en bête et commande aux éléments. Polyvalent, entre magie et mêlée.',
        'guerrier' => 'Maître des armes et des armures : simple, solide, efficace. Attaquant de première ligne, le plus direct à jouer.',
        'moine' => 'Combattant à mains nues, rapide et mobile : enchaîne les coups, esquive beaucoup. Attaquant agile mais peu protégé.',
        'paladin' => 'Chevalier lié par un serment : frappe fort et soigne un peu. Première ligne charismatique, entre guerrier et clerc.',
        'rodeur' => 'Chasseur des terres sauvages : arc, pistage, un peu de magie. Attaquant à distance et éclaireur du groupe.',
        'roublard' => 'Discret et précis : crochète, espionne, frappe là où ça fait mal. Gros dégâts sournois, hors de la mêlée.',
        'ensorceleur' => 'Magie innée, dans le sang : moins de sorts que le magicien, mais il les plie à sa volonté. Attaquant magique.',
        'occultiste' => 'A pactisé avec une entité : peu de sorts mais vite rechargés, et des pouvoirs étranges. Attaquant magique endurant.',
        'magicien' => 'Érudit des arcanes : le plus grand choix de sorts du jeu. Très puissant, très fragile, à protéger.',
    ];

    /**
     * Ce que chaque alignement implique en jeu, en une phrase.
     *
     * L'alignement n'a aucun effet chiffre : il guide la maniere dont le MJ
     * joue le monde face au personnage, et rappelle au joueur sa ligne de
     * conduite. Dire cela AVANT le choix evite le malentendu classique, un
     * joueur qui croit choisir un bonus quand il choisit un caractere.
     */
    public const DESCRIPTIONS_ALIGNEMENTS = [
        'Loyal Bon' => 'Fait le bien dans le respect des règles et de la parole donnée. Le chevalier : fiable, parfois rigide.',
        'Neutre Bon' => 'Fait le bien, avec ou sans les règles. Le bienveillant sans dogme.',
        'Chaotique Bon' => 'Fait le bien à sa manière, au mépris des lois. Le hors-la-loi au grand cœur.',
        'Loyal Neutre' => 'L\'ordre et la parole avant tout, pour le meilleur comme pour le pire. Le juge.',
        'Neutre' => 'L\'équilibre, ou simplement ses propres affaires. Ni héros, ni vilain.',
        'Chaotique Neutre' => 'Sa liberté avant tout : imprévisible, sans être malveillant.',
        'Loyal Mauvais' => 'Prend ce qu\'il veut par les règles : méthodique, sans pitié. Le tyran.',
        'Neutre Mauvais' => 'Son intérêt, sans scrupule ni loyauté.',
        'Chaotique Mauvais' => 'Violence et caprice. Difficile à tenir en groupe : parlez-en à la table avant.',
    ];

    /**
     * Les ambiances proposees, en choix fermes.
     *
     * La reponse part au MJ avec le reste du brief : elle teinte la fiche
     * et la campagne. Un champ libre invitait des reponses que personne ne
     * sait honorer ; une liste dit ce que le jeu sait faire.
     */
    public const AMBIANCES = [
        'Héroïque et épique',
        'Donjons et exploration',
        'Intrigue et enquête',
        'Sombre et horrifique',
        'Guerre et batailles',
        'Légère et humoristique',
    ];

    public function __construct(
        private readonly DiceRoller $des,
    ) {}

    /**
     * Les questions posees au joueur, avec leurs choix proposes.
     *
     * La race et la classe sont les seules a effet CHIFFRE : bonus de
     * caracteristiques, de de vie, sauvegardes maitrisees. Le reste nourrit
     * le recit.
     *
     * @return array<string, mixed>
     */
    public function questions(): array
    {
        return [
            'races' => array_map(
                static function (string $nom, array $r): array {
                    $sousRaces = array_filter(
                        FicheDnd5e::SOUS_RACES,
                        static fn (array $sr): bool => $sr['race'] === $nom,
                    );

                    return [
                        'nom' => ucfirst($nom),
                        'bonus' => self::bonusLisible($r['bonus']),
                        'description' => self::DESCRIPTIONS_RACES[$nom],
                        // Le bonus d'une sous-race s'AJOUTE a celui de la
                        // race : le joueur doit voir ce que son choix pese.
                        'sous_races' => array_map(
                            static fn (string $s, array $sr): array => [
                                'nom' => ucfirst($s),
                                'bonus' => self::bonusLisible($sr['bonus']),
                            ],
                            array_keys($sousRaces),
                            array_values($sousRaces),
                        ),
                    ];
                },
                array_keys(FicheDnd5e::RACES),
                FicheDnd5e::RACES,
            ),
            'classes' => array_map(
                static fn (string $nom, array $c): array => [
                    'nom' => ucfirst($nom),
                    'de_de_vie' => 'd'.$c['de'],
                    'sauvegardes' => array_map(
                        static fn (string $s): string => FicheDnd5e::ABREVIATIONS[$s],
                        $c['sauvegardes'],
                    ),
                    'description' => self::DESCRIPTIONS_CLASSES[$nom],
                ],
                array_keys(FicheDnd5e::CLASSES),
                FicheDnd5e::CLASSES,
            ),
            // Les noms restent ceux de la fiche, seule source des neuf
            // alignements ; un test impose que chacun garde sa phrase.
            'alignements' => array_map(
                static fn (string $nom): array => [
                    'nom' => $nom,
                    'description' => self::DESCRIPTIONS_ALIGNEMENTS[$nom],
                ],
                FicheDnd5e::ALIGNEMENTS,
            ),
            'ambiances' => self::AMBIANCES,
            // Le tirage est annonce AVANT d'etre fait : le joueur doit
            // savoir a quoi il s'engage, et qu'il n'y aura pas de relance.
            'tirage' => [
                'expression' => self::EXPRESSION,
                'jets' => self::JETS,
                'explication' => 'Six fois quatre dés à six faces, dont on retire '
                    .'le plus faible. La somme fait votre capital de points, à '
                    .'répartir comme bon vous semble entre les caractéristiques, '
                    .'ou à confier au maître du jeu. Les dés sont lancés par le '
                    .'serveur, une seule fois : il n\'y a pas de relance.',
            ],
            // Les competences et les choix de classe appartiennent au
            // JOUEUR (« Choisissez... », regles de chaque classe) : l'ecran
            // les demande une fois la classe choisie. Les libelles viennent
            // de la fiche, le navigateur ne recopie rien.
            'competences' => [
                'libelles' => array_intersect_key(
                    FicheDnd5e::LIBELLES,
                    FicheDnd5e::COMPETENCES,
                ),
                // L'effet de chaque competence, visible AVANT de cocher :
                // une infobulle au survol n'existe pas au doigt.
                'aides' => self::AIDES_COMPETENCES,
                'par_classe' => self::COMPETENCES_PAR_CLASSE,
                // Le bonus de maitrise du niveau 1 : c'est LA reponse a
                // « qu'est-ce que ca change ? », et elle s'affiche sur
                // chaque carte. Le serveur le calcule par niveau, l'ecran
                // ne recopie pas sa table.
                'bonus_maitrise' => FicheDnd5e::bonusDeMaitrise(1),
            ],
            'metiers_suggeres' => self::METIERS_SUGGERES,
            'motivations_suggerees' => self::MOTIVATIONS_SUGGEREES,
            'choix_par_classe' => self::CHOIX_PAR_CLASSE,
            // La langue supplementaire appartient au joueur comme les
            // competences : l'ecran la demande quand la race ou la
            // sous-race l'accorde, au lieu de laisser le MJ la poser.
            'langue_supplementaire' => [
                'libelle' => 'Langue supplémentaire',
                'question' => 'Quelle langue supplémentaire parlez-vous ?',
                'aide' => 'Votre peuple vous donne une langue de plus, à votre '
                    .'choix : vous la parlez, la lisez et l\'écrivez.',
                'par_race' => self::LANGUE_PAR_RACE,
                'par_sous_race' => self::LANGUE_PAR_SOUS_RACE,
            ],
            // Ce qu'il faut a l'ecran de repartition : les bornes, et les
            // libelles accentues des six caracteristiques, que le navigateur
            // ne doit pas recopier.
            'repartition' => [
                'min' => self::REPARTITION_MIN,
                'max' => self::REPARTITION_MAX,
                'caracteristiques' => array_intersect_key(
                    FicheDnd5e::LIBELLES,
                    array_flip(FicheDnd5e::CARACTERISTIQUES),
                ),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function regles(): array
    {
        return [
            // Trois choix RESTENT au joueur, et ne se deleguent pas :
            // la race, la classe et le genre (demande de Cedric, 8 decembre
            // 2026, qui revient sur la delegation totale du 6). Ce sont les
            // trois qui disent QUI l'on incarne : les deux premiers portent
            // les effets chiffres, le troisieme decide du nom, de la
            // description et de la facon dont le recit parle du personnage.
            // Tout le reste se delegue ou se laisse vide, et le brief le
            // marque AU CHOIX DU MJ.
            'race' => ['required', 'string', 'max:60'],
            'sous_race' => ['nullable', 'string', 'max:60'],
            'classe' => ['required', 'string', 'max:60'],
            'genre' => ['required', 'in:homme,femme'],
            'historique' => ['nullable', 'string', 'max:120'],
            'alignement' => ['nullable', 'string', 'max:60'],
            'nom' => ['nullable', 'string', 'max:60'],
            'motivation' => ['nullable', 'string', 'max:120'],
            'ambiance' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1500'],
            // Le bon nombre et la bonne liste dependent de la classe :
            // c'est `refus()` qui les verifie, la ou la classe est connue.
            'competences' => ['nullable', 'array', 'max:6'],
            'competences.*' => ['string', 'max:40'],
            'ennemi_jure' => ['nullable', 'string', 'max:80'],
            'terrain' => ['nullable', 'string', 'max:40'],
            'style_de_combat' => ['nullable', 'string', 'max:40'],
            'ancetre_draconique' => ['nullable', 'string', 'max:40'],
            'langue_supplementaire' => ['nullable', 'string', 'max:40'],
        ];
    }

    /**
     * Un refus argumente, ou null.
     *
     * Refuse AVANT l'appel : une race ou une classe hors du SRD ferait
     * payer une fiche batie sur des chiffres que le serveur ne saurait pas
     * appliquer. La phrase dit laquelle, et ce qui existe.
     *
     * Le CHAMP accompagne la phrase : attache au mauvais champ, le message
     * ne s'affiche nulle part et le formulaire refuse de partir sans dire
     * pourquoi.
     *
     * @param  array<string, mixed>  $reponses
     * @return array{champ: string, message: string}|null
     */
    public function refus(array $reponses): ?array
    {
        $race = FicheDnd5e::normaliserLeNom((string) ($reponses['race'] ?? ''));
        $sousRace = FicheDnd5e::normaliserLeNom((string) ($reponses['sous_race'] ?? ''));

        // Race vide : elle est DELEGUEE au MJ, et tout ce qui en depend
        // doit l'etre aussi. Une sous-race orpheline ne se verifie pas.
        if ($race === '' && $sousRace !== '') {
            return ['champ' => 'sous_race', 'message' => 'Une sous-race ne se vérifie '
                .'qu\'avec sa race : choisissez-la, ou laissez les deux au maître du jeu.'];
        }

        if ($race !== '' && ! isset(FicheDnd5e::RACES[$race])) {
            return ['champ' => 'race', 'message' => 'Ce document ne connaît que neuf races : '
                .$this->enumerer(array_keys(FicheDnd5e::RACES)).'.'];
        }

        if ($sousRace !== '') {
            $connue = FicheDnd5e::SOUS_RACES[$sousRace] ?? null;

            if ($connue === null) {
                return ['champ' => 'sous_race', 'message' => 'Sous-race inconnue. '
                    .'Celles du document : '
                    .$this->enumerer(array_keys(FicheDnd5e::SOUS_RACES)).'.'];
            }

            // Un haut-elfe nain n'existe pas, et ses bonus seraient ceux de
            // deux peuples a la fois.
            if ($connue['race'] !== $race) {
                return ['champ' => 'sous_race', 'message' => 'La sous-race « '
                    .ucfirst($sousRace).' » appartient aux '
                    .ucfirst($connue['race']).'s, pas aux '.ucfirst($race).'s.'];
            }
        }

        // La langue supplementaire depend de la race comme les competences
        // dependent de la classe : sans race, elle ne se verifie pas, et
        // toutes les races ne l'accordent pas.
        $langue = trim((string) ($reponses['langue_supplementaire'] ?? ''));

        if ($langue !== '') {
            if ($race === '') {
                return ['champ' => 'langue_supplementaire', 'message' => 'La langue '
                    .'supplémentaire dépend de la race : choisissez-la d\'abord, ou '
                    .'laissez les deux au maître du jeu.'];
            }

            $offertes = self::languesOffertes($race, $sousRace);

            if ($offertes === []) {
                return ['champ' => 'langue_supplementaire', 'message' => 'Ce peuple ne '
                    .'donne pas de langue supplémentaire au choix dans ce document.'];
            }

            if (! in_array($langue, $offertes, true)) {
                return ['champ' => 'langue_supplementaire', 'message' => 'La langue « '
                    .$langue.' » n\'est pas offerte à ce peuple. Au choix : '
                    .$this->enumerer($offertes).'.'];
            }
        }

        $classe = FicheDnd5e::normaliserLeNom((string) ($reponses['classe'] ?? ''));

        // Classe vide : deleguee. Mais des competences ou un choix de
        // classe sans classe ne se verifient pas, et seraient appliques a
        // une classe que le joueur n'a pas choisie.
        if ($classe === '') {
            $choisies = array_filter(array_map(
                static fn (mixed $c): string => trim((string) $c),
                (array) ($reponses['competences'] ?? []),
            ), static fn (string $c): bool => $c !== '');

            if ($choisies !== []) {
                return ['champ' => 'competences', 'message' => 'Les compétences dépendent '
                    .'de la classe : choisissez-la d\'abord, ou laissez les deux au maître du jeu.'];
            }

            foreach (['ennemi_jure', 'terrain', 'style_de_combat', 'ancetre_draconique'] as $champ) {
                if (trim((string) ($reponses[$champ] ?? '')) !== '') {
                    return ['champ' => $champ, 'message' => 'Ce choix dépend de la classe : '
                        .'choisissez-la d\'abord, ou laissez les deux au maître du jeu.'];
                }
            }

            return null;
        }

        if (! isset(FicheDnd5e::CLASSES[$classe])) {
            return ['champ' => 'classe', 'message' => 'Ce document ne connaît que '
                .'douze classes : '.$this->enumerer(array_keys(FicheDnd5e::CLASSES)).'.'];
        }

        // Les competences et les choix de classe appartiennent au joueur,
        // mais ils sont FACULTATIFS : laisses vides, meme en partie, le MJ
        // complete, et le formulaire a demande confirmation avant l'envoi.
        // Seul un choix HORS LISTE est refuse : il donnerait une maitrise
        // que la classe n'offre pas.
        $attendu = self::COMPETENCES_PAR_CLASSE[$classe];
        $choisies = array_values(array_filter(array_map(
            static fn (mixed $c): string => FicheDnd5e::normaliserLeNom(trim((string) $c)),
            (array) ($reponses['competences'] ?? []),
        ), static fn (string $c): bool => $c !== ''));

        if (count($choisies) > $attendu['nombre']) {
            return ['champ' => 'competences', 'message' => sprintf(
                'Un %s maîtrise %d compétences au départ : retirez-en.',
                $classe,
                $attendu['nombre'],
            )];
        }

        $permises = $attendu['parmi'] === []
            ? array_keys(FicheDnd5e::COMPETENCES)
            : $attendu['parmi'];

        foreach ($choisies as $competence) {
            if (! in_array($competence, $permises, true)) {
                return ['champ' => 'competences', 'message' => 'La compétence « '
                    .$competence.' » n\'est pas offerte à cette classe. Au choix : '
                    .$this->enumerer($permises).'.'];
            }
        }

        if (count(array_unique($choisies)) !== count($choisies)) {
            return ['champ' => 'competences', 'message' => 'Chaque compétence ne se choisit qu\'une fois.'];
        }

        foreach (self::CHOIX_PAR_CLASSE[$classe] ?? [] as $choix) {
            $valeur = trim((string) ($reponses[$choix['cle']] ?? ''));

            if ($valeur !== '' && ! in_array($valeur, $choix['options'], true)) {
                return ['champ' => $choix['cle'], 'message' => $choix['libelle']
                    .' : « '.$valeur.' » n\'est pas une option de cette classe.'];
            }
        }

        return null;
    }

    /**
     * Les six jets, lances une fois pour toutes.
     *
     * Le bonus de race entre dans le tirage et non dans la fiche : il est
     * fige au meme moment que les des, et la normalisation l'applique sans
     * jamais le redemander a l'IA.
     *
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirer(array $reponses): array
    {
        $valeurs = [];
        $detail = [];

        for ($i = 0; $i < self::JETS; $i++) {
            $jet = $this->des->lancer(self::EXPRESSION);

            $valeurs[] = $jet->total;
            $detail[] = [
                'gardes' => $jet->des(),
                'ecarte' => $jet->desEcartes()[0] ?? null,
                'total' => $jet->total,
            ];
        }

        // Rangees de la plus haute a la plus basse : c'est ainsi qu'un
        // joueur les lit, et que l'IA les repartira.
        rsort($valeurs);

        return [
            'valeurs' => $valeurs,
            'jets' => $detail,
            'bonus_race' => FicheDnd5e::bonusDeRace(
                (string) ($reponses['race'] ?? ''),
                (string) ($reponses['sous_race'] ?? ''),
            ),
            'classe' => FicheDnd5e::classe((string) ($reponses['classe'] ?? '')),
        ];
    }

    /**
     * Le meme tirage, rejoue pour une retouche.
     *
     * Les des ne bougent pas. Ce qui peut bouger, c'est ce que la REPONSE
     * du joueur commande : il a pu corriger sa race entre-temps, et les
     * bonus doivent suivre son choix, pas le precedent.
     *
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function rejouer(array $tirage, array $reponses): array
    {
        return [
            ...$tirage,
            'bonus_race' => FicheDnd5e::bonusDeRace(
                (string) ($reponses['race'] ?? ''),
                (string) ($reponses['sous_race'] ?? ''),
            ),
            'classe' => FicheDnd5e::classe((string) ($reponses['classe'] ?? '')),
        ];
    }

    /**
     * Ce que l'ecran de creation montre du tirage.
     *
     * Les vingt-quatre des, ecartes compris : un « 14 » sorti de 4d6 ne se
     * verifie pas sans voir les quatre des.
     *
     * @param  array<string, mixed>  $tirage
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function tirageAffiche(array $tirage, array $reponses): array
    {
        $valeurs = array_map('intval', (array) data_get($tirage, 'valeurs', []));

        return [
            'valeurs' => $valeurs,
            'jets' => array_values((array) data_get($tirage, 'jets', [])),
            'expression' => self::EXPRESSION,
            // La somme des jets : c'est elle que le joueur repartit, les
            // valeurs une a une ne sont plus que le detail verifiable.
            'capital' => array_sum($valeurs),
            'bonusRace' => self::bonusLisible(
                (array) data_get($tirage, 'bonus_race', []),
            ),
            // Le meme bonus, caracteristique par caracteristique : l'ecran
            // de repartition l'affiche a cote de chaque ligne, pour qu'on
            // place ses points en voyant ou la race ajoute les siens.
            'bonusParCarac' => array_map('intval', (array) data_get($tirage, 'bonus_race', [])),
            // La repartition deja envoyee, pour la reafficher telle quelle.
            'repartition' => (array) ($reponses['repartition'] ?? []) ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $reponses
     * @return array<string, mixed>
     */
    public function nettoyer(array $reponses): array
    {
        $propres = [];

        foreach ([...self::CHAMPS, 'description' => 1500] as $champ => $longueur) {
            $valeur = trim((string) ($reponses[$champ] ?? ''));

            if ($valeur !== '') {
                $propres[$champ] = mb_substr($valeur, 0, $longueur);
            }
        }

        // Les competences sont une LISTE : le moule des chaines les
        // reduirait a « Array », comme les talents de l'autre jeu.
        $competences = array_values(array_filter(
            array_map(
                static fn (mixed $c): string => FicheDnd5e::normaliserLeNom(mb_substr(trim((string) $c), 0, 40)),
                (array) ($reponses['competences'] ?? []),
            ),
            static fn (string $c): bool => $c !== '',
        ));

        if ($competences !== []) {
            $propres['competences'] = array_slice(array_unique($competences), 0, 6);
        }

        return $propres;
    }

    /**
     * « +2 CON, +1 SAG », pour que le joueur voie ce qu'il choisit.
     *
     * @param  array<string, int>  $bonus
     */
    public static function bonusLisible(array $bonus): ?string
    {
        if ($bonus === []) {
            return null;
        }

        $morceaux = [];

        foreach ($bonus as $carac => $valeur) {
            $morceaux[] = sprintf('%+d %s', $valeur, FicheDnd5e::ABREVIATIONS[$carac] ?? $carac);
        }

        return implode(', ', $morceaux);
    }

    /**
     * @param  array<int, string>  $mots
     */
    private function enumerer(array $mots): string
    {
        return implode(', ', array_map(
            static fn (string $m): string => ucfirst($m),
            $mots,
        ));
    }
}
