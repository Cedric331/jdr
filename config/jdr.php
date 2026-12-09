<?php

declare(strict_types=1);
use App\Systemes\Dnd5e\SystemeDnd5e;
use App\Systemes\TerreDuMilieu\SystemeTerreDuMilieu;

/**
 * Reglages globaux du jeu et garde-fous de cout.
 *
 * Aucun TARIF ici : les prix vivent dans la table `ai_prices`, modifiable
 * dans Filament. Ce fichier ne porte que des choix et des plafonds.
 *
 * Aucune CLE d'API ici non plus : elles restent dans le .env et ne sont lues
 * que par les fournisseurs, cote serveur.
 */
return [

    /*
    |---------------------------------------------------------------------
    | Modeles
    |---------------------------------------------------------------------
    |
    | Les modeles ne sont PAS configures ici : ils vivent dans la table
    | `ai_models`, pilotable depuis Filament. Changer de modele, en activer
    | un nouveau ou basculer le defaut d'un usage sont des gestes
    | d'administration, pas des deploiements.
    |
    | Une partie peut imposer le sien dans `campaigns.settings` ; sinon elle
    | suit le defaut du registre.
    |
    */

    /*
    |---------------------------------------------------------------------
    | Garde-fous de cout
    |---------------------------------------------------------------------
    |
    | Verifies par CostGuard AVANT chaque appel. Au-dela, l'appel est refuse
    | et trace dans `ai_calls` avec le statut `refuse`.
    |
    */
    'budget' => [
        'mensuel_usd' => (float) env('AI_BUDGET_MENSUEL_USD', 40),
        // Pas de plafond de seance ici : il est un REGLAGE DE PARTIE
        // (`settings.budget_seance_usd`), parce qu'une table ne vaut pas
        // l'autre. Seul le plafond mensuel est global.
        'alerte_pourcent' => (int) env('AI_ALERTE_POURCENT', 80),
        // Bascule automatique vers le modele actif le moins cher du
        // registre quand le seuil d'alerte est franchi.
        'bascule_modele_moins_cher' => (bool) env('AI_BASCULE_MODELE', false),

        // Au-dessus de ce cout REEL pour un seul tour, on journalise une
        // alerte : c'est le signe d'un tour anormal (boucle d'outils qui
        // fouille, sortie geante), et c'est la rentabilite par client qui
        // se joue. Zero eteint l'alerte.
        'alerte_tour_usd' => (float) env('AI_ALERTE_TOUR_USD', 0.30),

        // Le rapprochement quotidien avec la facture Anthropic alerte
        // au-dela de cet ecart relatif, en pourcent. Un tarif mal recopie
        // dans `ai_prices` fausserait tout en silence : c'est arrive.
        'ecart_alerte_pourcent' => (float) env('AI_ECART_ALERTE_POURCENT', 10),
    ],

    /*
    |---------------------------------------------------------------------
    | Economie des abonnes (decisions du 9 decembre 2026, docs/offres.md)
    |---------------------------------------------------------------------
    |
    | La monnaie du site est le jeton : 1 jeton = 1 tour de table avec le
    | modele des abonnes. L'INTERRUPTEUR, lui, vit dans `app_settings`
    | (`economie_active`, eteint par defaut) : tant qu'il est coupe, rien
    | ne change pour personne. Les tables dont l'hote est administrateur
    | ne sont jamais facturees et gardent le registre des modeles.
    |
    | Les identifiants Stripe (`price_...`) viennent du tableau de bord
    | Stripe : un produit par palier et par recharge. Vides, la boutique
    | s'affiche mais ne vend pas.
    |
    */
    'economie' => [
        // Le modele servi aux tables facturees, quel que soit le reglage
        // de la partie. Introuvable ou inactif : le defaut du registre
        // reprend la main, le jeu ne se bloque jamais pour un identifiant.
        'modele_abonnes' => env('JDR_MODELE_ABONNES', 'claude-haiku-4-5'),

        // L'essai gratuit : credite une fois, a la creation du compte.
        'jetons_offerts_inscription' => (int) env('JDR_JETONS_OFFERTS', 30),

        // L'avertissement part quand il reste moins que cette part de la
        // derniere dotation mensuelle.
        'alerte_restant_pourcent' => (int) env('JDR_ALERTE_RESTANT_POURCENT', 20),

        // 1 EUR = 70 jetons en abonnement, 60 en recharge : la recharge
        // depanne, l'abonnement reste le bon plan.
        'paliers' => [
            'feu_de_camp' => [
                'nom' => 'Le Feu de camp',
                'prix_eur' => 5,
                'jetons' => 350,
                'stripe_price' => env('STRIPE_PRIX_FEU_DE_CAMP'),
            ],
            'veillee' => [
                'nom' => 'La Veillée',
                'prix_eur' => 15,
                'jetons' => 1050,
                'stripe_price' => env('STRIPE_PRIX_VEILLEE'),
            ],
        ],
        'recharges' => [
            ['prix_eur' => 5, 'jetons' => 300, 'stripe_price' => env('STRIPE_PRIX_RECHARGE_5')],
            ['prix_eur' => 10, 'jetons' => 600, 'stripe_price' => env('STRIPE_PRIX_RECHARGE_10')],
            ['prix_eur' => 20, 'jetons' => 1200, 'stripe_price' => env('STRIPE_PRIX_RECHARGE_20')],
        ],
    ],

    /*
    |---------------------------------------------------------------------
    | Assemblage du prompt
    |---------------------------------------------------------------------
    |
    | L'ordre des blocs va du plus stable au plus changeant, et au plus
    | quatre points de cache sont poses. Les cibles servent a alerter quand
    | un bloc deborde, pas a tronquer : on prefere savoir.
    |
    */
    'prompt' => [
        'max_tokens' => (int) env('AI_MAX_TOKENS', 8000),

        // La reflexion ne se regle PAS ici : le mot pour l'eteindre vit dans
        // le registre `ai_models` (`mode_reflexion`), modele par modele,
        // parce que les modeles recents ne parlent pas tous le meme dialecte.

        // low | medium | high. `low` a ete essaye en vraie partie et rejete :
        // la narration y perd trop, et la qualite du MJ prime sur son cout
        // (decision du 5 decembre 2026). On reste donc a `high`, et on
        // l'envoie explicitement plutot que de subir un defaut d'API qui
        // pourrait changer sous nos pieds.
        'effort' => env('AI_EFFORT', 'high'),

        'cibles_tokens' => [
            'outils' => 800,
            'systeme' => 3000,
            'memoire' => 1500,
            'tours_recents' => 6000,
            'tour_courant' => 800,
        ],

        // Au-dela, un job de compactage resume le bloc des tours recents.
        'seuil_compactage' => 6000,

        // Nombre d'appels a l'API qu'un tour declenche en moyenne. Un tour
        // ou le MJ consulte une fiche puis lance deux des en vaut quatre, et
        // chacun relit tout le prefixe cache. Mesure sur une vraie partie :
        // 7 353 tokens ecrits, 22 059 relus, soit exactement trois
        // relectures. CostGuard s'en sert pour ne pas sous-evaluer.
        'allers_retours_estimes' => (int) env('AI_ALLERS_RETOURS', 4),

        // Le cache d'une heure coute deux fois l'ecriture mais survit aux
        // pauses : il est active quand les joueurs mettent plus de 5 minutes
        // entre deux tours.
        // Le cache de 5 minutes ne survit pas au rythme d'une vraie table :
        // a quinze tours par heure, les silences depassent souvent cinq
        // minutes, et chaque expiration fait REECRIRE tout le prefixe, ce qui
        // coute plus cher qu'un tour entier. Le cache d'une heure s'ecrit a
        // 2x au lieu de 1,25x, mais seulement sur le delta ajoute : il est
        // gagnant des que plus de 5 % des silences depassent cinq minutes.
        // Le seuil est donc bas, pour basculer AVANT d'avoir paye la penalite.
        'bascule_cache_1h_apres_secondes' => 120,
    ],

    /*
    |---------------------------------------------------------------------
    | Deroule d'un tour
    |---------------------------------------------------------------------
    */
    'tour' => [
        // Part de la PREMIERE validation, pas de l'ouverture du tour.
        'minuteur_secondes' => (int) env('JDR_MINUTEUR_SECONDES', 180),

        // Limitation de debit par joueur.
        'messages_par_minute' => (int) env('JDR_MESSAGES_PAR_MINUTE', 10),
    ],

    /*
    |---------------------------------------------------------------------
    | Module images (OpenAI)
    |---------------------------------------------------------------------
    |
    | Interrupteur GLOBAL. Le second est dans `campaigns.settings` : les deux
    | doivent etre actifs. Eteint, le module n'ajoute aucun token au prompt.
    |
    */
    'images' => [
        'enabled' => (bool) env('IMAGES_ENABLED', false),
        'quota_seance' => (int) env('IMAGES_QUOTA_SEANCE', 5),

        // Budget SEPARE de celui de la narration : une image ne doit jamais
        // empecher un tour de se resoudre, ni l'inverse. A zero, seul le
        // quota limite.
        'budget_usd' => (float) env('IMAGES_BUDGET_USD', 0),

        // Taille et qualite basses par defaut : une illustration est un
        // agrement, pas le jeu.
        // Le catalogue d'OpenAI se renouvelle, et les modeles retires
        // repondent « The model does not exist », ce qui se lit comme une
        // faute de frappe et non comme un modele disparu. Verifier ce que
        // la cle voit vraiment (GET /v1/models) avant de soupconner le
        // code : gpt-image-1 et dall-e-3 n'existaient deja plus en
        // decembre 2026.
        'modele' => env('IMAGES_MODELE', 'gpt-image-2'),
        'taille' => env('IMAGES_TAILLE', '1024x1024'),
        'qualite' => env('IMAGES_QUALITE', 'low'),
        'disque' => env('IMAGES_DISQUE', 'public'),
    ],

    /*
    |---------------------------------------------------------------------
    | Voix du maitre du jeu
    |---------------------------------------------------------------------
    |
    | Synthese LOCALE, servie par le conteneur `tts`. Aucun appel sortant,
    | aucun cout par caractere, et le meme son pour tous les joueurs quel
    | que soit leur navigateur.
    |
    | Vide, l'application retombe sur la voix du navigateur, dont la
    | qualite depend du systeme de chacun.
    |
    */
    'voix' => [
        // Qui parle. `openai` ne prend la main que si sa cle existe :
        // sinon le conteneur local reste le repli gratuit, et le navigateur
        // le repli du repli. Aucune de ces marches ne casse l'application.
        'moteur' => env('VOIX_MOTEUR', 'piper'),

        'url' => env('VOIX_URL', ''),

        // L'audio est garde sur disque, nomme d'apres l'empreinte du texte :
        // une narration n'est synthetisee qu'une fois, meme si quatre
        // joueurs l'ecoutent.
        'disque' => env('VOIX_DISQUE', 'local'),

        // Age au-dela duquel un fichier audio est efface, en jours.
        //
        // SEPT et non trente. Effacer ne perd rien : le fichier est nomme
        // d'apres l'empreinte du texte et se resynthetise a l'identique.
        // Garder un mois d'audio, c'est donc payer du disque pour des
        // narrations que plus personne ne reecoutera, et le chemin porte
        // le timbre, donc autant de copies que de voix ecoutees. Une
        // semaine couvre largement la reecoute d'une seance et celle d'une
        // table qui reprend le fil la semaine suivante.
        //
        // A zero, aucune purge.
        'retention_jours' => (int) env('VOIX_RETENTION_JOURS', 7),

        // Plafond MENSUEL de caracteres synthetises, tous joueurs confondus.
        // La synthese distante se facture au caractere : sans plafond, une
        // soiree de reecoutes ou une boucle se liraient sur la facture et
        // nulle part ailleurs. Atteint, le serveur se tait et le navigateur
        // reprend la main. A zero, aucun plafond.
        'plafond_caracteres' => (int) env('VOIX_PLAFOND_CARACTERES', 1000000),

        'openai' => [
            // Le seul modele du catalogue qui accepte une direction de jeu
            // (`instructions`) : c'est elle qui separe une narration jouee
            // d'une narration recitee.
            'modele' => env('VOIX_OPENAI_MODELE', 'gpt-4o-mini-tts'),

            // La voix servie a qui n'a rien choisi. `cedar` et `marin`
            // sont les deux seules que la documentation recommande : les
            // onze autres viennent des modeles `tts-1` et recitent au lieu
            // de jouer, ce que la table a entendu avant qu'on le sache.
            'defaut' => env('VOIX_OPENAI_DEFAUT', 'cedar'),

            // LA LANGUE AVANT LE JEU, et c'est une correction de fond.
            //
            // Aucune voix du catalogue OpenAI n'est francaise : leur
            // documentation le dit elle-meme, « les voix sont actuellement
            // optimisees pour l'anglais ». Les treize lisent le francais
            // avec l'accent anglo-saxon, et la table l'entend.
            //
            // Ce que la meme documentation donne, c'est l'ACCENT parmi ce
            // que `instructions` sait diriger. La consigne ouvre donc la
            // direction : ce qui vient avant pese plus lourd, et ce point
            // n'est pas negociable quand les suivants le sont.
            'style_langue' => env(
                'VOIX_STYLE_LANGUE',
                'Tu es un conteur francais et le francais est ta langue '
                .'maternelle. Accent francais de France, neutre et naturel, '
                .'SANS la moindre coloration anglaise ou americaine : '
                .'voyelles et nasales francaises, R francais, liaisons '
                .'justes, finales non diphtonguees. Ne prononce jamais un '
                .'mot a l\'anglaise.',
            ),

            // La direction de jeu. C'est elle, bien plus que le timbre, qui
            // separe une narration recitee d'une narration jouee : le meme
            // moteur sans consigne lit la replique d'un garde du ton dont il
            // decrit une piece vide.
            'style_recit' => env(
                'VOIX_STYLE_RECIT',
                'Conteur de jeu de role autour d\'une table. Voix grave et posee, '
                .'debit lent, silences marques aux changements de plan. Raconte, '
                .'ne declame pas.',
            ),

            'style_dialogue' => env(
                'VOIX_STYLE_DIALOGUE',
                'Replique incarnee : change de registre par rapport au recit, '
                .'joue l\'emotion et l\'intention du personnage qui parle, plus '
                .'vif et plus proche que la narration.',
            ),
        ],
    ],

    /*
    |---------------------------------------------------------------------
    | Systeme de regles par defaut
    |---------------------------------------------------------------------
    */
    'ruleset_par_defaut' => env('JDR_RULESET', 'terre-du-milieu'),

    /*
    |---------------------------------------------------------------------
    | Les jeux installes
    |---------------------------------------------------------------------
    |
    | Le moteur sait resoudre un tour de table ; ce qu'est un personnage et
    | ce qui arrive quand on lance un de appartient a l'un de ces systemes.
    | Une version de regles designe le sien (`rulesets.systeme`), et une
    | partie en herite en epinglant sa version.
    |
    | Une cle absente d'ici est REFUSEE a l'import : une version importee
    | sous un moteur qui n'existe pas est injouable, et le decouvrir au
    | moment ou la table s'assied coute une soiree.
    |
    */
    'systeme_par_defaut' => env('JDR_SYSTEME', 'terre-du-milieu'),

    'systemes' => [
        'terre-du-milieu' => SystemeTerreDuMilieu::class,

        // Les regles sont en base et consultables ; le moteur arrive en
        // phase C. Tant qu'aucune version n'est PUBLIEE, le jeu n'est
        // propose a personne et aucune table ne peut s'y asseoir.
        'dnd5e' => SystemeDnd5e::class,
    ],

    // L'adresse de contact des pages legales. Depuis que l'inscription est
    // publique, le site doit dire a qui ecrire ; l'editeur reste anonyme
    // (site non professionnel, l'hebergeur repond de son identite), mais
    // un courriel de contact est du. A faire pointer vers une vraie boite.
    'contact' => env('JDR_CONTACT', 'contact@web-discovery.fr'),

    // L'identite PROFESSIONNELLE de l'editeur. Tant que `nom` est vide,
    // les mentions legales gardent l'anonymat de l'art. 6 III-2 LCEN
    // (edition non professionnelle) : cet anonymat devient ILLEGAL au
    // premier euro encaisse. Remplir ces champs (et designer un mediateur
    // de la consommation) fait partie de l'ouverture de la boutique, au
    // meme titre que les cles Stripe : c'est un reglage, pas un
    // deploiement.
    'editeur' => [
        'nom' => env('JDR_EDITEUR_NOM'),
        'statut' => env('JDR_EDITEUR_STATUT', 'Entrepreneur individuel'),
        'siren' => env('JDR_EDITEUR_SIREN'),
        'adresse' => env('JDR_EDITEUR_ADRESSE'),
        // Le mediateur de la consommation, obligatoire pour vendre a des
        // particuliers (art. L612-1 du code de la consommation) :
        // l'adhesion se souscrit aupres d'un mediateur agree, puis son nom
        // et son site s'inscrivent ici.
        'mediateur_nom' => env('JDR_MEDIATEUR_NOM'),
        'mediateur_site' => env('JDR_MEDIATEUR_SITE'),
    ],

    // Au bout de combien d'heures de tour ouvert la table relance ses
    // absents par courriel. Une relance par joueur et par tour, jamais
    // plus : c'est un rappel entre les seances, pas du harcelement.
    'relance_heures' => (int) env('JDR_RELANCE_HEURES', 24),

    // La bibliotheque d'ambiances sonores : des fichiers deposes la, rien
    // de plus. Le nom du fichier est le nom de l'ambiance, et le MJ recoit
    // la liste dans son schema de cloture. Dossier vide : pas un token.
    'ambiances_dossier' => env('JDR_AMBIANCES_DOSSIER', storage_path('app/ambiances')),

];
