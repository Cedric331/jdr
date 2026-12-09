<?php

declare(strict_types=1);

use App\Http\Controllers\AmbianceController;
use App\Http\Controllers\BoutiqueController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CharacterController;
use App\Http\Controllers\ChroniqueController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\NoteController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TurnController;
use App\Http\Controllers\VoixController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    // Un joueur connecte n'a rien a faire sur la page d'accueil : ses
    // parties l'attendent.
    return Auth::check()
        ? redirect()->route('parties.index')
        : Inertia::render('Accueil');
})->name('accueil');

/*
|--------------------------------------------------------------------------
| Pages legales
|--------------------------------------------------------------------------
|
| Dues depuis que l'inscription est publique : le site collecte le nom et
| l'adresse de n'importe qui, il doit dire qui l'edite et ce qu'il fait
| des donnees. Publiques, evidemment.
|
*/
Route::get('/mentions-legales', fn () => Inertia::render('Legal/MentionsLegales', [
    'contact' => config('jdr.contact'),
    // L'identite professionnelle, quand elle est remplie : l'anonymat de
    // l'art. 6 III-2 LCEN ne survit pas au premier euro encaisse.
    'editeur' => [
        'nom' => config('jdr.editeur.nom'),
        'statut' => config('jdr.editeur.statut'),
        'siren' => config('jdr.editeur.siren'),
        'adresse' => config('jdr.editeur.adresse'),
    ],
]))->name('mentions-legales');

Route::get('/confidentialite', fn () => Inertia::render('Legal/Confidentialite', [
    'contact' => config('jdr.contact'),
]))->name('confidentialite');

Route::get('/conditions-generales', fn () => Inertia::render('Legal/ConditionsGenerales', [
    'contact' => config('jdr.contact'),
]))->name('conditions-generales');

Route::get('/conditions-de-vente', fn () => Inertia::render('Legal/ConditionsDeVente', [
    'contact' => config('jdr.contact'),
    'editeur' => [
        'nom' => config('jdr.editeur.nom'),
        'statut' => config('jdr.editeur.statut'),
        'siren' => config('jdr.editeur.siren'),
        'adresse' => config('jdr.editeur.adresse'),
        'mediateurNom' => config('jdr.editeur.mediateur_nom'),
        'mediateurSite' => config('jdr.editeur.mediateur_site'),
    ],
    // La grille vient de la MEME configuration que la boutique : un texte
    // recopie divergerait un jour, et une CGV qui ment est un litige.
    'paliers' => collect((array) config('jdr.economie.paliers', []))
        ->map(fn (array $p, string $cle) => [
            'cle' => $cle,
            'nom' => $p['nom'],
            'prix' => $p['prix_eur'],
            'tours' => $p['jetons'],
        ])->values(),
    'recharges' => collect((array) config('jdr.economie.recharges', []))
        ->map(fn (array $r) => ['prix' => $r['prix_eur'], 'tours' => $r['jetons']])
        ->values(),
]))->name('conditions-de-vente');

/*
|--------------------------------------------------------------------------
| Invitations
|--------------------------------------------------------------------------
|
| L'inscription est fermee. Le meme lien sert aux deux cas : un invite deja
| inscrit rejoint la partie, un nouveau passe par le formulaire.
|
*/
Route::get('/rejoindre/{token}', [InvitationController::class, 'rejoindre'])
    ->name('invitations.rejoindre');

Route::middleware('auth')->group(function (): void {
    // Les boucles d'ambiance sonore : du decor, pas un secret de partie,
    // mais derriere un compte quand meme.
    // Le nom d'une ambiance EST le nom du fichier depose, et ce jeu se
    // joue en francais : « Foret de nuit.ogg » s'appelle « Forêt de
    // nuit ». Une contrainte en ASCII le listait au catalogue puis
    // rendait 404 a l'ecoute. Ce qui ferme la porte aux traversees n'est
    // pas cette expression mais la comparaison au catalogue REEL dans
    // AmbianceSonore ; on exclut ici ce qui ne peut pas etre un nom de
    // fichier, rien de plus.
    Route::get('/ambiances/{nom}', [AmbianceController::class, 'ecouter'])
        ->where('nom', '[^/\\\\]+')
        ->name('ambiances.ecouter');

    Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profil', [ProfileController::class, 'update'])->name('profile.update');
    // Les familles de courriels que ce compte accepte. En JSON, comme
    // les reglages de lecture : une redirection Inertia rendrait toute
    // la page pour une case a cocher.
    Route::patch('/profil/notifications', [ProfileController::class, 'notifications'])
        ->name('profile.notifications');

    // Les reglages de lecture, en JSON et sans redirection : ils partent en
    // silence a chaque changement, comme le carnet.
    Route::patch('/profil/lecture', [ProfileController::class, 'lecture'])
        ->middleware('throttle:60,1')
        ->name('profile.lecture');
    // L'export du compte entier : la portabilite en libre service, meme
    // throttle que l'export d'une partie, le fichier peut etre lourd.
    Route::get('/profil/export', [ProfileController::class, 'exporter'])
        ->middleware('throttle:notes')
        ->name('profile.export');
    Route::delete('/profil', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('/parties', [CampaignController::class, 'index'])->name('parties.index');

    // La boutique : abonnements et recharges de jetons. Les webhooks
    // Stripe, eux, arrivent sur /stripe/webhook, route posee par Cashier.
    Route::get('/boutique', [BoutiqueController::class, 'index'])->name('boutique');
    Route::post('/boutique/abonnement/{palier}', [BoutiqueController::class, 'abonner'])
        ->name('boutique.abonner');
    Route::post('/boutique/recharge/{recharge}', [BoutiqueController::class, 'recharger'])
        ->whereNumber('recharge')
        ->name('boutique.recharger');
    Route::get('/boutique/portail', [BoutiqueController::class, 'portail'])
        ->name('boutique.portail');

    // La Chronique du monde entiere : le registre n'en montre que les
    // dernieres lignes.
    Route::get('/chronique', [ChroniqueController::class, 'index'])
        ->name('chronique.index');
    Route::get('/parties/creer', [CampaignController::class, 'create'])->name('parties.create');
    Route::post('/parties', [CampaignController::class, 'store'])->name('parties.store');

    Route::prefix('/parties/{partie:slug}')->group(function (): void {
        Route::get('/', [CampaignController::class, 'show'])->name('parties.show');
        Route::delete('/', [CampaignController::class, 'destroy'])->name('parties.destroy');
        // La corbeille se referme : tant que la purge n'est pas passee,
        // le proprietaire peut se raviser.
        Route::post('/restaurer', [CampaignController::class, 'restaurer'])
            ->name('parties.restaurer');

        // Les notifications de CETTE table : le compte donne la regle,
        // la table l'affine. Reglable par chaque membre, pour lui seul.
        Route::patch('/notifications', [CampaignController::class, 'notifications'])
            ->name('parties.notifications');

        // Ses donnees, en un fichier : la portabilite promise par la page
        // de confidentialite, en libre service. C'est aussi le lien que
        // porte le courriel de corbeille.
        Route::get('/export', [CampaignController::class, 'exporter'])
            ->middleware('throttle:notes')
            ->name('parties.export');

        // Le livre de la campagne : l'histoire jouee, reliee pour le
        // papier. Parties terminees seulement.
        Route::get('/livre', [CampaignController::class, 'livre'])
            ->name('parties.livre');

        // L'hote peut confier la table a un autre joueur, a tout moment :
        // etre hote ne doit jamais etre une prison (6 decembre 2026).
        Route::post('/hote', [CampaignController::class, 'confierLHospitalite'])
            ->name('parties.hote');

        // Creation du personnage. Les des sont lances par le serveur a la
        // premiere demande, et ne sont plus jamais relances : la limitation
        // de debit protege le budget, pas le hasard.
        Route::get('/personnage', [CharacterController::class, 'show'])
            ->name('parties.personnage');
        Route::post('/personnage', [CharacterController::class, 'store'])
            ->middleware('throttle:messages')
            ->name('parties.personnage.store');
        // La deuxieme marche des jeux a repartition libre : les des sont
        // tires, le joueur place son capital de points ou le delegue au MJ,
        // et c'est seulement la que la generation part en file.
        Route::post('/personnage/repartir', [CharacterController::class, 'repartir'])
            ->middleware('throttle:messages')
            ->name('parties.personnage.repartir');
        Route::post('/personnage/retoucher', [CharacterController::class, 'retoucher'])
            ->middleware('throttle:messages')
            ->name('parties.personnage.retoucher');
        Route::post('/personnage/valider', [CharacterController::class, 'valider'])
            ->name('parties.personnage.valider');
        // La fiche sur PAPIER : une page d'impression dediee, pas la salle
        // passee a l'imprimante.
        Route::get('/personnage/imprimer', [CharacterController::class, 'imprimer'])
            ->name('parties.personnage.imprimer');

        Route::post('/invitations', [InvitationController::class, 'store'])
            ->name('parties.invitations.store');
        Route::delete('/invitations/{token}', [InvitationController::class, 'destroy'])
            ->name('parties.invitations.destroy');

        // Limitation de debit : un joueur ne peut pas noyer la table, ni
        // gonfler le bloc des tours recents du prompt.
        Route::post('/messages', [MessageController::class, 'store'])
            ->middleware('throttle:messages')
            ->name('parties.messages.store');
        Route::patch('/messages/{message}', [MessageController::class, 'update'])
            ->name('parties.messages.update');
        Route::delete('/messages/{message}', [MessageController::class, 'destroy'])
            ->name('parties.messages.destroy');

        // Les tours precedents du fil, quand le joueur remonte. En JSON,
        // pour la meme raison que le carnet : une redirection Inertia
        // rendrait la salle entiere et reinitialiserait le fil qu'on est
        // en train de completer.
        Route::get('/fil', [CampaignController::class, 'fil'])
            ->middleware('throttle:notes')
            ->name('parties.fil');

        // Chercher dans le fil : « comment s'appelait le forgeron ? ».
        // En JSON comme le fil, et sous le meme quota.
        Route::get('/recherche', [CampaignController::class, 'rechercher'])
            ->middleware('throttle:notes')
            ->name('parties.recherche');

        // La carte du monde, dessinee par le serveur. En JSON : la modale
        // la demande a l'ouverture, pour etre a jour sans recharger la
        // salle.
        Route::get('/carte', [CampaignController::class, 'carte'])
            ->middleware('throttle:notes')
            ->name('parties.carte');

        // Le carnet personnel. Sauvegarde automatique, donc son propre
        // quota : celui des messages est calibre sur ce qu'un joueur ECRIT
        // a la table, pas sur ce qu'il griffonne dans son coin.
        Route::put('/notes', [NoteController::class, 'update'])
            ->middleware('throttle:notes')
            ->name('parties.notes');

        Route::post('/tour/valider', [TurnController::class, 'valider'])->name('parties.tour.valider');
        Route::post('/tour/passer', [TurnController::class, 'passer'])->name('parties.tour.passer');
        Route::post('/tour/forcer', [TurnController::class, 'forcer'])->name('parties.tour.forcer');
        Route::post('/tour/relancer', [TurnController::class, 'relancer'])->name('parties.tour.relancer');

        // Soumis au meme quota et au meme budget que les demandes du MJ.
        Route::post('/illustrer', [ImageController::class, 'store'])
            ->middleware('throttle:messages')
            ->name('parties.illustrer');

        // L'audio d'un message. Meme autorisation que le texte : le son
        // d'un message prive ne doit pas etre telechargeable par les autres.
        // Et un quota : chaque synthese pas encore en cache se paie, en CPU
        // ou en caracteres factures.
        Route::get('/voix/{message}', [VoixController::class, 'message'])
            ->middleware('throttle:voix')
            ->name('parties.voix');

        // Un extrait, pour entendre une voix avant de la choisir dans les
        // reglages. Declaree APRES, le segment etant fixe elle ne peut pas
        // etre confondue avec un identifiant de message.
        Route::get('/voix-essai', [VoixController::class, 'essai'])
            ->middleware('throttle:voix')
            ->name('parties.voix.essai');

        // Les reglages que l'hote bascule en pleine partie : illustrations
        // et voix payante.
        Route::patch('/reglages', [CampaignController::class, 'reglages'])
            ->name('parties.reglages');

        Route::post('/lancer', [CampaignController::class, 'lancer'])->name('parties.lancer');
        Route::post('/pause', [CampaignController::class, 'pause'])->name('parties.pause');
        // Reserve a l'hote : clore la table met fin a l'histoire de tous,
        // et l'epilogue coute un appel.
        Route::post('/terminer', [CampaignController::class, 'terminer'])->name('parties.terminer');

        // Ce qu'un personnage laisse au monde. Toujours cherche sur
        // l'identifiant de celui qui demande : il n'existe aucun chemin vers
        // l'entree d'un autre, pas meme pour l'hote.
        Route::post('/chronique', [ChroniqueController::class, 'update'])
            ->name('parties.chronique');
        Route::post('/reprendre', [CampaignController::class, 'reprendre'])->name('parties.reprendre');

        // Un rappel demande en pleine partie. Facture, donc reserve a
        // l'hote, et limite aux derniers tours.
        Route::post('/recap', [CampaignController::class, 'recap'])
            ->middleware('throttle:messages')
            ->name('parties.recap');
        // L'effacer est gratuit et appartient au meme hote.
        Route::delete('/recap', [CampaignController::class, 'supprimerRecap'])
            ->name('parties.recap.supprimer');
    });
});

Route::get('/dashboard', fn () => redirect()->route('parties.index'))
    ->middleware('auth')
    ->name('dashboard');

require __DIR__.'/auth.php';
