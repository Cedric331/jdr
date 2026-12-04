<?php

declare(strict_types=1);

namespace App\Systemes\Dnd5e;

/**
 * Ce que chaque ligne de la fiche de D&D veut dire, en mots du DOCUMENT.
 *
 * Meme discipline que pour la Terre du Milieu, et pour la meme raison :
 * rien ici n'est redige. Chaque `extraits` est une citation litterale du
 * pack, et un test lit les donnees pour la verifier fragment par fragment.
 * Une glose approximative dans une infobulle serait une reinterpretation
 * qui ne dit pas son nom, et le joueur n'aurait aucun moyen de savoir qu'il
 * lit autre chose que la regle.
 *
 * Trois choses echappent a la citation, et c'est assume : le BONUS DE
 * MAITRISE, qui depend du niveau et qu'aucune phrase ne porte telle quelle,
 * la PERCEPTION PASSIVE, qui est un calcul, et les SAUVEGARDES CONTRE LA
 * MORT, dont le document parle dans un chapitre de regles et non dans une
 * fiche de donnees.
 */
class GlossaireDnd5e
{
    /**
     * @var array<string, array{titre: string, section: string, extraits: list<string>}>
     */
    public const TERMES = [
        'force' => [
            'titre' => 'Force',
            'section' => 'Caractéristiques',
            'extraits' => ['La Force détermine la puissance physique, l’entrainement sportif'],
        ],
        'dexterite' => [
            'titre' => 'Dextérité',
            'section' => 'Caractéristiques',
            'extraits' => ['La Dextérité détermine l’agilité, les réflexes et l’équilibre.'],
        ],
        'constitution' => [
            'titre' => 'Constitution',
            'section' => 'Caractéristiques',
            'extraits' => ['La Constitution détermine la santé, l’endurance et la force vitale.'],
        ],
        'intelligence' => [
            'titre' => 'Intelligence',
            'section' => 'Caractéristiques',
            'extraits' => ['L’intelligence détermine l’acuité mentale, la précision de la mémoire'],
        ],
        'sagesse' => [
            'titre' => 'Sagesse',
            'section' => 'Caractéristiques',
            'extraits' => ['La Sagesse reflète la façon dont vous êtes à l’écoute du monde autour de vous'],
        ],
        'charisme' => [
            'titre' => 'Charisme',
            'section' => 'Caractéristiques',
            'extraits' => ['Le Charisme détermine votre capacité à interagir efficacement avec les autres.'],
        ],
    ];

    /**
     * Les termes cites depuis les CHAPITRES de regles du pack.
     *
     * `TERMES` ne couvre que les six caracteristiques, qui vivent dans une
     * fiche de donnees. Tout le reste de ce qu'une fiche affiche vit dans
     * les chapitres : l'initiative, les sauvegardes, le DD des sorts. Rien
     * n'empechait de les citer, et il manquait donc des infobulles sur des
     * lignes que le joueur regarde a chaque round.
     *
     * Meme discipline, meme garantie : chaque extrait est litteral, le
     * fichier qui le porte est inscrit a cote, et un test le relit.
     *
     * @var array<string, array{titre: string, section: string, fichier: string, extraits: list<string>}>
     */
    public const REGLES = [
        'initiative' => [
            'titre' => 'Initiative',
            'section' => 'Combat',
            'fichier' => '01_regles/03_combat/01_l-ordre-du-combat.md',
            'extraits' => [
                'L’initiative détermine la séquence des tours durant un combat.',
                'chaque participant effectue un test de Dextérité pour déterminer son rang dans l’ordre d’initiative',
            ],
        ],
        'sauvegarde' => [
            'titre' => 'Jets de sauvegarde',
            'section' => 'Caractéristiques et tests',
            'fichier' => '01_regles/01_caracteristiques_et_tests/06_jets-de-sauvegarde.md',
            'extraits' => [
                'représente une tentative de résister à un sort, un piège, un poison, une maladie ou une menace de cet ordre',
                'Chaque classe octroie la maîtrise d’au moins deux jets de sauvegarde.',
            ],
        ],
        'dd_sorts' => [
            'titre' => 'DD de sauvegarde de vos sorts',
            'section' => 'Magie',
            'fichier' => '01_regles/04_magie/02_lancer-un-sort.md',
            'extraits' => [
                'Le DD à atteindre pour résister à vos sorts est égal à 8 + votre modificateur de caractéristique d’incantation + votre bonus de maîtrise',
            ],
        ],
        'attaque_sort' => [
            'titre' => 'Bonus d’attaque de sort',
            'section' => 'Magie',
            'fichier' => '01_regles/04_magie/02_lancer-un-sort.md',
            'extraits' => [
                'Le bonus d’attaque de vos attaques de sort est égal à votre modificateur de caractéristique d’incantation + votre bonus de maîtrise.',
            ],
        ],
    ];

    /**
     * Ce qui se CALCULE, et qu'aucune citation ne peut porter : le chiffre
     * depend du personnage.
     *
     * @var array<string, array{titre: string, section: string, texte: string}>
     */
    public const CALCULES = [
        'bonus_maitrise' => [
            'titre' => 'Bonus de maîtrise',
            'section' => 'Progression',
            'texte' => 'S’ajoute aux jets d’attaque, aux sauvegardes et aux '
                .'compétences maîtrisées. +2 du niveau 1 au 4, puis +1 tous les '
                .'quatre niveaux, jusqu’à +6 au niveau 17.',
        ],
        'perception_passive' => [
            'titre' => 'Perception passive',
            'section' => 'Tests de caractéristique',
            'texte' => '10 + votre modificateur de Perception. C’est le score '
                .'contre lequel se joue la Discrétion de ce qui se cache, sans '
                .'que vous ayez à lancer un dé.',
        ],
        'ca' => [
            'titre' => 'Classe d’armure',
            'section' => 'Combat',
            'texte' => 'Le score qu’une attaque doit atteindre pour vous toucher. '
                .'Elle vient de votre armure, de votre Dextérité et de votre '
                .'bouclier.',
        ],
        'pv' => [
            'titre' => 'Points de vie',
            'section' => 'Combat',
            'texte' => 'À 0 point de vie vous tombez inconscient, vous ne mourez '
                .'pas : il faut trois sauvegardes contre la mort ratées, ou un '
                .'coup dont les dégâts restants dépassent votre maximum.',
        ],
        'pv_temporaires' => [
            'titre' => 'Points de vie temporaires',
            'section' => 'Combat',
            'texte' => 'Ils absorbent les dégâts en premier, ne se cumulent pas '
                .'(on garde le plus élevé) et ne se soignent pas.',
        ],
        'des_de_vie' => [
            'titre' => 'Dés de vie',
            'section' => 'Repos',
            'texte' => 'Un par niveau. Un repos court permet d’en dépenser pour '
                .'récupérer des points de vie ; un repos long en rend la moitié.',
        ],
        'emplacements' => [
            'titre' => 'Emplacements de sorts',
            'section' => 'Magie',
            'texte' => 'Lancer un sort consomme un emplacement de son rang ou '
                .'d’un rang supérieur. Un repos long les rend tous.',
        ],
        'concentration' => [
            'titre' => 'Concentration',
            'section' => 'Magie',
            'texte' => 'Un seul sort à la fois. Subir des dégâts impose une '
                .'sauvegarde de Constitution pour la conserver.',
        ],
        'epuisement' => [
            'titre' => 'Épuisement',
            'section' => 'États',
            'texte' => 'Six niveaux cumulatifs : désavantage aux tests, vitesse '
                .'divisée par deux, désavantage aux attaques et sauvegardes, '
                .'points de vie maximum divisés par deux, vitesse nulle, puis la '
                .'mort.',
        ],
    ];

    /**
     * @return array<string, array{titre: string, section: string, texte: string}>
     */
    public static function pourLaFiche(): array
    {
        $glossaire = [];

        foreach ([...self::TERMES, ...self::REGLES] as $cle => $terme) {
            $glossaire[$cle] = [
                'titre' => $terme['titre'],
                'section' => $terme['section'],
                'texte' => implode(' ', $terme['extraits']),
            ];
        }

        return [...$glossaire, ...self::CALCULES];
    }
}
