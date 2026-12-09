<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AiUsage;
use App\Enums\CampaignStatus;
use App\Enums\ImageStatus;
use App\Enums\MessageChannel;
use App\Enums\SheetStatus;
use App\Enums\TurnStatus;
use App\Jobs\RecapSeanceJob;
use App\Mail\PartieEnCorbeille;
use App\Mail\PartieRestauree;
use App\Models\AiModel;
use App\Models\AppSetting;
use App\Models\Campaign;
use App\Models\ChronicleEntry;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Economie\Bourse;
use App\Services\Economie\PayeurDeLaTable;
use App\Services\Gm\CostGuard;
use App\Services\Jeu\CampaignService;
use App\Services\Jeu\CarteDuMonde;
use App\Services\Jeu\CharacterService;
use App\Services\Jeu\ChroniqueService;
use App\Services\Jeu\ExportDeCampagne;
use App\Services\Jeu\FilDeLaPartie;
use App\Services\Jeu\HospitaliteService;
use App\Services\Jeu\LivreDeCampagne;
use App\Services\Jeu\PreferencesDeNotification;
use App\Services\Jeu\TurnService;
use App\Services\Voix\VoixDeLaPartie;
use App\Systemes\Contrat\SystemeDeJeu;
use App\Systemes\Registre;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class CampaignController extends Controller
{
    public function __construct(
        private readonly CampaignService $parties,
        private readonly TurnService $tours,
        private readonly CharacterService $personnages,
        private readonly Registre $systemes,
    ) {}

    public function index(PreferencesDeNotification $preferences): Response
    {
        $utilisateur = Auth::user();

        return Inertia::render('Parties/Index', [
            // La bourse de jetons, en tours : seulement quand l'economie
            // est allumee et que ce compte est facturable. L'admin ne paie
            // pas, il n'a pas de jauge.
            'bourse' => Bourse::active() && ! $utilisateur->is_admin ? [
                'tours' => app(Bourse::class)->solde($utilisateur),
            ] : null,
            // Les familles de courriels, nommees par le serveur : le
            // registre et l'ecran du compte doivent proposer les memes.
            'famillesDeNotification' => $preferences->familles(),
            // Et le reglage du COMPTE : ce qu'il coupe, aucune table ne
            // le rallume, et la cloche doit le dire plutot que de laisser
            // cocher une case sans effet.
            'notificationsDuCompte' => $preferences->pourLeCompte($utilisateur),
            // Les dernieres lignes de la Chronique du monde : la seule
            // histoire qui franchit la frontiere d'une partie. Elle meuble
            // le registre avec du vrai jeu, pas du decor, et rappelle que
            // ce qu'on y fait laisse une trace.
            'chronique' => ChronicleEntry::query()
                ->publiee()
                ->latest()
                ->limit(4)
                ->get()
                ->map(fn (ChronicleEntry $entree) => [
                    'id' => $entree->id,
                    'nom' => $entree->name,
                    'peuple' => $entree->people,
                    'destin' => $entree->fate->libelle(),
                    'destinCle' => $entree->fate->value,
                    'actes' => $entree->acts,
                ]),
            'parties' => $utilisateur->campaigns()
                ->with('ruleset:id,label,version,systeme')
                ->withCount('members')
                ->orderByDesc('last_played_at')
                ->orderByDesc('campaigns.created_at')
                ->get()
                ->map(fn (Campaign $partie) => [
                    'id' => $partie->id,
                    'slug' => $partie->slug,
                    'titre' => $partie->title,
                    'statut' => $partie->status->libelle(),
                    // La cle brute en plus du libelle : l'ecran colore la
                    // pastille sans avoir a comparer des chaines traduites.
                    'statutCle' => $partie->status->value,
                    'regles' => $partie->ruleset->nomComplet(),
                    // La cle du systeme, pour l'embleme grave de la carte :
                    // le registre reconnait un monde a sa figure avant de
                    // lire son nom.
                    'systeme' => $partie->ruleset->systeme,
                    'joueurs' => $partie->members_count,
                    'role' => $partie->pivot->role,
                    'derniereSeance' => $partie->last_played_at?->diffForHumans(),
                    // Le proprietaire, et lui seul : supprimer une partie
                    // efface l'histoire de toute la table.
                    'peutSupprimer' => $utilisateur->can('delete', $partie)
                        && ! $partie->enCorbeille(),
                    // La corbeille se voit de tous : chaque joueur doit
                    // savoir que ses donnees ont une echeance.
                    'enCorbeille' => $partie->enCorbeille(),
                    // L'hote seul a sa table n'attend qu'une heure : la
                    // date seule mentirait, il faut l'heure avec.
                    'suppressionRapide' => $partie->members_count <= 1,
                    'suppressionLe' => $partie->suppressionPrevueLe()
                        ?->translatedFormat($partie->members_count <= 1 ? 'j F \à H\hi' : 'j F'),
                    'peutRestaurer' => $partie->enCorbeille()
                        && $utilisateur->can('restaurer', $partie),
                    // Les courriels que CE joueur accepte pour CETTE
                    // table : la cloche de la carte les ouvre sans
                    // recharger quoi que ce soit.
                    'notifications' => $preferences->pourLaPartie($utilisateur, $partie),
                ]),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', Campaign::class);

        // Une version RESERVEE a l'administration n'est proposee qu'a un
        // compte admin : c'est ce qui garde la Terre du Milieu jouable par
        // son auteur sans la vendre a personne.
        $admin = (bool) Auth::user()?->is_admin;

        return Inertia::render('Parties/Creer', [
            // Les JEUX installes, pas les versions : l'hote choisit « Terre
            // du Milieu », pas « terre-du-milieu v3 ». Le numero de version
            // est une affaire d'import, et la partie epingle la derniere
            // publiee toute seule.
            //
            // Un jeu sans aucune version publiee n'est pas propose : le
            // choisir echouerait a la creation, et l'hote n'aurait aucun
            // moyen de comprendre pourquoi.
            'jeux' => collect($this->systemes->tous())
                ->map(fn (SystemeDeJeu $s): ?array => ($regles = Ruleset::derniereVersionDuSysteme($s->cle(), avecReservees: $admin)) === null
                    ? null
                    : [
                        'cle' => $s->cle(),
                        'nom' => $s->nom(),
                        'regles' => $regles->nomComplet(),
                        'reservee' => $regles->estReservee(),
                        'exempleUnivers' => $s->exempleDUnivers(),
                    ])
                ->filter()
                ->values(),
            'defauts' => Campaign::REGLAGES_PAR_DEFAUT,
            // Le choix du payeur ne se pose que si cette table sera
            // facturee : economie allumee, et hote qui n'est pas
            // administrateur (ses tables sont offertes).
            'economieActive' => Bourse::active() && ! $admin,
            // Le choix du modele vient du registre, pas d'une liste en dur :
            // activer ou retirer un modele est un geste d'administration.
            'modeles' => AiModel::disponiblesPour(AiUsage::Narration)
                ->map(fn (AiModel $m) => [
                    'id' => $m->model_id,
                    'nom' => $m->label,
                    'defaut' => in_array(
                        AiUsage::Narration->value,
                        $m->defaut_pour ?? [],
                        true,
                    ),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Campaign::class);

        $donnees = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            // Le jeu, ou une version precise pour rejouer une ancienne
            // edition. La version nommee l'emporte.
            'systeme' => ['nullable', 'string', 'max:64'],
            'ruleset_id' => ['nullable', 'integer', 'exists:rulesets,id'],
            'world_prompt' => ['nullable', 'string', 'max:4000'],
            'settings.longueur_narration' => ['nullable', 'in:sobre,court,moyen,long'],
            // Pas de `max_tokens` ici : c'est un garde-fou technique contre
            // l'emballement, pas un reglage de table. Le baisser n'economise
            // rien, cela coupe la reponse et le tour est paye pour rien.
            // Il reste ajustable dans l'administration.
            'settings.minuteur_secondes' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'settings.budget_seance_usd' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.modele_narration' => ['nullable', 'string', 'exists:ai_models,model_id'],
            'settings.images_enabled' => ['nullable', 'boolean'],
            'settings.images_quota_partie' => ['nullable', 'integer', 'min:0', 'max:500'],
            'settings.style_visuel' => ['nullable', 'string', 'max:300'],
            'settings.voix_openai_enabled' => ['nullable', 'boolean'],
            'settings.indices_mj' => ['nullable', 'boolean'],
            'settings.paiement' => ['nullable', 'in:tour_de_role,hote'],
        ]);

        $partie = $this->parties->creer(Auth::user(), $donnees);

        return redirect()
            ->route('parties.show', $partie)
            ->with('succes', 'Partie creee. Invitez vos joueurs avec le lien de la salle.');
    }

    /**
     * La salle de jeu.
     */
    public function show(Campaign $partie): Response
    {
        $this->authorize('view', $partie);

        $utilisateur = Auth::user();
        $tour = $partie->tourCourant();

        $fil = app(FilDeLaPartie::class)->fenetre($partie, $utilisateur);

        // La voix de CETTE partie : l'hote peut avoir coupe la voix payante,
        // et la salle doit promettre exactement ce que la route audio sert.
        $synthese = app(VoixDeLaPartie::class)->pour($partie);

        $maFiche = $partie->characters()
            ->where('user_id', $utilisateur->id)
            ->where('sheet_status', SheetStatus::Prete)
            ->first();

        // Le jeu de cette table, lu sur la version de regles qu'elle
        // epingle : c'est lui qui dit ce que chaque ligne de la fiche veut
        // dire, et ou mene le prochain palier.
        $systemeDeJeu = $this->systemes->pourLaPartie($partie);

        return Inertia::render('Parties/Salle', [
            'partie' => [
                'id' => $partie->id,
                'slug' => $partie->slug,
                'titre' => $partie->title,
                'statut' => $partie->status->value,
                'regles' => $partie->ruleset->nomComplet(),
                // Quel JEU se joue ici. Le navigateur s'en sert pour
                // resoudre la fiche et l'ecran de creation : la Terre du
                // Milieu montre une barre d'Ombre et des emplacements de
                // sac, D&D montrera une CA et des emplacements de sorts.
                'systeme' => $systemeDeJeu->cle(),
                'estHote' => $utilisateur->estHoteDe($partie),
                'minuteur' => (int) $partie->reglage('minuteur_secondes'),
                // L'heure du serveur, pour que le compte a rebours du tour
                // se calcule dans son referentiel : l'horloge d'un joueur
                // peut etre decalee de plusieurs minutes.
                'maintenant' => now()->format(DATE_RFC3339_EXTENDED),
                // Le bouton « Illustrer » n'apparait que si le module est
                // reellement en mesure de servir.
                'imagesActivees' => app(ImageProvider::class)
                    ->estActif($partie),
                // Sans personnage, un joueur ne peut rien faire d'autre que
                // bavarder : la salle le renvoie vers la creation.
                'lienPersonnage' => route('parties.personnage', $partie),
                // Quand le service local tourne, le fil joue son audio
                // plutot que de confier la lecture au navigateur, dont la
                // qualite depend du systeme de chaque joueur.
                'voixServeur' => $synthese->estActif(),
                // Le panneau de reglages ne peut pas promettre la meme chose
                // d'une voix locale et d'une voix distante : il doit savoir
                // laquelle parle.
                'voixMoteur' => $synthese->moteur(),
                'voixNom' => $synthese->voix(),
                // Le timbre reste un choix d'ecoute, propre a chaque joueur :
                // le texte, lui, est le meme pour toute la table. Sauf si
                // l'hote en a impose un, auquel cas le panneau du joueur
                // le dit au lieu de proposer un choix sans effet.
                'voixCatalogue' => $synthese->voixDisponibles(),
                'voixImposee' => $partie->reglage('voix_imposee'),
                // Le bouton « Carte » n'apparait que si le monde a au moins
                // un lieu : un bouton qui ouvre une toile vide est un
                // bouton mort.
                'carteDisponible' => app(CarteDuMonde::class)->existePour($partie),
                // La carte est un OBJET du jeu (9 decembre 2026) : elle ne
                // se consulte qu'avec une carte dans l'inventaire de SA
                // fiche. Le serveur continue de la dresser en arriere-plan
                // dans tous les cas : cachee, jamais figee.
                'carteEnMain' => $maFiche?->possedeUneCarte() ?? false,
                // Mise en place : tant que la partie est en brouillon, la
                // salle affiche qui manque plutot qu'un fil vide.
                'enMiseEnPlace' => $partie->status === CampaignStatus::Brouillon,
                'peutLancer' => $utilisateur->estHoteDe($partie)
                    && $partie->status === CampaignStatus::Brouillon
                    && $this->personnages->toutesPretes($partie),
                'sansFiche' => $this->personnages->enAttenteDeFiche($partie),
                // Une fiche en cours de fabrication n'est pas une fiche
                // absente : l'ecran de mise en place doit montrer que le MJ
                // travaille, pas reproposer de la creer.
                'ficheEnAttente' => $partie->characters()
                    ->where('user_id', $utilisateur->id)
                    ->where('sheet_status', SheetStatus::EnAttente)
                    ->exists(),
                // Des tires mais points pas encore places : le geste attendu
                // est de retourner les repartir, pas de creer une fiche.
                'ficheARepartir' => $partie->characters()
                    ->where('user_id', $utilisateur->id)
                    ->where('sheet_status', SheetStatus::Repartition)
                    ->exists(),
                // L'histoire est finie : plus de composeur, plus de tour, et
                // chacun se voit proposer son entree de Chronique.
                'terminee' => $partie->status === CampaignStatus::Terminee,
                // Les deux actions qui DEPENSENT. Elles n'apparaissent qu'a
                // qui peut les declencher, et elles annoncent la depense.
                'peutTerminer' => $utilisateur->can('terminer', $partie),
                'peutDemanderRecap' => $utilisateur->can('demanderRecap', $partie),
                // La table se ferme au lever de rideau. Le bouton disparait
                // au lieu de rester la et d'echouer silencieusement.
                'peutInviter' => $utilisateur->can('invite', $partie),
                // Le MJ ecrit la scene d'ouverture, dans un job : sans ces
                // deux-la, l'hote clique et ne voit plus rien bouger.
                'ouvertureEnCours' => $partie->opening_requested_at !== null,
                'ouvertureErreur' => $partie->opening_error,
                // Meme besoin pour l'epilogue : entre le clic sur
                // « Terminer » et la fin du job, l'hote doit voir que son
                // geste a pris. Borne a dix minutes : un worker tue net ne
                // passe par aucun catch, et une attente eternelle serait
                // pire que pas d'indicateur.
                'conclusionEnCours' => $partie->conclusion_requested_at !== null
                    && $partie->conclusion_requested_at->gt(now()->subMinutes(10)),
                // Les reglages que l'hote peut basculer en pleine partie,
                // avec, pour chacun, si l'administration l'autorise : un
                // interrupteur grise vaut mieux qu'un interrupteur menteur.
                'reglages' => $utilisateur->estHoteDe($partie) ? [
                    // Une table facturee se pilote en TOURS, jamais en
                    // dollars : les chiffres d'API sont notre cout de
                    // revient, et les montrer a un abonne reviendrait a
                    // afficher la marge. Les cles en dollars passent a
                    // null, le panneau les tait, la bourse les remplace.
                    'bourse' => $partie->facturee() ? [
                        'tours' => app(Bourse::class)->solde($partie->owner),
                        'dotation' => (int) $partie->owner->jetons_dotation,
                    ] : null,
                    'paiement' => (string) $partie->reglage('paiement'),
                    // Le budget de la seance, la ou le message de refus
                    // promet qu'il se regle : il n'existait que dans
                    // l'administration, et l'hote devait quitter la table
                    // pour debloquer sa propre partie.
                    'budgetSeance' => $partie->facturee()
                        ? null
                        : (float) $partie->reglage('budget_seance_usd', 5),
                    'images' => (bool) $partie->reglage('images_enabled', false),
                    'imagesQuotaPartie' => (int) $partie->reglage('images_quota_partie', 40),
                    'imagesFaites' => $partie->images()
                        ->where('status', '!=', ImageStatus::Echouee)
                        ->count(),
                    'styleVisuel' => (string) ($partie->reglage('style_visuel') ?? ''),
                    'imagesDisponibles' => AppSetting::actif(
                        'images_enabled', (bool) config('jdr.images.enabled'),
                    ) && is_string(config('services.openai.key'))
                        && config('services.openai.key') !== '',
                    'voixOpenai' => $partie->voixOpenAiActivee(),
                    // Le fournisseur global integre deja l'interrupteur
                    // d'administration et la cle : s'il ne parle pas OpenAI,
                    // la voix payante n'est pas disponible, quel que soit le
                    // reglage de la partie.
                    'voixOpenaiDisponible' => app(SpeechProvider::class)->moteur() === 'openai',
                    // Le MJ a-t-il le droit de souffler ? Eteint par
                    // defaut : chercher quoi faire est le jeu.
                    'indicesMj' => (bool) $partie->reglage('indices_mj', false),
                    // Les deux vrais leviers de cout et de plaisir. Ils
                    // n'existaient qu'a la creation : une table decouvre
                    // pourtant au bout d'une heure que la narration est
                    // trop longue, ou qu'elle veut un modele plus fin, et
                    // elle n'allait pas recreer la partie pour cela.
                    'longueurNarration' => (string) $partie->reglage('longueur_narration', 'long'),
                    // Table facturee : le modele est impose (celui des
                    // abonnes), le choix disparait au lieu de mentir.
                    'modeleNarration' => $partie->facturee()
                        ? null
                        : $partie->reglage('modele_narration'),
                    // CE QUE LA PARTIE A COUTE, la ou l'hote regle ce qui
                    // le fait couter. Le chiffre n'existait que dans
                    // l'administration : on reglait la longueur du recit
                    // et le modele du MJ sans voir ce qu'ils produisent.
                    'depenseSeance' => $partie->facturee() ? null : round(
                        app(CostGuard::class)->depenseSeance($partie), 2,
                    ),
                    'depensePartie' => $partie->facturee() ? null : round(
                        (float) $partie->aiCalls()->sum('cost_usd'), 2,
                    ),
                    'toursJoues' => $partie->turns()
                        ->where('status', TurnStatus::Resolu)
                        ->count(),
                    // Le timbre impose a toute la table, ou null. C'est le
                    // seul vrai levier d'economie sur la voix : deux
                    // joueurs sur deux timbres paient deux syntheses du
                    // MEME texte.
                    'voixImposee' => $partie->reglage('voix_imposee'),
                    'modeles' => $partie->facturee()
                        ? collect()
                        : AiModel::disponiblesPour(AiUsage::Narration)
                            ->map(fn (AiModel $m) => [
                                'id' => $m->model_id,
                                'nom' => $m->label,
                                'defaut' => in_array(
                                    AiUsage::Narration->value,
                                    $m->defaut_pour ?? [],
                                    true,
                                ),
                            ])->values(),
                ] : null,
            ],

            // Le « precedemment... », paye une fois et relu autant qu'on
            // veut. Il etait ecrit en base et affiche nulle part.
            'recap' => filled($partie->reglage('recap_seance'))
                ? [
                    'titre' => (string) $partie->reglage('recap_seance_titre', 'Précédemment'),
                    'texte' => (string) $partie->reglage('recap_seance'),
                    'date' => $partie->reglage('recap_seance_le'),
                ]
                : null,

            // Ce que SON personnage laisserait au monde. Toujours cherche
            // sur l'identifiant de celui qui demande : il n'existe aucun
            // chemin vers l'entree d'un autre, pas meme pour l'hote.
            'chronique' => $this->entreeDeChronique($partie, $utilisateur),

            // Ce que le serveur tient a la place du MJ : l'ordre
            // d'initiative, les PV connus des ennemis, la date du jour.
            // Vide hors combat, et c'est le cas le plus frequent.
            // Compagnons, troupes et montures encore vivants (section 21).
            // Les morts restent en base, parce que leur perte compte, mais
            // ils ne figurent plus parmi ceux qui suivent.
            'compagnons' => $partie->companions()
                ->vivants()
                ->with('character:id,name')
                ->orderBy('id')
                ->get()
                ->map(fn ($c) => [
                    'id' => $c->id,
                    'nom' => $c->name,
                    'genre' => $c->kind,
                    'valeurCombat' => $c->combat_value,
                    'pv' => $c->hp,
                    'pvMax' => $c->hp_max,
                    'arme' => $c->weapon,
                    'armure' => $c->armor,
                    'loyaute' => $c->loyalty->libelle(),
                    'aRompu' => $c->loyalty->aRompu(),
                    'nombre' => $c->estUneTroupe() ? $c->count : null,
                    'proprietaire' => $c->character?->name,
                    'note' => $c->note,
                ]),

            'combat' => $partie->combatEnCours(),
            'temps' => $partie->tempsDeJeu(),
            // L'ambiance sonore que le MJ a posee sur la scene. L'ecoute
            // reste un choix par joueur : le serveur ne dit que le decor.
            'ambiance' => $partie->ambiance,
            'tour' => $tour === null ? null : [
                'id' => $tour->id,
                'numero' => $tour->number,
                'statut' => $tour->status->value,
                // Un refus de budget laisse le tour OUVERT et complet :
                // sans ce drapeau, l'hote n'a plus aucun bouton, ni
                // « forcer » qui attend des joueurs, ni « relancer » qui
                // attend un echec. Il reste devant une table figee.
                'budgetRefuse' => $tour->budget_refused_at !== null,
                'attendus' => $this->tours->attendus($tour),
                // TOUTE la table, et son etat, pas seulement ceux qu'on
                // attend. « On attend encore Marc » ne s'affichait qu'une
                // fois qu'on avait valide soi-meme : avant cela, personne
                // ne savait s'il etait le dernier a faire patienter les
                // autres, ce qui est precisement le moment ou il faudrait
                // le savoir.
                'table' => $tour->participants()
                    ->get(['users.id', 'users.name'])
                    ->map(fn (User $u) => [
                        'id' => $u->id,
                        'nom' => $u->name,
                        'statut' => (string) $u->pivot->status,
                    ])
                    ->values(),
                'monStatut' => $tour->participants()
                    ->whereKey($utilisateur->id)
                    ->first()?->pivot?->status ?? 'en_attente',
                'premiereValidationA' => $tour->first_ready_at?->toIso8601String(),
                // Valider un tour sans avoir rien ecrit n'a pas de sens :
                // le bouton reste inerte tant qu'on n'a pas parle.
                'jAiEcrit' => $tour->messages()
                    ->where('user_id', $utilisateur->id)
                    ->exists(),
                // Et avoir parle n'est pas avoir agi DEVANT la table.
                // Valider est definitif : on confirme quand rien n'est
                // parti en public, parce que le cas le plus frequent est
                // un texte reste dans le champ, pas un choix de se taire.
                'jAiParlePublic' => $tour->messages()
                    ->where('user_id', $utilisateur->id)
                    ->where('channel', MessageChannel::Public)
                    ->exists(),
            ],
            'joueurs' => $partie->members()
                ->get(['users.id', 'users.name', 'users.is_admin',
                    'users.jetons_mois', 'users.jetons_recharge'])
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'nom' => $u->name,
                    'role' => $u->pivot->role,
                    'actif' => (bool) $u->pivot->active,
                    // Ce qu'il reste dans sa bourse, en tours. Visible de
                    // TOUTE la table, et c'est voulu : au tour de role, la
                    // partie se joue sur une cagnotte commune, et personne
                    // ne peut decider de recharger sans voir qui est a sec.
                    // Null hors economie : pas une colonne de zeros.
                    'tours' => $partie->facturee()
                        ? app(Bourse::class)->solde($u)
                        : null,
                ]),
            // Qui paie quoi a cette table. Null quand rien n'est facture :
            // l'ecran n'a alors rien a montrer.
            'paiement' => $partie->facturee()
                ? app(PayeurDeLaTable::class)->etatDeLaTable($partie)
                : null,
            // LE FIL, par fenetre de tours. Il se chargeait en entier,
            // ou presque : au vingt-neuvieme tour d'une vraie partie,
            // trois heures de recit arrivaient pour qu'on en lise le
            // dernier quart.
            'messages' => $fil['messages'],
            'filPremierTour' => $fil['premierTour'],
            'filPlusAncien' => $fil['plusAncien'],
            // Le sommaire de TOUTE la partie : des numeros et des titres de
            // scene, pas une ligne de texte. La table des tours ne liste
            // que ce que le fil contient, donc au tour cent elle ne menait
            // pas au tour douze.
            'sommaire' => app(FilDeLaPartie::class)->sommaire($partie),

            // Une fiche en cours de generation n'a pas de caracteristiques :
            // l'afficher montrerait un personnage vide.
            'maFiche' => $maFiche === null ? null : [
                'id' => $maFiche->id,
                'name' => $maFiche->name,
                'sheet' => $maFiche->ficheAffichee(),
                'compact_line' => $maFiche->compact_line,
                // Mort ou perdu, le personnage ne joue plus : le composeur
                // ferme la fiction et le dit, au lieu d'echouer en silence.
                'statut' => $maFiche->status->value,
            ],

            // Ce que chaque ligne de la fiche veut dire, en mots des REGLES.
            // Statique, donc jamais recalcule, et jamais redige : chaque
            // phrase est une citation verifiee par un test.
            'glossaire' => $systemeDeJeu->glossaire(),

            // Ce que disent les entrees du pack pour CETTE fiche : a quoi
            // sert une aptitude, un sort, un objet trouve en chemin. Rien
            // sans fiche : il n'y aurait rien a decrire.
            'notices' => $maFiche === null ? [] : $systemeDeJeu->noticesDeFiche(
                $maFiche->ficheAffichee(),
                (int) $partie->ruleset_id,
            ),
            'prochainPalierXp' => $maFiche === null
                ? null
                : $systemeDeJeu->prochainPalier(
                    (int) data_get($maFiche->ficheAffichee(), 'niveau', 1),
                ),

            // Le carnet personnel, charge pour CELUI qui demande. Il n'y a
            // aucun chemin vers celui d'un autre, et aucun vers le prompt.
            'notes' => (string) $partie->playerNotes()
                ->where('user_id', $utilisateur->id)
                ->value('content'),

            // Le journal est deja en base : l'afficher ne coute aucun token.
            // C'est l'IA qui le consulte par outil, pas l'inverse.
            // Dans l'ordre ou l'histoire les a produites. Le tri par type
            // etait un classement d'archive : il range bien, mais il perd
            // ce qui fait un journal, la suite des evenements. Le filtre
            // par type vit maintenant a l'ecran, ou il se defait d'un clic.
            'journal' => $partie->journalEntries()
                ->orderBy('id')
                ->get()
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'type' => $e->type->value,
                    'title' => $e->title,
                    'content' => $e->content,
                    'statut' => $e->status,
                    'attitude' => $e->attitude(),
                    // Les faits, separes du recit : ecrits en prose, ils se
                    // noient dans le texte.
                    'faits' => $e->faits(),
                    // La date du calendrier, pas l'heure reelle : une
                    // seance de deux heures peut couvrir trois semaines.
                    'dateDeJeu' => $e->dateDeJeu(),
                ]),

            'images' => $fil['images'],

            'jets' => $fil['jets'],
        ]);
    }

    /**
     * Les tours PRECEDENTS du fil, quand le joueur remonte.
     *
     * Deuxieme route du jeu a repondre en JSON, et pour la meme raison que
     * le carnet : la rendre par une redirection Inertia referait rendre la
     * salle entiere, donc reinitialiserait le fil qu'on est justement en
     * train de completer, au risque de couper une narration en cours de
     * diffusion.
     */
    public function fil(Request $request, Campaign $partie): JsonResponse
    {
        $this->authorize('view', $partie);

        $donnees = $request->validate([
            'avant_tour' => ['nullable', 'integer', 'min:1'],
            // Le sommaire saute a un tour precis : on ouvre la fenetre qui
            // le contient, au lieu de remonter tout ce qui le separe du
            // present.
            'autour_tour' => ['nullable', 'integer', 'min:1'],
            // Et la suite, quand on redescend depuis un saut : sans elle,
            // le tour vise devenait un cul-de-sac.
            'apres_tour' => ['nullable', 'integer', 'min:1'],
        ]);

        $fenetre = app(FilDeLaPartie::class)->fenetre(
            $partie,
            Auth::user(),
            isset($donnees['avant_tour']) ? (int) $donnees['avant_tour'] : null,
            isset($donnees['autour_tour']) ? (int) $donnees['autour_tour'] : null,
            isset($donnees['apres_tour']) ? (int) $donnees['apres_tour'] : null,
        );

        return response()->json($fenetre);
    }

    /**
     * Chercher dans le fil, pour les joueurs.
     *
     * « Comment s'appelait le forgeron, deja ? » Le MJ a sa recherche dans
     * le journal ; la table n'avait que sa memoire. On ne cherche que dans
     * ce que CE joueur peut lire, et chaque resultat porte son numero de
     * tour : le sommaire sait y sauter.
     */
    public function rechercher(Request $request, Campaign $partie): JsonResponse
    {
        $this->authorize('view', $partie);

        $donnees = $request->validate([
            'q' => ['required', 'string', 'max:120'],
        ]);

        return response()->json([
            'resultats' => app(FilDeLaPartie::class)->rechercher(
                $partie,
                Auth::user(),
                $donnees['q'],
            ),
        ]);
    }

    /**
     * La carte du monde, telle que la table l'a decouverte.
     *
     * En JSON : la modale la demande a son ouverture, pour etre a jour
     * sans recharger la salle. Elle ne montre que ce que le serveur a
     * accepte d'y poser, c'est-a-dire ce que les joueurs savent.
     */
    public function carte(Campaign $partie): JsonResponse
    {
        $this->authorize('view', $partie);

        return response()->json(app(CarteDuMonde::class)->pour($partie));
    }

    /**
     * Lancer la partie.
     *
     * Declenche l'unique appel qui ecrit la scene d'ouverture et pose le
     * journal de depart. Rien ne part d'ici : tout passe par la file.
     */
    public function lancer(Campaign $partie): RedirectResponse
    {
        $this->authorize('lancer', $partie);

        try {
            $this->parties->lancer($partie);
        } catch (RuntimeException $e) {
            return back()->with('erreur', $e->getMessage());
        }

        return back()->with('succes', 'Le MJ prépare la scène d\'ouverture.');
    }

    /**
     * Les reglages que l'hote peut basculer en pleine partie.
     *
     * Illustrations et voix payante sont des envies de table, pas des choix
     * d'installation : elles s'allument a la creation comme au milieu d'une
     * seance. Cote MJ, rien a prevenir : le champ `demande_image` et sa
     * consigne entrent dans le schema de `cloturer_tour` au tour suivant,
     * des que le module est actif pour la partie.
     */
    /**
     * Effacer le recapitulatif affiche en tete du fil.
     *
     * Le bandeau n'avait que « Replier » : un recap perime restait en tete
     * du fil pour toute la table. L'effacer est gratuit (aucun appel), et
     * c'est le geste de l'hote, comme le demander ; en redemander un
     * nouveau reste possible a tout moment.
     */
    public function supprimerRecap(Campaign $partie): RedirectResponse
    {
        $this->authorize('demanderRecap', $partie);

        $reglages = $partie->settings ?? [];

        unset($reglages['recap_seance'], $reglages['recap_seance_le'], $reglages['recap_seance_titre']);

        $partie->forceFill(['settings' => $reglages])->save();

        return back()->with('succes', 'Le récapitulatif est effacé.');
    }

    public function reglages(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('update', $partie);

        $donnees = $request->validate([
            // Facultatif : absent, l'ancien budget est conserve par la
            // fusion. L'exiger ferait echouer toute bascule qui ne
            // parlerait que des interrupteurs.
            'budget_seance_usd' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'images_enabled' => ['required', 'boolean'],
            'images_quota_partie' => ['sometimes', 'integer', 'min:0', 'max:500'],
            // Le theme parle au fournisseur d'IMAGES, jamais au MJ : il ne
            // coute pas un token de narration, et se change en pleine
            // partie sans rien faire sauter.
            'style_visuel' => ['sometimes', 'nullable', 'string', 'max:300'],
            'voix_openai_enabled' => ['required', 'boolean'],
            // Celui-la parle au MJ, donc il vit dans le bloc systeme : le
            // basculer fait sauter le prefixe en cache UNE fois, au tour
            // suivant. C'est le prix d'une montee de version de regles, et
            // il se paie une seule fois.
            'indices_mj' => ['sometimes', 'boolean'],
            // Le registre tranche quels modeles existent : une valeur
            // libre ferait partir un tour vers un modele retire, et
            // l'appel echouerait au moment de le payer.
            'longueur_narration' => ['sometimes', 'in:sobre,court,moyen,long'],
            'modele_narration' => ['sometimes', 'nullable', 'string', 'exists:ai_models,model_id'],
            // Le nom entre dans un chemin de fichier : il est verifie une
            // seconde fois a la lecture, contre le catalogue du moteur en
            // service, qui peut avoir change depuis.
            'voix_imposee' => ['sometimes', 'nullable', 'string', 'max:40'],
            // Qui paie les tours. Se change en pleine partie : une table
            // dont la cagnotte s'epuise doit pouvoir basculer sur l'hote
            // sans recreer la partie.
            'paiement' => ['sometimes', 'in:tour_de_role,hote'],
        ]);

        $partie->update([
            'settings' => [...$partie->settings, ...$donnees],
        ]);

        return back()->with('succes', 'Réglages de la partie enregistrés.');
    }

    /**
     * Fin de seance.
     *
     * Le recapitulatif part en LOT : personne n'attend, et le lot coute
     * moitie prix.
     */
    public function pause(Campaign $partie): RedirectResponse
    {
        $this->authorize('pause', $partie);

        $partie->update(['status' => CampaignStatus::EnPause]);

        RecapSeanceJob::dispatch($partie->id);

        return back()->with('succes', 'Partie mise en pause. Le récapitulatif sera prêt à la reprise.');
    }

    /**
     * L'entree de Chronique qu'un joueur doit confirmer, s'il en a une.
     *
     * Rien n'entre dans la Chronique sans son accord : c'est son personnage,
     * et ce qui s'y inscrit sera relu par des tables qu'il ne connait pas.
     * Une entree deja publiee est rendue aussi, pour qu'il voie ce qui a ete
     * retenu.
     *
     * @return array<string, mixed>|null
     */
    private function entreeDeChronique(Campaign $partie, User $utilisateur): ?array
    {
        $entree = app(ChroniqueService::class)->entreeDe($partie, $utilisateur);

        if ($entree === null) {
            return null;
        }

        return [
            'nom' => $entree->name,
            'faits' => $entree->acts,
            'changements' => $entree->world_changes,
            'sort' => $entree->fate->libelle(),
            'confirmee' => $entree->published,
        ];
    }

    /**
     * Un rappel de ce qui vient de se passer, en pleine partie.
     *
     * Ne renvoie pas l'histoire entiere a l'API : seulement les derniers
     * tours. Le reste est deja dans la memoire condensee, et le repayer pour
     * un texte lu en dix secondes serait une depense pure.
     */
    public function recap(Campaign $partie): RedirectResponse
    {
        $this->authorize('demanderRecap', $partie);

        RecapSeanceJob::dispatch($partie->id, RecapSeanceJob::TOURS_PAR_DEFAUT);

        return back()->with('succes', 'Le MJ prépare un rappel. Il apparaîtra en haut du fil.');
    }

    /**
     * Mettre un terme a la partie.
     *
     * Reserve a l'hote : clore la table met fin a l'histoire de tout le
     * monde, et l'epilogue coute un appel.
     */
    public function terminer(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('terminer', $partie);

        $donnees = $request->validate([
            'motif' => ['nullable', 'string', 'max:500'],
        ]);

        $motif = trim((string) ($donnees['motif'] ?? ''));

        try {
            $this->parties->terminer(
                $partie,
                $motif !== ''
                    ? "L'hote met un terme a la partie : {$motif}"
                    : 'L\'hote met un terme a la partie.',
            );
        } catch (RuntimeException $e) {
            return back()->with('erreur', $e->getMessage());
        }

        return back()->with('succes', 'Le MJ écrit l\'épilogue.');
    }

    /**
     * Reprise.
     *
     * La seance repart a zero pour le plafond de budget : sans cela, une
     * partie reprise le lendemain aurait deja consomme le sien.
     */
    public function reprendre(Campaign $partie): RedirectResponse
    {
        $this->authorize('reprendre', $partie);

        $this->parties->reprendre($partie);

        return back()->with('succes', 'Partie reprise. Bonne séance.');
    }

    /**
     * Mettre une partie a la corbeille.
     *
     * Le proprietaire, et personne d'autre : la policy refuse meme aux
     * administrateurs, parce que supprimer efface l'histoire de toute la
     * table et que cette decision appartient a qui l'a ouverte. Une partie
     * TERMINEE ne se supprime plus : elle garantit aux joueurs de pouvoir
     * recuperer leurs donnees pour toujours.
     *
     * La suppression n'est plus immediate : les joueurs la decouvraient
     * devant une porte close. La partie attend sept jours a la corbeille,
     * chacun recoit un courriel avec le lien d'export, et l'hote peut se
     * raviser. C'est `jdr:purger-parties` qui efface pour de bon ; la
     * cascade de la base fait alors son travail, en epargnant `ai_calls`
     * et la Chronique, qui appartiennent a d'autres.
     */
    public function destroy(Campaign $partie): RedirectResponse
    {
        $this->authorize('delete', $partie);

        if (! $partie->enCorbeille()) {
            $partie->update(['pending_deletion_at' => now()]);

            $suppressionLe = $partie->suppressionPrevueLe()
                ->translatedFormat('j F Y');

            // Tous les joueurs sauf celui qui vient de cliquer : il recoit
            // le message de confirmation, pas un avis sur son propre geste.
            $partie->members()
                ->whereKeyNot(Auth::id())
                ->get()
                ->each(fn (User $joueur) => Mail::to($joueur)->queue(
                    new PartieEnCorbeille(
                        titre: $partie->title,
                        prenom: $joueur->name,
                        suppressionLe: $suppressionLe,
                        lienExport: route('parties.export', $partie->slug),
                        lienPartie: route('parties.show', $partie->slug),
                    ),
                ));
        }

        // Seul a sa table, l'hote ne condamne que lui-meme : une heure pour
        // se raviser d'un clic malheureux, pas sept jours d'attente.
        if ($partie->hoteSeulALaTable()) {
            return redirect()
                ->route('parties.index')
                ->with('succes', "« {$partie->title} » est à la corbeille : vous êtes seul à "
                    .'cette table, la suppression devient définitive dans une heure. '
                    .'Vous pouvez la restaurer d\'ici là.');
        }

        return redirect()
            ->route('parties.index')
            ->with('succes', "« {$partie->title} » est à la corbeille : suppression le "
                .$partie->suppressionPrevueLe()->translatedFormat('j F')
                .'. Les joueurs sont prévenus, et vous pouvez la restaurer d\'ici là.');
    }

    /**
     * Ressortir une partie de la corbeille, tant que la purge n'est pas
     * passee.
     */
    public function restaurer(Campaign $partie): RedirectResponse
    {
        $this->authorize('restaurer', $partie);

        if ($partie->enCorbeille()) {
            $partie->update(['pending_deletion_at' => null]);

            // Une boucle qui s'ouvre doit se refermer : chaque joueur a
            // recu l'annonce d'une fin, certains ont exporte pour rien.
            // Memes destinataires que la mise a la corbeille.
            $partie->members()
                ->whereKeyNot(Auth::id())
                ->get()
                ->each(fn (User $joueur) => Mail::to($joueur)->queue(
                    new PartieRestauree(
                        titre: $partie->title,
                        prenom: $joueur->name,
                        lienPartie: route('parties.show', $partie->slug),
                    ),
                ));
        }

        return back()->with('succes', "« {$partie->title} » est restaurée.");
    }

    /**
     * Les notifications de CETTE table, pour celui qui demande.
     *
     * Le compte donne la regle generale, la table l'affine, et il suffit
     * qu'un des deux dise non. Chacun ne regle QUE pour lui : il n'y a
     * aucun chemin vers les preferences d'un autre, pas meme pour
     * l'hote.
     */
    public function notifications(
        Request $request,
        Campaign $partie,
        PreferencesDeNotification $preferences,
    ): JsonResponse {
        $this->authorize('view', $partie);

        $donnees = $request->validate([
            'notifications' => ['required', 'array'],
        ]);

        $preferences->enregistrerPourLaPartie(
            Auth::user(),
            $partie,
            $donnees['notifications'],
        );

        return response()->json(status: 204);
    }

    /**
     * Exporter ses donnees d'une partie, en un fichier JSON.
     *
     * Chaque MEMBRE, pour lui-meme : l'export contient exactement ce que
     * ce joueur peut lire a l'ecran, memes scopes que le fil. C'est la
     * portabilite promise par la page de confidentialite, en libre
     * service, et le lien que porte le courriel de corbeille.
     */
    public function exporter(Campaign $partie, ExportDeCampagne $export): JsonResponse
    {
        $this->authorize('view', $partie);

        return response()->json(
            $export->pour($partie, Auth::user()),
            200,
            [
                'Content-Disposition' => 'attachment; filename="jdr-'
                    .$partie->slug.'-'.now()->format('Y-m-d').'.json"',
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * Le livre de la campagne : l'histoire jouee, reliee pour le papier.
     *
     * Une campagne finie, ce sont des dizaines de milliers de mots que la
     * table a payes et aimes, et qui dormaient en base. Reserve aux
     * parties TERMINEES : on ne relie pas un livre dont l'histoire
     * s'ecrit encore. Seul le recit PUBLIC y entre : un livre se prete.
     */
    public function livre(Campaign $partie): View
    {
        $this->authorize('view', $partie);

        // Ouvert A TOUT MOMENT, et plus seulement sur une histoire close
        // (8 decembre 2026). Une campagne de trois mois se relit en cours
        // de route : c'est le souvenir qu'on montre, pas une recompense de
        // fin. Le livre d'une partie en cours s'arrete simplement au
        // dernier tour joue, sans epilogue, et se reliera plus complet la
        // semaine suivante.
        abort_if($partie->scenes()->doesntExist(), 404);

        return view('imprimables.livre', [
            'livre' => app(LivreDeCampagne::class)->relier($partie),
        ]);
    }

    /**
     * L'hote confie la table a un autre joueur.
     *
     * Confier n'est pas partir : l'ancien hote reste a la table, en joueur
     * ordinaire, et le nouveau pourra confier a son tour. Etre hote ne
     * doit jamais etre une prison (decision du 6 decembre 2026).
     */
    public function confierLHospitalite(
        Request $request,
        Campaign $partie,
        HospitaliteService $hospitalite,
    ): RedirectResponse {
        $this->authorize('update', $partie);

        $donnees = $request->validate([
            'user_id' => ['required', 'integer'],
        ]);

        $heritier = $partie->members()->whereKey($donnees['user_id'])->first();

        if ($heritier === null) {
            return back()->withErrors(['user_id' => 'Ce joueur n\'est pas à la table.']);
        }

        try {
            $hospitalite->transferer($partie, $heritier, Auth::user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['user_id' => $e->getMessage()]);
        }

        return back()->with('succes', "{$heritier->name} est maintenant l'hôte de la table.");
    }
}
