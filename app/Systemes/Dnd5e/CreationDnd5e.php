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
        'historique' => 120,
        'alignement' => 60,
        'nom' => 60,
        'motivation' => 120,
        'ambiance' => 120,
    ];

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
            'race' => ['required', 'string', 'max:60'],
            'sous_race' => ['nullable', 'string', 'max:60'],
            'classe' => ['required', 'string', 'max:60'],
            'historique' => ['nullable', 'string', 'max:120'],
            'alignement' => ['nullable', 'string', 'max:60'],
            'nom' => ['nullable', 'string', 'max:60'],
            'motivation' => ['nullable', 'string', 'max:120'],
            'ambiance' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1500'],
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

        if (! isset(FicheDnd5e::RACES[$race])) {
            return ['champ' => 'race', 'message' => 'Ce document ne connaît que neuf races : '
                .$this->enumerer(array_keys(FicheDnd5e::RACES)).'.'];
        }

        $sousRace = FicheDnd5e::normaliserLeNom((string) ($reponses['sous_race'] ?? ''));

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

        $classe = FicheDnd5e::normaliserLeNom((string) ($reponses['classe'] ?? ''));

        if (! isset(FicheDnd5e::CLASSES[$classe])) {
            return ['champ' => 'classe', 'message' => 'Ce document ne connaît que '
                .'douze classes : '.$this->enumerer(array_keys(FicheDnd5e::CLASSES)).'.'];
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
