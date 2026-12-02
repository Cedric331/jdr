<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\JournalType;
use App\Models\Campaign;
use App\Models\Turn;
use App\Services\Gm\Tools\OutilDeLecture;
use RuntimeException;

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
     * @param  iterable<OutilDeLecture>  $outils
     */
    public function __construct(
        private readonly iterable $outils,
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
    public function definitions(Campaign $campagne): array
    {
        $definitions = [];

        foreach ($this->outils as $outil) {
            $definitions[$outil->nom()] = $outil->definition();
        }

        ksort($definitions);

        $definitions[self::CLOTURE] = $this->definitionCloture($campagne);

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

        throw new RuntimeException("Outil inconnu : {$nom}");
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
     * @return array<string, mixed>
     */
    public function definitionCloture(Campaign $campagne): array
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
                    .'message n\'est vu que de son destinataire.',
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
                        'argent_pa' => ['type' => 'integer', 'description' => 'Nouveau total en pieces d\'argent.'],
                        'inventaire_ajoute' => ['type' => 'array', 'items' => ['type' => 'object']],
                        'inventaire_retire' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'etats' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'sequelles' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'statut' => [
                            'type' => 'string',
                            'enum' => ['vivant', 'mort', 'disparu', 'exile'],
                            'description' => 'La mort est definitive : pas de resurrection.',
                        ],
                        'ombre_lumiere' => [
                            'type' => 'integer',
                            'description' => 'Deplacement sur la barre, de −3 a +3 selon '
                                .'l\'acte. N\'envoie ce champ que si l\'ame du personnage '
                                .'a bouge, et dis TOUJOURS pourquoi dans `raison` : le '
                                .'serveur l\'affiche au joueur. A −10 le personnage est '
                                .'perdu et passe au service de l\'Ennemi.',
                        ],
                        'talents_ajoutes' => [
                            'type' => 'array',
                            'description' => 'Talents acquis, un tous les deux niveaux et '
                                .'seulement s\'il a ete pratique ou etudie en jeu.',
                            'items' => ['type' => 'string'],
                        ],
                        'langues_etudiees' => [
                            'type' => 'array',
                            'description' => 'Temps passe a apprendre une langue. Tu '
                                .'declares la METHODE et les semaines ; le serveur compte '
                                .'les points, franchit les paliers et annonce le niveau '
                                .'atteint. Ne tiens pas de total toi-meme.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'langue' => ['type' => 'string'],
                                    'methode' => [
                                        'type' => 'string',
                                        'enum' => ['professeur', 'immersion', 'livres'],
                                    ],
                                    'semaines' => ['type' => 'integer'],
                                ],
                                'required' => ['langue', 'methode', 'semaines'],
                            ],
                        ],
                        'raison' => ['type' => 'string'],
                    ],
                    'required' => ['personnage'],
                ],
            ],
            'journal' => [
                'type' => 'array',
                'description' => 'Faits durables a creer ou mettre a jour : PNJ '
                    .'rencontres et leur attitude, lieux et distances etablies, '
                    .'objets, quetes. Une distance inscrite ici devient definitive.',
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
                    .'ne produit aucun effet visible peut rester secret.',
                'items' => ['type' => 'integer'],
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
                    'meteo' => ['type' => 'string'],
                ],
            ],
        ];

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
