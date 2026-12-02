<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Invitation;
use App\Services\Invitations\InvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class InvitationController extends Controller
{
    public function __construct(
        private readonly InvitationService $invitations,
    ) {}

    /**
     * L'hote fabrique un lien d'invitation a sa partie.
     */
    public function store(Request $request, Campaign $partie): RedirectResponse
    {
        $this->authorize('invite', $partie);

        $donnees = $request->validate([
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        $invitation = $this->invitations->pourUnePartie(
            campagne: $partie,
            parrain: Auth::user(),
            email: $donnees['email'] ?? null,
        );

        return back()->with('invitation', [
            'lien' => route('invitations.rejoindre', $invitation->token),
            'expire' => $invitation->expires_at?->toIso8601String(),
            'utilisations' => $invitation->max_uses,
        ]);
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
