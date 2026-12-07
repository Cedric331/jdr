<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\BienvenueAuSeuil;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\Invitations\InvitationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Inscription : publique derriere un interrupteur, ou sur invitation.
 *
 * L'inscription publique est une decision du 6 decembre 2026. Elle reste
 * gouvernee par l'administration : interrupteur coupe, les routes ouvertes
 * repondent 404 et on n'entre plus que par un lien, comme avant.
 * L'invitation garde ses deux privileges : elle vaut verification d'email,
 * et elle fait entrer directement dans une partie.
 */
class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly InvitationService $invitations,
    ) {}

    /** La porte publique : elle n'existe que si l'interrupteur le dit. */
    public function createOuvert(): Response
    {
        abort_unless(self::inscriptionOuverte(), 404);

        return Inertia::render('Auth/Register');
    }

    public function storeOuvert(Request $request): RedirectResponse
    {
        abort_unless(self::inscriptionOuverte(), 404);

        $utilisateur = $this->creerLeCompte(
            $request->validate(self::reglesDuCompte()),
        );

        event(new Registered($utilisateur));

        // Le mot de bienvenue ne part QUE par cette porte : l'invite, lui,
        // vient de recevoir son invitation.
        Mail::to($utilisateur)->queue(new BienvenueAuSeuil(
            prenom: strtok($utilisateur->name, ' ') ?: $utilisateur->name,
            lien: route('parties.index'),
        ));

        Auth::login($utilisateur);

        // Pas de partie a rejoindre : le registre vide fait l'accueil, et
        // son etat vide invite a creer sa premiere table.
        return redirect()->route('parties.index');
    }

    public function create(string $token): Response
    {
        $invitation = $this->invitations->trouverValide($token);

        if ($invitation === null) {
            // 404 plutot que 403 : un jeton invalide ne doit pas confirmer
            // qu'une invitation a existe.
            throw new NotFoundHttpException('Invitation introuvable ou expiree.');
        }

        return Inertia::render('Auth/Register', [
            'token' => $token,
            'email' => $invitation->email,
            'partie' => $invitation->campaign?->only(['title']),
            'parrain' => $invitation->invitedBy?->name,
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitations->trouverValide($token);

        if ($invitation === null) {
            throw ValidationException::withMessages([
                'email' => 'Cette invitation n\'est plus valable.',
            ]);
        }

        $donnees = $request->validate(self::reglesDuCompte());

        // Une invitation nominative ne sert qu'a la personne visee.
        if ($invitation->email !== null && $invitation->email !== $donnees['email']) {
            throw ValidationException::withMessages([
                'email' => 'Cette invitation est reservee a '.$invitation->email.'.',
            ]);
        }

        $utilisateur = $this->creerLeCompte($donnees);

        $refus = null;

        try {
            $campagne = $this->invitations->accepter($invitation, $utilisateur);
        } catch (RuntimeException $e) {
            // Le compte est cree, et c'est voulu : l'invitation etait
            // valable, c'est la partie qui a commence entre-temps. On ne lui
            // referme pas la porte du site pour autant.
            $campagne = null;
            $refus = $e->getMessage();
        }

        event(new Registered($utilisateur));

        Auth::login($utilisateur);

        if ($campagne !== null) {
            return redirect()->route('parties.show', $campagne);
        }

        return redirect()
            ->route('parties.index')
            ->with('erreur', $refus);
    }

    /**
     * L'etat de la porte publique, lu partout au meme endroit : la route,
     * l'accueil et le pied du formulaire de connexion doivent repondre la
     * meme chose, sinon l'un promet ce que l'autre refuse.
     */
    public static function inscriptionOuverte(): bool
    {
        return AppSetting::actif('inscription_publique', true);
    }

    /**
     * Les memes regles pour les deux portes : un compte est un compte.
     *
     * @return array<string, array<int, mixed>>
     */
    private static function reglesDuCompte(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ];
    }

    /**
     * @param  array{name: string, email: string, password: string}  $donnees
     */
    private function creerLeCompte(array $donnees): User
    {
        $utilisateur = new User([
            'name' => $donnees['name'],
            'email' => $donnees['email'],
            'password' => $donnees['password'],
        ]);

        // `email_verified_at` n'est pas assignable en masse, a juste titre :
        // passe a `create()`, il etait jete EN SILENCE et les comptes
        // naissaient non verifies. L'invitation vaut verification, et
        // l'inscription publique nait verifiee d'office aussi, decision du
        // 6 decembre 2026 : le site n'exige pas encore l'envoi de courriel,
        // et l'interrupteur permet de refermer la porte. Le jour ou la
        // verification par courriel devient necessaire, c'est ici qu'elle
        // se branche.
        $utilisateur->forceFill(['email_verified_at' => now()])->save();

        return $utilisateur;
    }
}
