<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\CharacterKind;
use App\Enums\JournalType;
use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;
use App\Services\Ai\TokenEstimator;
use App\Systemes\Registre;
use RuntimeException;

/**
 * Assemble le prompt de la scene d'ouverture.
 *
 * Cet appel n'a lieu qu'une fois par partie, mais il est le plus
 * structurant : ce qu'il pose, le lieu, les PNJ, les pistes ouvertes, sera
 * relu a chaque tour depuis le journal. Mal ouvert, chaque tour suivant
 * paie la reparation.
 *
 * Il reutilise le bloc systeme de la narration pour que le prefixe mis en
 * cache ici serve aux tours qui suivent.
 */
class ScenePromptBuilder
{
    public const SORTIE = 'ouvrir_scene';

    /*
     * La scene d'ouverture est le PREMIER texte que la table lit, et elle
     * pose le lieu, les PNJ et les pistes. 1600 la coupait net. Un plafond
     * n'est pas un quota : l'elever ne coute rien tant que le MJ ecrit
     * court, et evite le seul cas vraiment cher, une reponse tronquee qui
     * n'applique aucune cloture et se paie pour rien.
     *
     * 12 000 depuis le 9 decembre 2026 : la reflexion de la generation 5.5
     * se decompte de ce plafond, les ouvertures de Haiku frolaient les
     * 6 000, et une fiche a ete coupee pile au plafond au marathon.
     */
    public const MAX_TOKENS = 12000;

    public function __construct(
        private readonly TokenEstimator $estimateur,
        private readonly ContextBuilder $contextes,
        private readonly Registre $systemes,
    ) {}

    public function construire(Campaign $campagne): PromptContext
    {
        $modele = $campagne->modeleNarration();

        if ($modele === null) {
            throw new RuntimeException(
                'Aucun modele de narration actif. Activez-en un dans l\'administration.'
            );
        }

        // La typographie est la MEME partout : l'ouverture arrivait sans
        // elle, donc avec des titres `#` et du `**gras**` que le fil affiche
        // tels quels. Le premier texte de la partie etait le seul mal mis
        // en page.
        // La clarte aussi : c'est le premier texte de la partie, celui ou
        // personne n'a encore de reperes, et une vraie table s'y est perdue.
        $systeme = $this->contextes->blocSystemePublic($campagne)
            ."\n\n".$this->consignesDOuverture()
            ."\n\n".$this->contextes->consignesDeClarte()
            ."\n\n".$this->contextes->consignesDeTypographie();

        $demande = $this->blocDemande($campagne);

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
            promptVersion: 'ouverture:'.substr(md5($systeme), 0, 12),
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
            'description' => 'Enregistre la scene d\'ouverture et ce qu\'elle met en place.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'titre_scene' => [
                        'type' => 'string',
                        'description' => 'Quelques mots, pour le fil et l\'administration.',
                    ],
                    'journal' => [
                        'type' => 'array',
                        'description' => 'Ce que la scene installe et que tu devras retrouver '
                            .'plus tard : le lieu, les PNJ presents, les pistes ouvertes. '
                            .'Ces entrees se consultent ensuite par outil, elles ne sont pas '
                            .'reinjectees a chaque tour.',
                        // Meme forme que dans `cloturer_tour` : les entrees
                        // posees ici seront mises a jour par les tours
                        // suivants, et une forme differente creerait des
                        // doublons.
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'type' => [
                                    'type' => 'string',
                                    'enum' => array_map(
                                        fn (JournalType $t) => $t->value,
                                        JournalType::cases(),
                                    ),
                                ],
                                'cle' => [
                                    'type' => 'string',
                                    'description' => 'Identifiant stable, pour qu\'une mise a '
                                        .'jour retrouve l\'entree au lieu d\'en creer une seconde.',
                                ],
                                'titre' => ['type' => 'string'],
                                'contenu' => ['type' => 'string'],
                                'meta' => ['type' => 'object'],
                            ],
                            'required' => ['type', 'cle', 'titre', 'contenu'],
                        ],
                    ],
                ],
                'required' => ['titre_scene', 'journal'],
            ],
        ]];
    }

    private function consignesDOuverture(): string
    {
        return <<<'TXT'
        ## Ce que tu fais ici

        La partie commence. Tu ecris la scene d'ouverture : le texte libre
        que tu produis est ce que les joueurs liront en premier.

        Ouvre par une ligne courte et nue qui pose le moment et le lieu :
        « Aube du troisieme jour d'automne, le cercle de Combefroide. »
        C'est le premier repere que la table lit, et il tient en une ligne.

        L'OUVERTURE NE SUIT PAS le reglage de longueur des tours : on entre
        dans une histoire une seule fois, et cette entree merite d'etre
        batie. Vise 350 a 500 mots en tout, meme si la partie demande des
        tours sobres.

        VIENT ENSUITE L'INTRODUCTION, et elle est obligatoire : un a deux
        paragraphes, pour toute la table, jamais un paragraphe par joueur.
        Elle dit qui sont les personnages, d'ou ils viennent, s'ils se
        connaissent et depuis quand, ce qui les a menes a cet endroit, et
        ce que la region ou la situation a d'important a savoir AVANT de
        jouer : la rumeur qui court, la tension du moment, ce que tout le
        monde sur place sait deja. Donne au contexte la place qu'il merite,
        c'est lui qui fait entrer dans l'histoire.
        Et elle se TERMINE AU SEUIL DE LA SCENE : sa derniere phrase dit ce
        que chacun faisait AUJOURD'HUI, dans l'heure qui precede, et le
        geste qui l'amene dans le decor, la journee de route, la neige qui
        pousse a l'abri, la porte qu'on franchit. Sans elle, le lecteur
        saute du passe lointain au decor sans savoir comment il y est
        entre, et c'est la couture la plus souvent ratee.

        PLUS DE CONTEXTE N'EST PAS PLUS DE DESCRIPTION. « Il s'assied sur
        une chaise en bois » suffit ; le vieux chene sculpte a la main par
        un artisan nomme ne compte que si l'histoire s'en servira. Un
        detail qui ne sert ni l'intrigue ni un choix de joueur est une
        ligne que la table paie pour rien : depense tes mots en passe, en
        liens et en enjeux, jamais en inventaire.
        Adapte-le a la configuration du groupe : un personnage seul et son
        chemin ; un duo qui voyage deja ensemble, avec la petite usure et
        les habitudes que donne la route ; un groupe constitue et ce qui le
        soude ; ou des inconnus reunis par un meme appel, une quete, une
        recompense, une promesse. Exemple du ton attendu, pour deux
        vagabonds : « Vous vous etes rencontres il y a quelques mois sur la
        route de l'Ouestfolde, et depuis vous allez de bourg en bourg, vous
        chamaillant sur tout mais travaillant ensemble. Ce matin, c'est
        l'ecurie du Cheval Pie que vous nettoyez pour quelques pieces. »
        On n'y attarde pas : le contexte, puis le jeu.

        Pose ensuite un lieu precis, un moment, une raison d'etre la. Mets
        en scene au moins un personnage non joueur avec qui parler, et
        PLUSIEURS PISTES, AUCUNE IMPOSEE : un panneau de missions, une
        rumeur entendue, un inconnu qui observe. Les joueurs explorent le
        monde comme ils veulent et c'est toi qui t'adaptes, pas l'inverse :
        tu peux avoir une grande intrigue en tete et y amener la table plus
        tard, mais tu ne la mets pas dans leurs bras au premier tour. Ne
        resous rien : tu installes, ils agissent.

        COMMENCE AU MOMENT PRESENT : rien n'a encore ete joue. Le trajet
        qui amene chacun dans la scene, la route, l'arrivee, la porte
        franchie, t'appartient : le raconter n'est pas jouer a la place
        du joueur, c'est le poser la. Ce que tu ne racontes PAS, ce sont
        les actes de JEU qu'il aurait deja faits sur place : pas de
        question deja posee, pas de piste deja suivie, pas d'heure passee
        a attendre. Ces gestes appartiennent aux joueurs, des le premier
        tour. Une table qui arrive dans une histoire entamee sans elle
        n'y comprend rien, et elle a raison.

        LEURS HISTOIRES SONT TON MATERIAU. Chaque personnage arrive avec un
        passe et une motivation, donnes ci-dessous : l'ouverture doit s'en
        servir, pas les ignorer. Ce que chacun a vecu explique ce qu'il
        fait la, et un joueur doit reconnaitre SON personnage dans ta scene,
        pas un aventurier interchangeable.

        UN SEUL INTERDIT : ne deduis jamais l'adversaire ni le decor des
        AVANTAGES MECANIQUES des fiches, l'ennemi jure, le
        terrain de predilection. Ils disent ou un personnage est bon, pas ce que le
        monde contient : servir une chasse aux morts-vivants en foret au
        rodeur qui a coche les deux, c'est lui rendre sa propre commande et
        lui retirer le jeu qu'il venait chercher. Ces avantages joueront
        d'eux-memes le jour ou la situation les mettra en jeu. Le metier,
        le peuple et le passe, eux, restent a toi : tiens-en compte, et
        reste libre de les situer au passe ou au present, un « soldat »
        peut etre un ancien soldat recrute pour autre chose, si c'est ce
        qu'il faut pour nouer le groupe.

        ET DIS POURQUOI ILS SONT ENSEMBLE. Plusieurs personnages au meme
        endroit, ce n'est pas un hasard : invente le lien concret qui les
        reunit ici et maintenant, un lien credible avec le passe et la
        motivation de CHACUN. Une lettre recue, une dette commune, un
        meme ennemi, une route partagee : peu importe, mais que ce soit
        dit dans la scene, pas laisse a deviner.

        Adresse-toi au groupe. Fais une place a chaque personnage, sans en
        faire un tour de table : une phrase bien placee suffit a dire a
        quelqu'un qu'il est vu.

        Ne lance aucun de. Rien ne se joue encore.

        Et finis comme un tour : une fois les pistes posees, en toute
        derniere ligne, appelle par son nom chaque personnage : « Aldren,
        que fais-tu ? Durgan, que fais-tu ? ». La question d'un PNJ dans la
        scene ne remplace pas cet appel : c'est lui qui dit a chaque joueur
        que c'est a lui d'ecrire.

        Termine par l'outil `ouvrir_scene`, qui enregistre le titre de la
        scene et ce qu'elle installe. Mets au journal le lieu, les PNJ et
        les pistes ouvertes : tu pourras les relire ensuite par outil, sans
        les reecrire a chaque tour.
        TXT;
    }

    private function blocDemande(Campaign $campagne): string
    {
        $jeu = $this->systemes->pourLaPartie($campagne);

        $personnages = $campagne->characters()
            ->where('kind', CharacterKind::Pj)
            ->where('sheet_status', SheetStatus::Prete)
            ->orderBy('name')
            ->get()
            ->map(function (Character $pj) use ($jeu): string {
                $fiche = $pj->sheet;
                $resume = trim((string) ($fiche['resume'] ?? ''));
                $passe = trim((string) ($fiche['passe'] ?? ''));

                // La presentation vient du JEU : ecrite ici, elle parlait
                // de peuple et d'origine, et sortait vide sur une fiche de
                // D&D. Le MJ ouvrait alors sa scene sur des inconnus.
                $ligne = sprintf(
                    '- %s, %s.%s',
                    $pj->name,
                    $jeu->presentation($fiche),
                    $resume !== '' ? ' '.$resume : '',
                );

                // Ce que le joueur a REPONDU a la creation : sa motivation
                // et l'histoire qu'il s'est donnee. C'est la matiere du
                // « pourquoi ils sont la », et elle n'arrivait jamais
                // jusqu'a l'ouverture : le MJ posait des inconnus cote a
                // cote. Appel unique par partie, quelques centaines de
                // tokens : le lien du groupe les vaut.
                // Le passe ecrit DANS la fiche a la creation : c'est lui
                // qui porte les attaches concretes dont l'introduction a
                // besoin, un lieu quitte, une dette, une personne cherchee.
                if ($passe !== '') {
                    $ligne .= "\n  Son passe : ".$passe;
                }

                foreach ([
                    'motivation' => 'Ce qui le pousse',
                    'historique' => $passe === '' ? 'Son passe' : 'Son historique',
                    'description' => 'Son histoire',
                ] as $cle => $titre) {
                    $valeur = trim((string) ($pj->creation_answers[$cle] ?? ''));

                    if ($valeur !== '') {
                        $ligne .= sprintf("\n  %s : %s", $titre, $valeur);
                    }
                }

                return $ligne;
            })
            ->implode("\n");

        return <<<TXT
        Les personnages reunis autour de la table, avec ce que chacun a
        vecu et ce qui le pousse :

        {$personnages}

        Ouvre la partie. Dis ou ils sont, pourquoi CHACUN y est, et ce qui
        les lie les uns aux autres.
        TXT;
    }
}
