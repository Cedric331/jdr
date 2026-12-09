<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Services\Courrier\CourrierSortant;
use App\Services\Jeu\ExportDeCompte;
use App\Services\Jeu\PreferencesDeNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(
        Request $request,
        PreferencesDeNotification $preferences,
    ): Response {
        return Inertia::render('Profile/Edit', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => session('status'),
            // Les familles de courriels viennent du serveur, pas du
            // gabarit : l'ecran du compte et celui du registre doivent
            // proposer exactement les memes, et un seul endroit les
            // nomme.
            'notifications' => [
                'familles' => $preferences->familles(),
                'choix' => $preferences->pourLeCompte($request->user()),
                'incompressibles' => PreferencesDeNotification::INCOMPRESSIBLES,
            ],
        ]);
    }

    /**
     * La copie de compte des reglages de lecture.
     *
     * Le navigateur reste la source immediate (les composables lisent
     * localStorage, aucun aller-retour) ; le compte en garde une copie,
     * reprise a la connexion sur un autre appareil. Reponse JSON, comme le
     * carnet : une redirection Inertia rendrait la page entiere pour un
     * reglage silencieux.
     *
     * Les cles sont FILTREES sur une liste blanche plutot que refusees :
     * un navigateur avec une vieille version du script ne doit pas voir
     * ses reglages rejetes parce qu'il envoie une cle de plus.
     */
    /**
     * Les familles de courriels que ce compte accepte.
     *
     * En JSON et sans redirection, comme les reglages de lecture : une
     * case a cochee ne doit pas faire rendre toute la page.
     */
    public function notifications(
        Request $request,
        PreferencesDeNotification $preferences,
    ): JsonResponse {
        $donnees = $request->validate([
            'notifications' => ['required', 'array'],
        ]);

        $preferences->enregistrerPourLeCompte(
            $request->user(),
            $donnees['notifications'],
        );

        return response()->json(status: 204);
    }

    public function lecture(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'reglages' => ['required', 'array'],
        ]);

        $permises = [
            'jdr.theme', 'jdr.lecture.taille', 'jdr.lecture.largeurFil',
            'jdr.lecture.largeurPanneau', 'jdr.lecture.largeurCombat',
            'jdr.lecture.policeRecit', 'jdr.lecture.policePanneau',
        ];

        $reglages = [];

        foreach ($permises as $cle) {
            $valeur = $donnees['reglages'][$cle] ?? null;

            if (is_scalar($valeur) && mb_strlen((string) $valeur) <= 120) {
                $reglages[$cle] = (string) $valeur;
            }
        }

        $request->user()->forceFill(['reglages_lecture' => $reglages])->save();

        return response()->json(status: 204);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        // Sans transport, on ne retire pas une verification qu'on ne
        // pourrait pas redonner : le compte resterait dans un entre-deux
        // dont rien ne le sortirait (voir CourrierSortant).
        $adresseChangee = $request->user()->isDirty('email')
            && CourrierSortant::peutPartir();

        if ($adresseChangee) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        // La verification remise a zero sans courriel laissait le compte
        // dans un entre-deux muet : la nouvelle adresse recoit son lien
        // tout de suite, c'est elle qu'il faut prouver desormais.
        if ($adresseChangee) {
            $request->user()->sendEmailVerificationNotification();
        }

        return Redirect::route('profile.edit');
    }

    /**
     * Tout ce que le site sait de ce compte, en un fichier JSON.
     *
     * La portabilite du compte entier, en libre service : l'identite, les
     * preferences, les acceptations, et chaque partie ou le joueur a sa
     * place, aux memes scopes que le fil. L'export par partie reste, c'est
     * lui que pointe le courriel de corbeille ; celui-ci est la reponse a
     * « donnez-moi tout », qui passait avant par un courriel au contact.
     */
    public function exporter(Request $request, ExportDeCompte $export): JsonResponse
    {
        return response()->json(
            $export->pour($request->user()),
            200,
            [
                'Content-Disposition' => 'attachment; filename="jdr-mes-donnees-'
                    .now()->format('Y-m-d').'.json"',
            ],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
