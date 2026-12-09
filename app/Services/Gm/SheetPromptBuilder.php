<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Models\Campaign;
use App\Models\Character;
use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;
use App\Services\Ai\TokenEstimator;
use App\Systemes\Registre;
use RuntimeException;

/**
 * Assemble le prompt de creation d'une fiche.
 *
 * Meme discipline que pour un tour, pour la meme raison : a l'ouverture
 * d'une partie, quatre joueurs creent leur personnage coup sur coup. Le
 * bloc systeme est IDENTIQUE pour tous, regles et consignes de creation
 * donc le premier appel l'ecrit en cache et les trois suivants le relisent.
 * Seul le texte du joueur et ses valeurs tirees changent.
 */
class SheetPromptBuilder
{
    /**
     * Une fiche complete est plus longue qu'une narration, et le plafond
     * doit le refleter : 1400 coupait la fiche en plein milieu.
     *
     * Opus 5.5 REFUSE qu'on eteigne sa reflexion (`mode_reflexion` vaut
     * `adaptive` dans le registre). Ses tokens de raisonnement sont decomptes
     * de ce plafond avant meme que la fiche commence a s'ecrire : le budget
     * utile est donc toujours inferieur a la valeur posee ici. Et comme un
     * plafond n'est pas un quota, l'elever ne coute rien tant que le modele
     * n'ecrit pas plus.
     *
     * 12 000 depuis le 9 decembre 2026 : au marathon, une fiche de
     * magicienne ecrite par Haiku 5.5 a ete COUPEE a 6 000 tokens pile
     * (`stop_reason: max_tokens`), reflexion comprise, et une reponse
     * coupee n'applique aucune cloture, l'appel etait paye pour rien. La
     * generation 5.5 pense trois fois plus que la precedente, et cette
     * pensee se decompte d'ici.
     */
    public const MAX_TOKENS = 12000;

    public const SORTIE = 'rendre_fiche';

    public function __construct(
        private readonly TokenEstimator $estimateur,
        private readonly Registre $systemes,
    ) {}

    public function construire(Character $personnage): PromptContext
    {
        $campagne = $personnage->campaign;
        $modele = $campagne->modeleNarration();

        if ($modele === null) {
            throw new RuntimeException(
                'Aucun modele de narration actif. Activez-en un dans l\'administration.'
            );
        }

        $blocSysteme = $this->blocSysteme($campagne);
        $demande = $this->blocDemande($personnage);

        $tokens = [
            'outils' => $this->estimateur->estimer(json_encode($this->outils($campagne)) ?: ''),
            'systeme' => $this->estimateur->estimer($blocSysteme),
            'demande' => $this->estimateur->estimer($demande),
        ];

        // Un seul point de cache, et seulement si le prefixe pese assez pour
        // que l'API le retienne : en dessous du minimum du modele, le
        // marqueur est ignore sans rien dire.
        $cachable = $modele->min_cacheable_tokens <= $tokens['outils'] + $tokens['systeme'];

        $blocs = [
            PromptBlock::systeme('systeme', $blocSysteme, cachable: $cachable, ttl: '5m'),
            PromptBlock::utilisateur('demande', $demande),
        ];

        return new PromptContext(
            blocs: $blocs,
            outils: $this->outils($campagne),
            modele: $modele,
            maxTokens: self::MAX_TOKENS,
            cacheTtl: '5m',
            promptVersion: 'fiche:'.substr(md5($blocSysteme), 0, 12),
            tokensParBloc: $tokens,
            sortie: self::SORTIE,
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function outils(Campaign $campagne): array
    {
        return [[
            'name' => self::SORTIE,
            'description' => 'Rend la fiche complete du personnage. C\'est ta seule '
                .'sortie : tout ce que tu decides passe par la.',
            'input_schema' => $this->systemes->pourLaPartie($campagne)->schemaDeFiche(),
        ]];
    }

    /*
    |---------------------------------------------------------------------
    | Blocs
    |---------------------------------------------------------------------
    */

    private function blocSysteme(Campaign $campagne): string
    {
        $morceaux = [$campagne->ruleset->core_prompt];

        if (filled($campagne->world_prompt)) {
            $morceaux[] = "## Univers et ton de cette partie\n\n".trim($campagne->world_prompt);
        }

        $morceaux[] = $this->consignesCommunes();
        $morceaux[] = $this->systemes->pourLaPartie($campagne)->consignesDeCreation();

        return implode("\n\n", $morceaux);
    }

    /**
     * Le point dur de ces consignes : l'IA ne tire aucun de.
     *
     * Le serveur a deja lance les six d20 et la fortune. L'IA repartit, elle
     * ne decide pas. Les regles (section 2) interdisent toute relance, et
     * laisser l'IA proposer des valeurs reviendrait a relancer jusqu'a
     * obtenir mieux.
     */
    /**
     * Ce qui ne depend d'aucun jeu : le role du MJ et la forme de sa
     * reponse. Tout ce qui parle de peuples, de races ou de classes vient
     * du systeme, par `consignesDeCreation()`.
     */
    private function consignesCommunes(): string
    {
        return <<<'TXT'
        ## Ce que tu fais ici

        Tu es le maitre du jeu. Un joueur vient de decrire le personnage qu'il
        veut incarner, en quelques lignes. Tu en fais une fiche complete, puis
        tu la rends avec l'outil `rendre_fiche`.

        ### Forme

        N'ecris pas de texte libre avant l'outil. Appelle directement
        `rendre_fiche`. Le champ `resume` est ce que le joueur lira : deux
        phrases, en francais, a la deuxieme personne. Le champ `appearance`
        est en anglais, une seule phrase, et sert a garder les illustrations
        coherentes. Le champ `message_au_joueur` est ce que tu lui dis de
        vive voix en lui remettant la fiche.

        Ce que le joueur a laisse vide, tu le tranches toi-meme. Tu ne poses
        aucune question : ta reponse est unique et ce qu'elle contient
        devient le personnage.

        Remplis toujours le champ `passe` : trois a cinq phrases qui disent
        d'ou vient le personnage, ce qu'il a vecu et ce qui l'a mis sur la
        route. C'est ce passe qui servira a ouvrir la partie et a expliquer
        pourquoi les personnages se retrouvent ensemble : donne-lui au moins
        une attache concrete, un lieu quitte, une dette, une personne
        perdue ou cherchee. Appuie-toi sur ce que le joueur a repondu, sans
        le contredire ni le repeter mot pour mot.

        N'emploie jamais le tiret cadratin. Une virgule, deux points ou une
        parenthese font le meme travail.
        TXT;
    }

    private function blocDemande(Character $personnage): string
    {
        $retouche = $personnage->creation_attempts > 0
            ? "\n\nLe joueur a deja vu une premiere version et en demande une autre. "
                ."Garde ce qu'il a decrit, change le reste."
            : '';

        $reponses = (array) $personnage->creation_answers;

        // Une fiche d'avant le formulaire guide n'a aucune reponse
        // structuree : son texte libre tient lieu de description, et le jeu
        // le met en mots comme le reste.
        if (trim((string) ($reponses['description'] ?? '')) === '') {
            $reponses['description'] = (string) $personnage->creation_brief;
        }

        // Le tirage et les reponses sont mis en mots par le JEU : lui seul
        // sait qu'on parle de fortune ou de pieces d'or, de peuple ou de
        // race. Le moteur ne pose que les balises, qui sont sa defense
        // contre l'injection de prompt.
        $brief = $this->neutraliser(
            $this->systemes->pourLaPartie($personnage->campaign)->briefDeCreation(
                (array) $personnage->creation_roll,
                $reponses,
            )
        );

        return <<<TXT
        <reponses_du_joueur>
        {$brief}
        </reponses_du_joueur>{$retouche}
        TXT;
    }

    /**
     * Les chevrons du joueur sont neutralises : sans cela, il pourrait
     * ouvrir une fausse balise et se faire passer pour une consigne.
     */
    private function neutraliser(string $texte): string
    {
        return str_replace(['<', '>'], ['&lt;', '&gt;'], trim($texte));
    }
}
