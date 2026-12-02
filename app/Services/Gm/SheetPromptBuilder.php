<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Models\Campaign;
use App\Models\Character;
use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;
use App\Services\Ai\TokenEstimator;
use App\Services\Rules\SheetSchema;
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
     */
    public const MAX_TOKENS = 6000;

    public const SORTIE = 'rendre_fiche';

    public function __construct(
        private readonly TokenEstimator $estimateur,
        private readonly SheetSchema $schema,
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

        $systeme = $this->blocSysteme($campagne);
        $demande = $this->blocDemande($personnage);

        $tokens = [
            'outils' => $this->estimateur->estimer(json_encode($this->outils()) ?: ''),
            'systeme' => $this->estimateur->estimer($systeme),
            'demande' => $this->estimateur->estimer($demande),
        ];

        // Un seul point de cache, et seulement si le prefixe pese assez pour
        // que l'API le retienne : en dessous du minimum du modele, le
        // marqueur est ignore sans rien dire.
        $cachable = $modele->min_cacheable_tokens <= $tokens['outils'] + $tokens['systeme'];

        $blocs = [
            PromptBlock::systeme('systeme', $systeme, cachable: $cachable, ttl: '5m'),
            PromptBlock::utilisateur('demande', $demande),
        ];

        return new PromptContext(
            blocs: $blocs,
            outils: $this->outils(),
            modele: $modele,
            maxTokens: self::MAX_TOKENS,
            cacheTtl: '5m',
            promptVersion: 'fiche:'.substr(md5($systeme), 0, 12),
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
            'description' => 'Rend la fiche complete du personnage. C\'est ta seule '
                .'sortie : tout ce que tu decides passe par la.',
            'input_schema' => $this->schema->schemaPourLIa(),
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

        $morceaux[] = $this->consignesDeCreation();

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
    private function consignesDeCreation(): string
    {
        return <<<'TXT'
        ## Ce que tu fais ici

        Tu es le maitre du jeu. Un joueur vient de decrire le personnage qu'il
        veut incarner, en quelques lignes. Tu en fais une fiche complete, puis
        tu la rends avec l'outil `rendre_fiche`.

        ### Les valeurs sont deja tirees

        Le serveur a lance les six d20 et la fortune de depart. Ces nombres te
        sont donnes. Tu les REPARTIS entre les six caracteristiques selon le
        concept du joueur, la plus forte valeur sur ce qui definit le
        personnage, mais tu n'en changes aucun, tu n'en ajoutes aucun, tu
        n'en retires aucun. Il n'existe pas de relance.

        N'applique pas toi-meme les bonus de peuple : le serveur s'en charge
        apres ta repartition. Donne les six valeurs brutes, telles qu'elles
        ont ete tirees.

        Ne calcule ni les points de vie, ni la Defense, ni la fortune : ils
        decoulent des caracteristiques et le serveur les etablit.

        ### Ce que tu decides, toi

        Le nom, le peuple, l'origine, le role, le statut social, et
        l'equipement de depart. L'equipement suit le role et la fortune : un
        vagabond n'a pas de cotte de mailles. Donne une arme principale, une
        arme secondaire, une armure adaptee, des rations pour trois jours, et
        deux ou trois objets qui racontent quelque chose du personnage.

        Chaque objet porte un `nom` ; une arme porte ses `degats` (par exemple
        « 1d8 ») et sa `solidite`, une armure sa `protection` et sa
        `solidite`.

        ### Ce que le joueur a repondu

        Il a repondu aux questions de creation des regles : peuple, origine,
        epoque, lieu de depart, role, motivation, ambiance, age et deux
        talents. CES REPONSES S'IMPOSENT. Tu les completes, tu ne les
        contredis pas : un joueur qui a demande un Nain forgeron du Mont
        Solitaire ne doit pas recevoir un Hobbit.

        L'age, les talents, les langues de depart et la position sur la barre
        Ombre et Lumiere sont tenus par le SERVEUR, comme les six des : les
        effets de l'age sur les caracteristiques sont deja appliques, et tu
        n'as ni a les recalculer ni a les renvoyer. Tu en tiens compte dans
        ce que tu ecris : un Nain de 210 ans ne se presente pas comme un
        jeune homme, et ses deux talents transparaissent dans son
        equipement et dans son `resume`.

        S'il n'a pas donne de nom, propose-en un adapte a son peuple et a sa
        langue, sindarin, rohirrique, khuzdul, Noir Parler.

        Ce qu'il a laisse vide, tu le tranches toi-meme. Tu ne poses aucune
        question : ta reponse est unique et ce qu'elle contient devient le
        personnage.

        ### Quand une reponse ne tient pas

        Le joueur repond librement : il peut donner un peuple qui n'existe
        pas en Terre du Milieu, un lieu introuvable, une epoque incoherente
        avec le reste. Tu ne refuses pas pour autant, et tu ne fais pas non
        plus comme si de rien n'etait : tu tranches au plus proche de ce
        qu'il semblait vouloir, puis tu le DIS dans `message_au_joueur`, en
        proposant une alternative. Il pourra te repondre et tu reprendras la
        fiche.

        ### Forme

        N'ecris pas de texte libre avant l'outil. Appelle directement
        `rendre_fiche`. Le champ `resume` est ce que le joueur lira : deux
        phrases, en francais, a la deuxieme personne. Le champ `appearance`
        est en anglais, une seule phrase, et sert a garder les illustrations
        coherentes. Le champ `message_au_joueur` est ce que tu lui dis de
        vive voix en lui remettant la fiche.

        N'emploie jamais le tiret cadratin. Une virgule, deux points ou une
        parenthese font le meme travail.
        TXT;
    }

    private function blocDemande(Character $personnage): string
    {
        $tirage = $personnage->valeursTirees();
        $fortune = (int) data_get($personnage->creation_roll, 'fortune', 0);
        $valeurs = implode(', ', $tirage);

        $retouche = $personnage->creation_attempts > 0
            ? "\n\nLe joueur a deja vu une premiere version et en demande une autre. "
                ."Garde ce qu'il a decrit, change le reste."
            : '';

        return <<<TXT
        Valeurs tirees par le serveur, a repartir sans les modifier : {$valeurs}
        Fortune de depart, deja calculee : {$fortune} pieces d'argent

        <reponses_du_joueur>
        {$this->reponses($personnage)}
        </reponses_du_joueur>{$retouche}
        TXT;
    }

    /**
     * Les reponses aux sept questions des regles, une par ligne.
     *
     * Etiquetees plutot qu'en bloc : « Peuple : Nain » ne laisse aucune
     * place a l'interpretation, la ou un paragraphe libre obligeait l'IA a
     * deviner ce que le joueur avait voulu dire, et a parfois se tromper.
     */
    private function reponses(Character $personnage): string
    {
        $libelles = [
            'peuple' => 'Peuple',
            'origine' => 'Origine',
            'epoque' => 'Epoque',
            'lieu_depart' => 'Lieu de depart',
            'role' => 'Role ou metier',
            'motivation' => 'Motivation',
            'ambiance' => 'Ambiance souhaitee',
            'nom' => 'Nom voulu',
            'age' => 'Age',
            'talents' => 'Deux talents choisis',
            'description' => 'En quelques mots',
            'precisions' => 'Precisions demandees apres relecture',
        ];

        $reponses = $personnage->creation_answers ?? [];
        $lignes = [];

        foreach ($libelles as $champ => $libelle) {
            $brut = $reponses[$champ] ?? '';
            $valeur = is_array($brut)
                ? implode(', ', array_map('strval', $brut))
                : trim((string) $brut);

            if ($valeur === '') {
                continue;
            }

            $lignes[] = $libelle.' : '.$this->neutraliser($valeur);
        }

        // Aucune reponse structuree : fiche creee avant le formulaire guide,
        // ou retouche d'une ancienne. On retombe sur le texte libre.
        if ($lignes === []) {
            return $this->neutraliser((string) $personnage->creation_brief);
        }

        if (! isset($reponses['nom'])) {
            $lignes[] = 'Nom voulu : aucun, propose-en un adapte au peuple et '
                .'a sa langue.';
        }

        return implode("\n", $lignes);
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
