<?php

declare(strict_types=1);

namespace App\Services\Invitations;

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\Invitation;
use App\Models\User;
use App\Services\Jeu\TurnService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Invitations.
 *
 * L'inscription est fermee : on n'entre dans l'application que par un lien.
 * Un meme lien peut valoir inscription ET entree dans une partie, pour que
 * l'hote n'ait qu'une chose a envoyer.
 */
class InvitationService
{
    public function __construct(
        private readonly TurnService $tours,
    ) {}

    /**
     * Lien d'entree sur la plateforme, sans partie associee.
     */
    public function pourLaPlateforme(User $parrain, ?string $email = null): Invitation
    {
        return Invitation::create([
            'token' => Str::random(48),
            'email' => $email,
            'campaign_id' => null,
            'invited_by_id' => $parrain->id,
            'role' => CampaignRole::Joueur,
            'max_uses' => $email !== null ? 1 : 5,
            'expires_at' => now()->addMonth(),
        ]);
    }

    /**
     * Lien d'entree dans une partie.
     *
     * Partageable par defaut : l'hote colle le meme lien dans la
     * conversation du groupe plutot que d'inviter un par un.
     */
    public function pourUnePartie(
        Campaign $campagne,
        User $parrain,
        ?string $email = null,
        int $utilisations = 5,
    ): Invitation {
        return Invitation::create([
            'token' => Str::random(48),
            'email' => $email,
            'campaign_id' => $campagne->id,
            'invited_by_id' => $parrain->id,
            'role' => CampaignRole::Joueur,
            'max_uses' => $email !== null ? 1 : $utilisations,
            'expires_at' => now()->addMonth(),
        ]);
    }

    public function trouverValide(string $token): ?Invitation
    {
        // La base ne garde que l'empreinte du jeton : c'est elle qu'on
        // cherche. Un jeton invalide rend le meme 404 qu'un jeton inconnu.
        $invitation = Invitation::query()
            ->with('campaign')
            ->where('token', Invitation::empreinte($token))
            ->first();

        return $invitation?->estValide() === true ? $invitation : null;
    }

    /**
     * Consomme une invitation pour un utilisateur.
     *
     * Rattache a la partie si l'invitation en portait une. Idempotent sur
     * l'appartenance : recliquer sur un lien ne cree pas de doublon et ne
     * consomme pas une seconde utilisation.
     *
     * La synchronisation du tour en cours se fait ICI, et pas dans l'un des
     * deux controleurs : un joueur entre soit en s'inscrivant, soit en
     * rejoignant, et dans les deux cas il doit figurer parmi les joueurs
     * attendus. Sinon le tour se resoudrait sans lui.
     */
    public function accepter(Invitation $invitation, User $utilisateur): ?Campaign
    {
        return DB::transaction(function () use ($invitation, $utilisateur): ?Campaign {
            // La validite se verifie SOUS verrou, dans la transaction : deux
            // acceptations simultanees du meme lien se comptaient toutes les
            // deux sous le plafond et le depassaient d'une unite.
            $invitation = Invitation::query()
                ->whereKey($invitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $invitation->estValide()) {
                throw new RuntimeException('Cette invitation n\'est plus valable.');
            }

            $campagne = $invitation->campaign;

            if ($campagne === null) {
                $invitation->increment('uses');

                return null;
            }

            $dejaMembre = $campagne->members()
                ->whereKey($utilisateur->id)
                ->exists();

            if ($dejaMembre) {
                return $campagne;
            }

            // La table se ferme au lever de rideau, et pas seulement du cote
            // de l'hote : interdire la FABRICATION d'une invitation ne suffit
            // pas, un lien distribue pendant la mise en place restait
            // utilisable une fois la partie lancee. L'arrivant entrait alors
            // sans personnage, et le tour en cours le comptait parmi les
            // joueurs attendus : la table se bloquait sur quelqu'un qui ne
            // pouvait rien jouer.
            if ($campagne->status !== CampaignStatus::Brouillon) {
                throw new RuntimeException(
                    'Cette partie a commence : il n\'est plus possible de la rejoindre.'
                );
            }

            $campagne->members()->attach($utilisateur->id, [
                'role' => $invitation->role->value,
                'active' => true,
            ]);

            $invitation->increment('uses');

            $tour = $campagne->tourCourant();

            if ($tour !== null) {
                $this->tours->synchroniserParticipants($tour);
            }

            return $campagne;
        });
    }

    public function revoquer(Invitation $invitation): void
    {
        $invitation->update(['revoked_at' => now()]);
    }
}
