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
                static fn (string $nom, array $r): array => [
                    'nom' => ucfirst($nom),
                    'bonus' => self::bonusLisible($r['bonus']),
                    'sous_races' => array_map(
                        static fn (string $s): string => ucfirst($s),
                        array_keys(array_filter(
                            FicheDnd5e::SOUS_RACES,
                            static fn (array $sr): bool => $sr['race'] === $nom,
                        )),
                    ),
                ],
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
                ],
                array_keys(FicheDnd5e::CLASSES),
                FicheDnd5e::CLASSES,
            ),
            'alignements' => FicheDnd5e::ALIGNEMENTS,
            // Le tirage est annonce AVANT d'etre fait : le joueur doit
            // savoir a quoi il s'engage, et qu'il n'y aura pas de relance.
            'tirage' => [
                'expression' => self::EXPRESSION,
                'jets' => self::JETS,
                'explication' => 'Six fois quatre dés à six faces, dont on retire '
                    .'le plus faible. Les dés sont lancés par le serveur, une '
                    .'seule fois : une retouche rejoue l\'interprétation sur les '
                    .'mêmes valeurs.',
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
        return [
            'valeurs' => array_map('intval', (array) data_get($tirage, 'valeurs', [])),
            'jets' => array_values((array) data_get($tirage, 'jets', [])),
            'expression' => self::EXPRESSION,
            'bonusRace' => self::bonusLisible(
                (array) data_get($tirage, 'bonus_race', []),
            ),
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
