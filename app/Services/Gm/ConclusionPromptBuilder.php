<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\CharacterKind;
use App\Enums\ChronicleFate;
use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;
use App\Services\Ai\TokenEstimator;
use App\Systemes\Registre;
use RuntimeException;

/**
 * Assemble le prompt de l'epilogue.
 *
 * Un seul appel, le dernier de la partie. Il fait deux choses d'un coup, et
 * c'est voulu : il ecrit la fin que la table va lire, et il dicte ce que
 * chaque personnage laisse derriere lui. Demander la Chronique dans un
 * second appel la ferait payer deux fois, pour un texte que le MJ vient
 * justement d'ecrire.
 *
 * Il reutilise le bloc systeme des tours : le prefixe est deja en cache a
 * ce moment de la seance, et l'epilogue le relit au lieu de le reecrire.
 */
class ConclusionPromptBuilder
{
    public const SORTIE = 'conclure_partie';

    /**
     * Un epilogue est plus long qu'un tour, et c'est le dernier. 12 000
     * comme la fiche et l'ouverture (9 decembre 2026) : la reflexion de la
     * generation 5.5 se decompte de ce plafond, et une fiche a ete coupee
     * a 6 000 pile au marathon. Un plafond n'est pas un quota.
     */
    public const MAX_TOKENS = 12000;

    public function __construct(
        private readonly TokenEstimator $estimateur,
        private readonly ContextBuilder $contextes,
        private readonly Registre $systemes,
    ) {}

    public function construire(Campaign $campagne, string $motif): PromptContext
    {
        $modele = $campagne->modeleNarration();

        if ($modele === null) {
            throw new RuntimeException(
                'Aucun modele de narration actif. Activez-en un dans l\'administration.'
            );
        }

        $systeme = $this->contextes->blocSystemePublic($campagne)
            ."\n\n".$this->consignesDeConclusion();

        $demande = $this->blocDemande($campagne, $motif);

        $tokens = [
            'outils' => $this->estimateur->estimer(json_encode($this->outils()) ?: ''),
            'systeme' => $this->estimateur->estimer($systeme),
            'demande' => $this->estimateur->estimer($demande),
        ];

        $cachable = $modele->min_cacheable_tokens <= $tokens['outils'] + $tokens['systeme'];

        return new PromptContext(
            blocs: [
                PromptBlock::systeme('systeme', $systeme, cachable: $cachable, ttl: '5m'),
                PromptBlock::utilisateur('demande', $demande),
            ],
            outils: $this->outils(),
            modele: $modele,
            maxTokens: self::MAX_TOKENS,
            cacheTtl: '5m',
            promptVersion: 'conclusion:'.substr(md5($systeme), 0, 12),
            tokensParBloc: $tokens,
            sortie: self::SORTIE,
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function outils(): array
    {
        return [[
            'name' => self::SORTIE,
            'description' => 'Enregistre l\'epilogue et ce que chaque personnage '
                .'laisse au monde. C\'est ta seule sortie, et la derniere de '
                .'cette partie.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'narration' => [
                        'type' => 'string',
                        'description' => 'L\'epilogue, lu par toute la table. Ferme '
                            .'l\'histoire : ce qu\'il advient de chacun, ce que leur '
                            .'passage laisse derriere lui. Ne pose aucune question, '
                            .'personne ne repondra.',
                    ],
                    'chronique' => [
                        'type' => 'array',
                        'description' => 'Une entree par personnage joueur, pour la '
                            .'Chronique du monde : ce qui reste vrai pour les parties '
                            .'suivantes, meme avec d\'autres joueurs. Reste factuel et '
                            .'COURT, ces lignes seront relues telles quelles.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'personnage' => ['type' => 'string'],
                                'faits' => [
                                    'type' => 'string',
                                    'description' => 'Ce qu\'il a accompli, en deux phrases '
                                        .'au plus.',
                                ],
                                'changements_du_monde' => [
                                    'type' => 'string',
                                    'description' => 'Ce que le monde garde de son passage : '
                                        .'un pont brule, un seigneur mort, une route devenue '
                                        .'sure. Une phrase, ou rien.',
                                ],
                                'sort' => [
                                    'type' => 'string',
                                    'enum' => array_map(
                                        fn (ChronicleFate $sort) => $sort->value,
                                        ChronicleFate::cases(),
                                    ),
                                ],
                            ],
                            'required' => ['personnage', 'faits', 'sort'],
                        ],
                    ],
                ],
                'required' => ['narration', 'chronique'],
            ],
        ]];
    }

    private function consignesDeConclusion(): string
    {
        return <<<'TXT'
        ## Ce que tu fais ici

        La partie s'acheve. Tu ecris l'epilogue, et c'est ton dernier texte :
        personne ne repondra, aucun tour ne s'ouvrira apres toi. Ne termine
        donc pas sur une question, et ne laisse pas d'accroche en suspens.

        Ferme ce qui peut l'etre. Dis ce qu'il advient de chaque personnage,
        et ce que leur passage laisse au monde. Tu n'inventes pas une issue
        heureuse : un monde impitoyable le reste jusqu'a la derniere ligne, et
        une mort ne se rattrape pas.

        Ne lance aucun de. Plus rien ne se joue.

        Puis remplis `chronique`, une entree par personnage joueur. Elle ne
        sert pas a cette table : elle sera relue a la creation des PARTIES
        SUIVANTES, et ce que tu y inscris devient vrai pour elles. Reste
        factuel et court, c'est de l'histoire du monde, pas du recit.

        N'emploie aucune marque de mise en forme, et jamais de tiret
        cadratin. Les paroles vont entre guillemets francais.
        TXT;
    }

    private function blocDemande(Campaign $campagne, string $motif): string
    {
        $memoire = $this->contextes->blocMemoirePublic($campagne);

        $jeu = $this->systemes->pourLaPartie($campagne);

        $personnages = $campagne->characters()
            ->where('kind', CharacterKind::Pj)
            ->where('sheet_status', SheetStatus::Prete)
            ->orderBy('name')
            ->get()
            // La presentation vient du JEU : ecrite ici, elle parlait de
            // peuple et de role, et laissait un personnage de D&D sans nom
            // de race ni de classe dans son propre epilogue.
            ->map(fn (Character $pj) => sprintf(
                '- %s, %s. %s',
                $pj->name,
                $jeu->presentation((array) $pj->sheet),
                $pj->status->value === 'vivant'
                    ? 'Vivant.'
                    : 'Statut : '.$pj->status->value.'.',
            ))
            ->implode("\n");

        $morceaux = [];

        if ($memoire !== '') {
            $morceaux[] = $memoire;
        }

        $morceaux[] = "## Les personnages\n\n{$personnages}";
        $morceaux[] = "## Pourquoi la partie s'arrete\n\n{$motif}";
        $morceaux[] = 'Ecris l\'epilogue.';

        return implode("\n\n", $morceaux);
    }
}
