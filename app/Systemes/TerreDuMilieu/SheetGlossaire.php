<?php

declare(strict_types=1);

namespace App\Systemes\TerreDuMilieu;

/**
 * Ce que chaque ligne de la fiche veut dire, en mots des REGLES.
 *
 * Rien ici n'est redige : chaque `extraits` est une citation litterale de
 * `docs/regles.md`, et un test le verifie fragment par fragment. Les regles
 * sont etablies et ne se reinterpretent pas ; une glose approximative dans
 * une infobulle serait une reinterpretation qui ne dit pas son nom, et le
 * joueur n'aurait aucun moyen de savoir qu'il lit autre chose que la regle.
 *
 * Les citations sont volontairement courtes : une infobulle qui demande
 * d'etre lue en entier ne rend pas service en pleine partie.
 */
class SheetGlossaire
{
    /**
     * Les paliers d'experience (regles, section 8).
     *
     * Ils servent a dire au joueur ce qui lui reste a gagner, ce qu'une
     * citation ne peut pas faire : le chiffre depend de son niveau.
     *
     * @var array<int, int>
     */
    public const PALIERS_XP = [1 => 0, 2 => 100, 3 => 250, 4 => 450, 5 => 700, 6 => 1000];

    /** Au-dela du dernier palier (regles, section 8). */
    public const PALIER_SUIVANT = 400;

    /**
     * @var array<string, array{titre: string, section: string, extraits: list<string>}>
     */
    public const TERMES = [
        'force' => [
            'titre' => 'Force',
            'section' => '2. Création du personnage',
            'extraits' => ['Frapper au corps à corps, infliger des dégâts, soulever, briser'],
        ],
        'endurance' => [
            'titre' => 'Endurance',
            'section' => '2. Création du personnage',
            'extraits' => ['Points de vie, résistance à la fatigue, au poison, au froid, à la faim'],
        ],
        'dexterite' => [
            'titre' => 'Dextérité',
            'section' => '2. Création du personnage',
            'extraits' => ['Parer, esquiver, tirer à l\'arc, se faufiler, agir en premier'],
        ],
        'intelligence' => [
            'titre' => 'Intelligence',
            'section' => '2. Création du personnage',
            'extraits' => ['Planifier, comprendre, déjouer pièges et manigances, savoir'],
        ],
        'perception' => [
            'titre' => 'Perception',
            'section' => '2. Création du personnage',
            'extraits' => ['Pister, repérer une embuscade, flairer une trahison'],
        ],
        'charisme' => [
            'titre' => 'Charisme',
            'section' => '2. Création du personnage',
            'extraits' => ['Convaincre, mentir, intimider, commander'],
        ],

        'jet' => [
            'titre' => 'Comment se lit une caractéristique',
            'section' => '3. Système de jeu',
            'extraits' => [
                'Toute action risquée se résout avec 1d20 + la caractéristique utilisée, comparé à une difficulté.',
            ],
        ],

        'pv' => [
            'titre' => 'Points de vie',
            'section' => '5. Santé, survie et mort',
            'extraits' => [
                'Le personnage a 10 + Endurance points de vie (PV). À 0 PV, il meurt, définitivement.',
                'À un quart de ses PV maximum ou moins, le personnage subit −3 à tous ses jets',
            ],
        ],
        'defense' => [
            'titre' => 'Défense',
            'section' => '4. Combat',
            'extraits' => [
                '12 + Dextérité + bonus du bouclier',
                'L\'attaque touche si le total atteint la Défense de la cible.',
            ],
        ],
        'niveau' => [
            'titre' => 'Niveau',
            'section' => '8. Progression',
            'extraits' => [
                'À chaque niveau gagné : +1 à une caractéristique au choix (maximum 20) et +3 PV maximum.',
            ],
        ],
        'xp' => [
            'titre' => 'Expérience',
            'section' => '8. Progression',
            'extraits' => [
                '5 à 15 pour une action habile ou un obstacle surmonté, 10 à 30 pour un combat gagné selon sa difficulté, 30 à 100 pour une mission accomplie.',
            ],
        ],
        'argent' => [
            'titre' => 'Pièces d\'argent',
            'section' => '6. Monnaie et fortune',
            'extraits' => [
                'Une seule monnaie circule dans toute la Terre du Milieu, pour tous les peuples, Orques compris : la pièce d\'argent (pa).',
            ],
        ],

        'charge' => [
            'titre' => 'Charge portée',
            'section' => '7. Inventaire et équipement',
            'extraits' => [
                'Le personnage porte au maximum 5 + Force ÷ 2 emplacements (arrondi à l\'inférieur).',
                'Une arme, une armure ou un objet encombrant occupe 1 emplacement ; les petits objets se rangent par lots de 5 dans un emplacement. Au-delà : −3 à tous les jets.',
            ],
        ],
        'degats' => [
            'titre' => 'Dégâts',
            'section' => '4. Combat',
            'extraits' => [
                'dé de l\'arme, +2 au corps à corps si la Force est de 15 ou plus, moins la protection de l\'armure de la cible (minimum 1)',
            ],
        ],
        'protection' => [
            'titre' => 'Protection',
            'section' => '4. Combat',
            'extraits' => [
                'moins la protection de l\'armure de la cible (minimum 1)',
            ],
        ],
        'solidite' => [
            'titre' => 'Solidité',
            'section' => '7. Inventaire et équipement',
            'extraits' => [
                'Une arme ou une armure perd 1 point de solidité à chaque échec critique de son porteur, et 1 point par coup critique reçu ou par coup de 10 dégâts ou plus. À 0, l\'objet est brisé et inutilisable.',
            ],
        ],
    ];

    /**
     * Le glossaire tel que la fiche le recoit.
     *
     * @return array<string, array{titre: string, section: string, texte: string}>
     */
    public static function pourLaFiche(): array
    {
        $glossaire = [];

        foreach (self::TERMES as $cle => $terme) {
            $glossaire[$cle] = [
                'titre' => $terme['titre'],
                'section' => $terme['section'],
                'texte' => implode(' ', $terme['extraits']),
            ];
        }

        return $glossaire;
    }

    /**
     * L'experience qu'il reste a gagner avant le niveau suivant.
     *
     * Rend null au-dela de ce que la table des regles couvre explicitement
     * pour les premiers niveaux : le +400 par niveau prend alors le relais.
     */
    public static function prochainPalier(int $niveau): int
    {
        return self::PALIERS_XP[$niveau + 1]
            ?? self::PALIERS_XP[count(self::PALIERS_XP)] + self::PALIER_SUIVANT * ($niveau + 1 - count(self::PALIERS_XP));
    }
}
