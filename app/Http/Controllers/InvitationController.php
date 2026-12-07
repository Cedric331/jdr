<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Mail\InvitationALaTable;
use App\Models\Campaign;
use App\Models\Invitation;
use App\Services\Invitations\InvitationService;
use App\Systemes\Registre;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class InvitationController extends Controller
{
    public function __construct(
        private readonly InvitationService $invitations,
        private readonly Registre $systemes,
    ) {}

    /**
     * L'hote invite a sa partie.
     *
     * Sans adresse, il fabrique un lien partageable qu'il colle ou il
     * veut. Avec une adresse, le courriel part a sa place : un lien nu
     * dans une conversation ne dit ni qui invite, ni a quoi.
     */
    public function store(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('invite', $partie);

        $donnees = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $adresse = $donnees['email'] ?? null;

        $invitation = $this->invitations->pourUnePartie(
            campagne: $partie,
            parrain: Auth::user(),
            email: $adresse,
        );

        $lien = route('invitations.rejoindre', $invitation->token);

        if ($adresse !== null) {
            // Des scalaires, et le lien EN CLAIR : la base n'en garde que
            // l'empreinte, il n'existe qu'ici.
            Mail::to($adresse)->send(new InvitationALaTable(
                titre: $partie->title,
                hote: Auth::user()->name,
                jeu: $this->systemes->pourLaPartie($partie)->nom(),
                lien: $lien,
                expireLe: $invitation->expires_at?->translatedFormat('j F Y') ?? '',
            ));
        }

        $retour = back()->with('invitation', [
            'lien' => $lien,
            'expire' => $invitation->expires_at?->toIso8601String(),
            'utilisations' => $invitation->max_uses,
            'envoyeeA' => $adresse,
        ]);

        return $adresse === null
            ? $retour
            : $retour->with('succes', "Invitation envoyée à {$adresse}.");
    }

    /**
     * Quelqu'un clique sur un lien d'invitation.
     *
     * Deja inscrit : il rejoint directement. Sinon il est envoye vers le
     * formulaire d'inscription, qui porte le meme jeton, ce qui evite de
     * demander a l'hote d'envoyer deux liens.
     */
    public function rejoindre(string $token): RedirectResponse
    {
        $invitation = $this->invitations->trouverValide($token);

        if ($invitation === null) {
            throw new NotFoundHttpException('Invitation introuvable ou expiree.');
        }

        if (! Auth::check()) {
            return redirect()->route('inscription', $token);
        }

        try {
            $campagne = $this->invitations->accepter($invitation, Auth::user());
        } catch (RuntimeException $e) {
            // Une partie lancee ne se rejoint plus. Le dire plutot que de
            // rendre une erreur serveur : le lien etait valable hier.
            return redirect()
                ->route('parties.index')
                ->with('erreur', $e->getMessage());
        }

        if ($campagne === null) {
            return redirect()->route('parties.index');
        }

        return redirect()
            ->route('parties.show', $campagne)
            ->with('succes', "Vous avez rejoint « {$campagne->title} ».");
    }

    public function destroy(Campaign $partie, string $token): RedirectResponse
    {
        $this->authorize('invite', $partie);

        // La base ne garde que l'empreinte ; l'administration, elle, ne voit
        // que l'empreinte. Le lien comme la ligne copiee revoque donc.
        $invitation = $partie->invitations()
            ->where(fn ($q) => $q
                ->where('token', Invitation::empreinte($token))
                ->orWhere('token', $token))
            ->firstOrFail();

        $this->invitations->revoquer($invitation);

        return back()->with('succes', 'Lien revoque.');
    }
}
