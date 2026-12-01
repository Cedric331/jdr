<?php

declare(strict_types=1);

namespace App\Services\Rules;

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

        $bonus = $this->bonusDePeuple((string) ($fiche['peuple'] ?? ''));

        foreach ($bonus as $carac => $valeur) {
            $repartition[$carac] = $repartition[$carac] + $valeur;
        }

        // Maximum 20, minimum 1, apres bonus (regles, section 2).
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

        $fiche['niveau'] = max(1, (int) ($fiche['niveau'] ?? 1));
        $fiche['xp'] = max(0, (int) ($fiche['xp'] ?? 0));
        $fiche['inventaire'] = array_values((array) ($fiche['inventaire'] ?? []));
        $fiche['etats'] = array_values((array) ($fiche['etats'] ?? []));
        $fiche['sequelles'] = array_values((array) ($fiche['sequelles'] ?? []));

        return [$fiche, $corrections];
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
                        .'rations pour 3 jours, et deux ou trois objets utiles.',
                    'items' => ['type' => 'object'],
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
