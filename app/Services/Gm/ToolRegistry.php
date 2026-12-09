<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\JournalType;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Turn;
use App\Services\Gm\Tools\OutilDeLecture;
use App\Services\Jeu\AmbianceSonore;
use App\Systemes\Registre;

/**
 * Les outils mis a la disposition du MJ.
 *
 * Quatre outils de LECTURE, executes cote serveur sans cout IA, et une
 * unique sortie d'ECRITURE. C'est ce partage qui permet de tenir un seul
 * appel par tour : l'IA va chercher ce qui lui manque, puis rend tout ce
 * qu'elle a decide en une fois.
 */
class ToolRegistry
{
    public const CLOTURE = 'cloturer_tour';

    /**
     * Le cote maximum du plan de combat, en cases.
     *
     * Vingt cases font trente metres a l'echelle de D&D, soit plus que la
     * portee de la plupart des sorts : au-dela, le plan ne sert plus a
     * decider, et il ne tiendrait plus dans la colonne sans devenir
     * illisible. C'est une borne d'affichage autant que de jeu.
     */
    public const PLAN_COTE_MAX = 20;

    /**
     * @param  iterable<OutilDeLecture>  $outils
     */
    public function __construct(
        private readonly iterable $outils,
        private readonly Registre $systemes,
    ) {}

    /**
     * Definitions envoyees a l'API, dans un ORDRE STABLE.
     *
     * L'ordre compte : les definitions occupent le premier bloc du prompt,
     * donc le prefixe cache. Les reordonner d'un appel a l'autre ferait
     * sauter le cache entier sans aucune raison.
     *
     * @return array<int, array<string, mixed>>
     */
    public function definitions(Campaign $campagne, ?AiModel $modele = null): array
    {
        $definitions = [];

        foreach ($this->outils as $outil) {
            $definitions[$outil->nom()] = $outil->definition($campagne);
        }

        ksort($definitions);

        $definitions[self::CLOTURE] = $this->definitionCloture($campagne, $modele);

        return array_values($definitions);
    }

    public function connait(string $nom): bool
    {
        foreach ($this->outils as $outil) {
            if ($outil->nom() === $nom) {
                return true;
            }
        }

        return false;
    }

    /**
     * Execute un outil de lecture.
     *
     * `cloturer_tour` n'est PAS execute ici : c'est une sortie, appliquee
     * par TurnOutcomeApplier apres validation cote serveur.
     *
     * @param  array<string, mixed>  $entree
     * @return array<string, mixed>
     */
    public function executer(
        string $nom,
        array $entree,
        Campaign $campagne,
        ?Turn $tour = null,
    ): array {
        foreach ($this->outils as $outil) {
            if ($outil->nom() === $nom) {
                return $outil->executer($entree, $campagne, $tour);
            }
        }

        // Un nom d'outil invente ne tue pas le tour : les allers-retours
        // deja servis sont factures, et jeter ici les perdait tous.
        // Constate sur Sonnet 5 (banc du 5 decembre 2026) : le modele a
        // appele « messages_prives », un CHAMP de la cloture pris pour un
        // outil. On lui rend l'erreur, avec le chemin correct : c'est la
        // reponse d'outil standard, et le modele se corrige au tour
        // suivant de la boucle.
        $connus = [];

        foreach ($this->outils as $outil) {
            $connus[] = $outil->nom();
        }

        sort($connus);

        return [
            'erreur' => "Outil inconnu : {$nom}. Tes outils de lecture : "
                .implode(', ', $connus).'. Tout le reste (messages prives, '
                .'modifications, journal...) passe par les CHAMPS de `'
                .self::CLOTURE.'`, qui n\'est pas un outil de lecture.',
        ];
    }

    /**
     * Schema de l'unique sortie d'ecriture.
     *
     * Tout ce que le MJ decide passe par la, en un seul appel : le serveur
     * applique sans jamais rappeler l'IA. C'est ce qui fait tenir un tour en
     * un appel.
     *
     * Le champ `demande_image` n'apparait QUE si le module images est
     * allume. Eteint, il n'ajoute pas un seul token au prompt.
     *
     * Un modele a `cloture_allegee` recoit un schema REDUIT : les sections
     * les plus complexes disparaissent (menaces, compagnons, jets reveles,
     * plan tactique du combat). Le banc d'essai du 5 decembre 2026 a montre
     * que les petits modeles remplissent mal les gros formulaires, jusqu'a
     * oublier la cloture entiere : moins de champs simultanes, c'est une
     * cloture qui arrive, et des champs essentiels mieux remplis.
     *
     * @return array<string, mixed>
     */
    public function definitionCloture(Campaign $campagne, ?AiModel $modele = null): array
    {
        $proprietes = [
            // La narration vit DANS la sortie, et non en texte libre a cote.
            //
            // En texte libre, elle se perdait : le MJ reflechit, consulte ses
            // outils, puis cloture, et arrive au bout sans avoir rien ecrit.
            // Le joueur voyait alors son tour se resoudre en silence. Ici
            // elle ne peut plus manquer, et cela respecte le principe du
            // projet : tout ce que le MJ decide tient dans un seul appel.
            'narration' => [
                'type' => 'string',
                'description' => 'Le recit du tour, lu par tous les joueurs. '
                    .'C\'est la partie que la table attend : ecris-la en entier, '
                    .'meme si tu as deja consulte des outils.',
            ],
            'messages_prives' => [
                'type' => 'array',
                'description' => 'Reponses reservees a un joueur : resultat d\'une '
                    .'action discrete, reponse a une question de regles. Chaque '
                    .'message n\'est vu que de son destinataire. CE QUE TU ECRIS '
                    .'ICI NE DOIT PARAITRE NULLE PART DANS `narration` : ni repete, '
                    .'ni resume, ni laisse deviner. La narration part a toute la '
                    .'table en direct et ne se rattrape pas.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'joueur' => ['type' => 'string', 'description' => 'Nom du joueur ou de son personnage.'],
                        'contenu' => ['type' => 'string'],
                    ],
                    'required' => ['joueur', 'contenu'],
                ],
            ],
            'modifications_personnages' => [
                'type' => 'array',
                'description' => 'Modifications CIBLEES des fiches. Ne renvoie jamais '
                    .'une fiche entiere : seulement ce qui change. Le serveur valide '
                    .'les bornes et rejette ce qui est impossible.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'personnage' => ['type' => 'string'],
                        'pv' => ['type' => 'integer', 'description' => 'Nouveaux PV actuels.'],
                        'xp' => ['type' => 'integer', 'description' => 'Nouveau total d\'XP.'],
                        'inventaire_ajoute' => [
                            'type' => 'array',
                            'description' => 'Chaque ajout exige une SOURCE dans la '
                                .'cloture : un achat (l\'argent baisse), un transfert '
                                .'(un autre personnage le perd), ou une trouvaille que '
                                .'TU as posee, inscrite au journal (type objet). Un '
                                .'objet seulement mentionne par un joueur n\'existe pas '
                                .'et sera refuse par le serveur. Et chaque objet doit '
                                .'parler au survol : le nom EXACT d\'une entree des '
                                .'regles, ou une `note` disant ce que c\'est, son '
                                .'effet, et son prix s\'il a une valeur.',
                            // Proprietes NOMMEES : en « object » nu, Haiku
                            // ecrivait `objet` au lieu de `nom` et l'objet
                            // devenait muet partout (banc du 8 decembre).
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'nom' => ['type' => 'string'],
                                    'quantite' => ['type' => 'integer'],
                                    'note' => ['type' => 'string'],
                                ],
                                'required' => ['nom'],
                            ],
                        ],
                        'inventaire_retire' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'etats' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'sequelles' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'statut' => [
                            'type' => 'string',
                            'enum' => ['vivant', 'mort', 'disparu', 'exile'],
                            'description' => 'La mort est definitive : pas de resurrection.',
                        ],
                        // Ce que CE jeu ajoute. Les champs propres a un
                        // systeme ne sont pas ecrits ici : le moteur ne sait
                        // pas ce qu'est une barre d'ame ni un emplacement de
                        // sort, et un second jeu heriterait en silence des
                        // champs du premier.
                        ...$this->systemes->pourLaPartie($campagne)->champsDeCloture(),
                        'raison' => ['type' => 'string'],
                    ],
                    'required' => ['personnage'],
                ],
            ],
            'journal' => [
                'type' => 'array',
                'description' => 'Faits durables a creer ou mettre a jour : PNJ '
                    .'rencontres et leur attitude, lieux et distances etablies, '
                    .'objets, quetes. Une distance inscrite ici devient definitive. '
                    // L'inscription au journal legitime une acquisition : sans
                    // ce rappel, le MJ journalisait l'objet invente par un
                    // joueur pour contourner le refus de la garde (constate
                    // sur Sonnet 5, banc du 5 decembre 2026).
                    .'Le journal inscrit ce que TU as decide de poser dans la '
                    .'fiction, jamais ce qu\'un joueur invente : y inscrire un '
                    .'objet pour faire accepter son ramassage est une faute. '
                    // Le marathon du 8 decembre 2026 l'a prouve : un gage
                    // confie au tour 2 et jamais journalise etait devenu
                    // introuvable au tour 20, compactage passe par la. Le
                    // journal est la seule memoire longue du MJ.
                    .'Et inscris ce que la table CONFIE, laisse en gage, '
                    .'promet ou doit (type objet ou evenement, avec le detail '
                    .'qui compte) : le journal est ta seule memoire longue, '
                    .'un detail non journalise sera perdu quelques scenes '
                    .'plus tard.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'type' => [
                            'type' => 'string',
                            'enum' => array_map(fn (JournalType $t) => $t->value, JournalType::cases()),
                        ],
                        'cle' => [
                            'type' => 'string',
                            'description' => 'Identifiant stable, pour qu\'une mise a jour '
                                .'retrouve l\'entree au lieu d\'en creer une seconde.',
                        ],
                        'titre' => ['type' => 'string'],
                        'contenu' => ['type' => 'string'],
                        'statut' => [
                            'type' => 'string',
                            'description' => 'Ou en est cette entree, en deux ou trois '
                                .'mots : « en cours », « accomplie », « echouee », '
                                .'« abandonnee » pour une quete ; « visite », « a '
                                .'explorer », « detruit » pour un lieu ; « vivant », '
                                .'« mort », « disparu » pour un PNJ. Le fil l\'affiche '
                                .'en etiquette, pas dans le texte.',
                        ],
                        'meta' => [
                            'type' => 'object',
                            'description' => 'Les FAITS de l\'entree, separes du recit. '
                                .'Le fil les affiche en tableau lisible ; les ecrire '
                                .'dans `contenu` les noierait dans la prose. Ne renseigne '
                                .'que ce que les joueurs SAVENT : tu ne reveles ni '
                                .'caracteristiques ni PV d\'un PNJ qu\'ils ne peuvent pas '
                                .'jauger (section 16).',
                            'properties' => [
                                'attitude' => [
                                    'type' => 'string',
                                    'enum' => [
                                        'allie fidele', 'amical', 'neutre', 'mefiant',
                                        'hostile', 'ennemi jure',
                                    ],
                                    'description' => 'Attitude d\'un PNJ (section 9).',
                                ],
                                'role' => [
                                    'type' => 'string',
                                    'description' => 'Ce qu\'il est : forgeron, '
                                        .'lieutenant, aubergiste.',
                                ],
                                'lieu' => [
                                    'type' => 'string',
                                    'description' => 'Ou on le trouve, ou ou se trouve '
                                        .'ce lieu.',
                                ],
                                'pv' => [
                                    'type' => 'string',
                                    'description' => 'Seulement si les joueurs l\'ont '
                                        .'jauge, par exemple « 18/18 ».',
                                ],
                                'equipement' => [
                                    'type' => 'string',
                                    'description' => 'Ce qu\'on lui a VU porter.',
                                ],
                                'distance' => [
                                    'type' => 'string',
                                    'description' => 'Pour un lieu. Inscrite ici, elle '
                                        .'devient definitive.',
                                ],
                                'reputation' => ['type' => 'string'],
                                'objectif' => [
                                    'type' => 'string',
                                    'description' => 'Pour une quete : ce qu\'il faut '
                                        .'accomplir.',
                                ],
                                'danger' => [
                                    'type' => 'string',
                                    'description' => 'Ce qui est connu du risque.',
                                ],
                            ],
                        ],
                    ],
                    'required' => ['type', 'cle', 'titre', 'contenu'],
                ],
            ],
            'menaces' => [
                'type' => 'array',
                'description' => 'Jauges SECRETES des menaces (section 16). Les '
                    .'joueurs ne les voient jamais : elles n\'existent que pour toi. '
                    .'Pose une jauge de 4 a 6 etapes par grande menace, et fais-la '
                    .'avancer avec le temps et les echecs des joueurs. Quand elle est '
                    .'pleine, la menace frappe, qu\'ils s\'y soient prepares ou non. '
                    .'N\'envoie que ce qui change.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'cle' => [
                            'type' => 'string',
                            'description' => 'Identifiant stable, pour retrouver la '
                                .'jauge au lieu d\'en creer une seconde.',
                        ],
                        'titre' => ['type' => 'string'],
                        'etapes' => [
                            'type' => 'integer',
                            'description' => 'De 4 a 6. Fixe a la creation.',
                        ],
                        'avance_de' => [
                            'type' => 'integer',
                            'description' => 'De combien d\'etapes elle progresse ce '
                                .'tour-ci. Le serveur tient le total : ne le renvoie pas.',
                        ],
                        'note' => ['type' => 'string'],
                        'ecartee' => [
                            'type' => 'boolean',
                            'description' => 'Vrai quand les joueurs l\'ont dejouee ou '
                                .'qu\'elle a frappe : la jauge disparait.',
                        ],
                    ],
                    'required' => ['cle'],
                ],
            ],
            'compagnons' => [
                'type' => 'array',
                'description' => 'Compagnons, troupes et montures qui changent : '
                    .'recrutes, blesses, soignes, dont la Loyaute bouge, ou qui '
                    .'meurent. N\'envoie QUE ce qui change ; le serveur garde le '
                    .'reste et te le rendra. Un compagnon mort ne revient pas.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'nom' => ['type' => 'string'],
                        'genre' => [
                            'type' => 'string',
                            'enum' => ['compagnon', 'troupe', 'monture'],
                        ],
                        'proprietaire' => [
                            'type' => 'string',
                            'description' => 'Le personnage a qui il appartient. '
                                .'A omettre pour une troupe qui suit le groupe.',
                        ],
                        'valeur_combat' => [
                            'type' => 'integer',
                            'description' => 'Un seul nombre, qui sert de Force ET de '
                                .'Dexterite.',
                        ],
                        'pv' => ['type' => 'integer'],
                        'pv_max' => ['type' => 'integer', 'description' => 'Cheval : 15.'],
                        'arme' => ['type' => 'string'],
                        'armure' => ['type' => 'string'],
                        'loyaute' => [
                            'type' => 'string',
                            'enum' => [
                                'ennemi_jure', 'hostile', 'mefiant', 'neutre',
                                'amical', 'allie_fidele',
                            ],
                            'description' => 'A `hostile`, la troupe deserte ou se '
                                .'retourne : le serveur le signale a la table.',
                        ],
                        'nombre' => [
                            'type' => 'integer',
                            'description' => 'Combattants restants, pour une troupe.',
                        ],
                        'mort' => [
                            'type' => 'boolean',
                            'description' => 'Definitif. Sa perte peut affecter le '
                                .'moral des autres.',
                        ],
                        'note' => [
                            'type' => 'string',
                            'description' => 'Solde due, fourrage, blessure, promesse.',
                        ],
                    ],
                    'required' => ['nom'],
                ],
            ],
            'fin_de_scene' => [
                'type' => 'boolean',
                'description' => 'Vrai si la scene s\'acheve. Declenche la '
                    .'reconsolidation des resumes.',
            ],
            'jets_reveles' => [
                'type' => 'array',
                'description' => 'Identifiants des jets CACHES que tu montres '
                    .'enfin a la table, parce qu\'ils viennent de produire un effet '
                    .'dans le jeu. Tu les reveles au moment ou la verite eclate, '
                    .'meme si cela arrive des scenes ou des jours plus tard, pour '
                    .'que les joueurs puissent verifier ton honnetete. Un jet qui '
                    .'ne produit aucun effet visible peut rester secret. Et un jet '
                    .'qui servait une action PRIVEE ne se revele que le jour ou '
                    .'l\'action elle-meme est devenue publique dans la fiction : '
                    .'revele avant, sa raison raconte le secret a toute la table.',
                'items' => ['type' => 'integer'],
            ],
            // Le jet dont l'effet n'est pas pour CE tour n'a pas besoin
            // d'un aller-retour : declare ici, tire par le serveur apres le
            // tour, il revient au MJ dans le rappel des jets caches. Champ
            // FACULTATIF et jamais bloquant : une declaration illisible
            // devient un rejet journalise, le reste de la cloture
            // s'applique, et `lancer_des` cache reste la pour les secrets
            // dont le MJ a besoin tout de suite.
            'jets_differes' => [
                'type' => 'array',
                'description' => 'Jets SECRETS dont l\'effet n\'est PAS pour ce '
                    .'tour : le serveur les tire apres le tour, et tu recois le '
                    .'resultat au prochain tour dans le rappel des jets caches. '
                    .'Prefere-les a `lancer_des` cache quand le resultat ne te '
                    .'sert pas tout de suite : tu economises un aller-retour. '
                    .'Mets la table des issues dans `raison`, elle fait foi au '
                    .'moment de reveler.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'expression' => [
                            'type' => 'string',
                            'description' => 'Par exemple « 1d100 » ou « 1d20+4 ».',
                        ],
                        'raison' => [
                            'type' => 'string',
                            'description' => 'Ce que le jet decide, avec sa table '
                                .'des issues : « 1-20 : rien avant une semaine ; '
                                .'21-70 : une offre dans deux jours... ».',
                        ],
                        'difficulte' => ['type' => 'integer'],
                        'personnage' => [
                            'type' => 'string',
                            'description' => 'Qui est concerne, facultatif.',
                        ],
                    ],
                    'required' => ['expression', 'raison'],
                ],
            ],

            // Ce que le serveur tient a ta place. Tu le poses, il te le
            // rend au tour suivant : tu n'as plus a t'en souvenir, et la
            // table le voit sans que tu aies a le reecrire.
            'combat' => [
                'type' => 'object',
                'description' => 'Etat du combat, UNIQUEMENT pendant un combat et '
                    .'seulement quand il change. Hors combat, n\'envoie pas ce '
                    .'champ du tout. Le serveur l\'affiche a la table : ne le '
                    .'reecris pas dans ta narration.',
                'properties' => [
                    'termine' => [
                        'type' => 'boolean',
                        'description' => 'Vrai quand le combat s\'acheve. Le serveur '
                            .'efface alors l\'encart.',
                    ],
                    'ordre' => [
                        'type' => 'array',
                        'description' => 'Noms dans l\'ordre d\'initiative, allies et '
                            .'ennemis meles.',
                        'items' => ['type' => 'string'],
                    ],
                    'adversaires' => [
                        'type' => 'array',
                        'description' => 'Ce que les personnages peuvent VOIR : un '
                            .'ennemi dont ils ignorent la vigueur n\'a pas de PV '
                            .'affiches.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'nom' => ['type' => 'string'],
                                'pv' => ['type' => 'integer'],
                                'pv_max' => ['type' => 'integer'],
                                'etat' => [
                                    'type' => 'string',
                                    'description' => 'Blesse, a terre, en fuite, '
                                        .'inconscient.',
                                ],
                                'au_contact_de' => [
                                    'type' => 'string',
                                    'description' => 'Le personnage qu\'il engage. '
                                        .'Chaque assaillant supplementaire vaut -2 en '
                                        .'Defense a sa cible.',
                                ],
                            ],
                            'required' => ['nom'],
                        ],
                    ],
                    'plan' => [
                        'type' => 'object',
                        'description' => 'Le terrain, a n\'envoyer qu\'a L\'OUVERTURE '
                            .'du combat et quand il change vraiment. Le serveur le '
                            .'garde et te le rend a chaque round : ne le redecris pas.',
                        'properties' => [
                            'largeur' => [
                                'type' => 'integer',
                                'description' => 'Cases de gauche a droite, de 3 a '
                                    .self::PLAN_COTE_MAX.'. Colonnes nommees A, B, C...',
                            ],
                            'hauteur' => [
                                'type' => 'integer',
                                'description' => 'Cases de haut en bas, de 3 a '
                                    .self::PLAN_COTE_MAX.'. Lignes numerotees 1, 2, 3...',
                            ],
                            'echelle_m' => [
                                'type' => 'number',
                                'description' => 'Metres par case. 1.5 en D&D, et c\'est '
                                    .'la valeur par defaut.',
                            ],
                            'decor' => [
                                'type' => 'array',
                                'description' => 'Ce qui n\'est pas du sol nu. Donne les '
                                    .'cases concernees, pas une description.',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'type' => [
                                            'type' => 'string',
                                            'enum' => ['mur', 'eau', 'difficile', 'couvert'],
                                        ],
                                        'cases' => [
                                            'type' => 'array',
                                            'description' => 'Par exemple ["A1", "B1"].',
                                            'items' => ['type' => 'string'],
                                        ],
                                        'nom' => [
                                            'type' => 'string',
                                            'description' => 'Facultatif : « la fosse », '
                                                .'« le pont ».',
                                        ],
                                    ],
                                    'required' => ['type', 'cases'],
                                ],
                            ],
                        ],
                    ],
                    'positions' => [
                        'type' => 'array',
                        'description' => 'Qui se tient ou, APRES les deplacements de ce '
                            .'round. Donne TOUT LE MONDE, allies et ennemis : une case '
                            .'absente efface le pion. Sans plan declare, le serveur '
                            .'pose une grille simple a ta place.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'nom' => [
                                    'type' => 'string',
                                    'description' => 'Le MEME nom que dans `ordre`.',
                                ],
                                'case' => [
                                    'type' => 'string',
                                    'description' => 'Par exemple « B2 ».',
                                ],
                                'camp' => [
                                    'type' => 'string',
                                    'enum' => ['allie', 'ennemi'],
                                ],
                            ],
                            'required' => ['nom', 'case'],
                        ],
                    ],
                ],
            ],

            'temps' => [
                'type' => 'object',
                'description' => 'La date de jeu, a n\'envoyer QUE lorsqu\'elle '
                    .'change : un repas, une nuit, un trajet. Le serveur te la '
                    .'rend au tour suivant, tu n\'as pas a la retenir.',
                'properties' => [
                    'date' => [
                        'type' => 'string',
                        'description' => 'Telle que tu la tiens, par exemple '
                            .'« 14e jour depuis Bree » ou une date du calendrier.',
                    ],
                    'moment' => [
                        'type' => 'string',
                        'description' => 'Aube, matin, midi, apres-midi, soir, nuit.',
                    ],
                    'jours_ecoules' => [
                        'type' => 'integer',
                        'description' => 'Depuis le debut de la partie. Sert a '
                            .'decompter les rations (section 15).',
                    ],
                    'meteo' => [
                        'type' => 'string',
                        // Vocabulaire ferme : c'est lui qui choisit l'icone
                        // de la pendule, et un mot hors liste n'en donne
                        // aucune. Le MJ nuance dans sa narration, pas ici.
                        'enum' => [
                            'soleil', 'nuages', 'vent', 'brume',
                            'pluie', 'orage', 'neige', 'gel',
                        ],
                        'description' => 'Le ciel du moment, parmi ces huit '
                            .'mots : c\'est l\'icone de la pendule de la '
                            .'table. Pose-le a CHAQUE changement de temps, '
                            .'et des que ta narration en parle.',
                    ],
                ],
            ],

            'carte' => [
                'type' => 'object',
                'description' => 'La carte du monde que la table decouvre, '
                    .'dessinee par le serveur. A n\'envoyer QUE quand la '
                    .'geographie change : une route etablie entre deux lieux, '
                    .'un deplacement de personnage. Reprends les noms EXACTS '
                    .'des lieux du journal, et n\'y mets que ce que les '
                    .'joueurs SAVENT : un lieu secret n\'entre pas sur une '
                    .'carte (section 16). Dans la fiction, la carte est un '
                    .'OBJET : un personnage ne la consulte que s\'il en '
                    .'possede une dans son inventaire, et elle s\'achete '
                    .'chez un marchand ou se trouve en chemin. Toi, tu '
                    .'declares la geographie dans tous les cas : le serveur '
                    .'la dessine, qu\'on la tienne en main ou pas.',
                'properties' => [
                    'liens' => [
                        'type' => 'array',
                        'description' => 'Routes ou chemins que la fiction '
                            .'vient d\'etablir entre deux lieux connus.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'de' => ['type' => 'string'],
                                'vers' => ['type' => 'string'],
                            ],
                            'required' => ['de', 'vers'],
                        ],
                    ],
                    'positions' => [
                        'type' => 'array',
                        'description' => 'Ou se trouve chaque personnage DONT '
                            .'LA POSITION CHANGE. La compagnie peut etre '
                            .'dispersee : une entree par personnage.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'personnage' => ['type' => 'string'],
                                'lieu' => ['type' => 'string'],
                            ],
                            'required' => ['personnage', 'lieu'],
                        ],
                    ],
                    'faits' => [
                        'type' => 'array',
                        'description' => 'Un fait NOTABLE attache a un lieu, '
                            .'en une phrase courte : « Le forgeron y est '
                            .'mort. » Seulement quand il se passe quelque '
                            .'chose qui marque le lieu, et seulement ce que '
                            .'les joueurs savent.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'lieu' => ['type' => 'string'],
                                'texte' => ['type' => 'string'],
                            ],
                            'required' => ['lieu', 'texte'],
                        ],
                    ],
                ],
            ],
        ];

        // La bibliotheque d'ambiances : le champ n'existe que si des sons
        // sont deposes sur le serveur. Dossier vide, pas un token.
        $ambiances = app(AmbianceSonore::class)->catalogue();

        if ($ambiances !== []) {
            $proprietes['ambiance'] = [
                'type' => 'string',
                'enum' => [...$ambiances, 'silence'],
                'description' => 'L\'ambiance sonore de la scene, a ne changer '
                    .'QUE lorsque le decor change : taverne, voyage, combat. '
                    .'« silence » pour couper. Omets le champ le reste du '
                    .'temps, l\'ambiance en cours continue toute seule.',
            ];
        }

        // Le module images ne doit rien ajouter au prompt tant qu'il est
        // eteint : pas meme la description de ce champ.
        if ($campagne->imagesActivees()) {
            $proprietes['demande_image'] = [
                'type' => 'string',
                'description' => 'Description courte en anglais, dans le style '
                    .'« dark fantasy painting, cinematic lighting ». Uniquement aux '
                    .'moments forts : nouveau lieu, rencontre importante, boss.',
            ];
        }

        if ($modele?->cloture_allegee) {
            // Le schema allege ne RETIRE plus les aspects du jeu, il les
            // APLATIT (decision du 8 decembre 2026 : Haiku est le modele
            // principal, tout doit marcher avec lui). La lecon du banc du
            // 5 decembre reste la loi : les petits modeles remplissent mal
            // les GROS formulaires, jusqu'a oublier la cloture entiere. La
            // recette qui a marche pour la carte vaut partout : des
            // tableaux plats a consigne courte, et le serveur porte la
            // structure (jauge comptee a 4 etapes d'office, defauts de
            // compagnon, grille de combat posee par le serveur).
            // `jets_reveles` (tableau d'entiers) et `jets_differes` (deja
            // plat, et c'est l'echappatoire de GardeDesJets) restent
            // entiers.

            // Les menaces sans comptabilite : cle, titre, avance, ecartee.
            $proprietes['menaces'] = [
                'type' => 'array',
                'description' => 'Jauges SECRETES des menaces (section 16), '
                    .'invisibles des joueurs. Pose-en une par grande menace '
                    .'(cle et titre), puis fais-la avancer par `avance_de` '
                    .'quand le temps passe ou que les joueurs echouent : le '
                    .'serveur tient le compte et te dira quand elle est '
                    .'pleine. Pleine, elle frappe ; `ecartee`, elle '
                    .'disparait. N\'envoie que ce qui change.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'cle' => ['type' => 'string'],
                        'titre' => ['type' => 'string'],
                        'avance_de' => ['type' => 'integer'],
                        'ecartee' => ['type' => 'boolean'],
                    ],
                    'required' => ['cle'],
                ],
            ];

            // Les compagnons a cinq champs : le serveur fournit les defauts
            // du reste, et la mort reste irreversible comme pour tous.
            $proprietes['compagnons'] = [
                'type' => 'array',
                'description' => 'Compagnons, troupes et montures qui '
                    .'changent : recrutes, blesses, soignes, ou morts. '
                    .'N\'envoie QUE ce qui change, le serveur garde le '
                    .'reste. `nombre` compte les combattants d\'une troupe. '
                    .'Un compagnon mort ne revient pas.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'nom' => ['type' => 'string'],
                        'pv' => ['type' => 'integer'],
                        'pv_max' => ['type' => 'integer'],
                        'nombre' => ['type' => 'integer'],
                        'mort' => ['type' => 'boolean'],
                    ],
                    'required' => ['nom'],
                ],
            ];

            // Le plan tactique est la seule structure qui ne s'aplatit
            // pas : c'est une grille. Le serveur la pose donc d'office des
            // que des positions arrivent sans plan, et le modele ne fait
            // que placer les pions, un tableau plat de plus.
            unset($proprietes['combat']['properties']['plan']);

            // La carte se REDUIT : positions et faits, les deux tableaux
            // plats. Les routes, il n'a pas a les declarer, le serveur les
            // deduit de ses deplacements (`traveled_at`). `liens` reste aux
            // modeles complets, qui savent raconter une geographie sans la
            // parcourir.
            unset($proprietes['carte']['properties']['liens']);
            $proprietes['carte']['description'] = 'La carte du monde, dessinee '
                .'par le serveur. Quand un personnage CHANGE DE LIEU, envoie sa '
                .'position : la route se trace toute seule. Reprends les noms '
                .'EXACTS des lieux du journal, et n\'y mets que ce que les '
                .'joueurs SAVENT (section 16).';
        }

        return [
            'name' => self::CLOTURE,
            'description' => 'Enregistre le recit du tour et tout ce qu\'il a '
                .'change. Tu termines TOUJOURS par cet appel, une seule fois.',
            'input_schema' => [
                'type' => 'object',
                'properties' => $proprietes,
                // Sans cela, un tour pouvait se resoudre sans un mot pour
                // les joueurs.
                'required' => ['narration'],
            ],
        ];
    }
}
