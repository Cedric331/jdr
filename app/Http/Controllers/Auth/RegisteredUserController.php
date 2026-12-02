<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Invitations\InvitationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Inscription sur invitation UNIQUEMENT.
 *
 * Il n'existe pas de formulaire d'inscription ouvert : sans jeton valable,
 * la route n'existe pas. C'est la premiere barriere de securite du projet.
 */
class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly InvitationService $invitations,
    ) {}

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

        $donnees = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        // Une invitation nominative ne sert qu'a la personne visee.
        if ($invitation->email !== null && $invitation->email !== $donnees['email']) {
            throw ValidationException::withMessages([
                'email' => 'Cette invitation est reservee a '.$invitation->email.'.',
            ]);
        }

        $utilisateur = new User([
            'name' => $donnees['name'],
            'email' => $donnees['email'],
            'password' => $donnees['password'],
        ]);

        // `email_verified_at` n'est pas assignable en masse, a juste titre :
        // passe a `create()`, il etait jete EN SILENCE et les comptes invites
        // naissaient non verifies. L'invitation vaut verification, c'est tout
        // son role ; `forceFill` le dit explicitement, comme `jdr:creer-admin`.
        $utilisateur->forceFill(['email_verified_at' => now()])->save();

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
}
