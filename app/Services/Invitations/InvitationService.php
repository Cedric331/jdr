<?php

declare(strict_types=1);

namespace App\Services\Invitations;

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Mail\JoueurARejoint;
use App\Models\Campaign;
use App\Models\Invitation;
use App\Models\User;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\PreferencesDeNotification;
use App\Services\Jeu\TurnService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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
        private readonly MessageService $messages,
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
        $arrive = false;

        $campagne = DB::transaction(function () use ($invitation, $utilisateur, &$arrive): ?Campaign {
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

            $arrive = true;

            // Une histoire close ne se rejoint pas. Une partie EN COURS,
            // si, depuis le 6 decembre 2026 : une campagne de trois mois
            // qui perd un joueur doit pouvoir en accueillir un autre.
            if ($campagne->status === CampaignStatus::Terminee) {
                throw new RuntimeException(
                    'Cette partie est terminee : son histoire est close.'
                );
            }

            $enCoursDeJeu = $campagne->status !== CampaignStatus::Brouillon;

            $campagne->members()->attach($utilisateur->id, [
                'role' => $invitation->role->value,
                // En cours de partie, l'arrivant n'est pas encore un joueur
                // ATTENDU : il n'a pas de personnage, et le tour en cours se
                // bloquerait sur quelqu'un qui ne peut rien jouer. Il
                // deviendra actif quand sa fiche sera prete et validee.
                'active' => ! $enCoursDeJeu,
            ]);

            $invitation->increment('uses');

            if ($enCoursDeJeu) {
                // La table sait qu'on prepare une arrivee : sans ce mot, un
                // nom apparaissait dans la liste des joueurs sans que
                // personne ne sache pourquoi.
                $this->messages->systeme(
                    $campagne,
                    "{$utilisateur->name} rejoint la table et prépare son personnage.",
                );
            }

            $tour = $campagne->tourCourant();

            if ($tour !== null) {
                $this->tours->synchroniserParticipants($tour);
            }

            return $campagne;
        });

        // HORS transaction : un courriel part en file, et une file qui
        // depose pendant une transaction peut traiter le job avant le
        // commit. L'hote est le seul prevenu, et seulement s'il y a
        // vraiment quelqu'un de nouveau a la table.
        if ($arrive && $campagne !== null) {
            $hote = $campagne->owner;

            $aPrevenir = $hote !== null
                && $hote->id !== $utilisateur->id
                && app(PreferencesDeNotification::class)
                    ->veut($hote, 'table', $campagne);

            if ($aPrevenir) {
                Mail::to($hote)->queue(new JoueurARejoint(
                    titre: $campagne->title,
                    prenom: $hote->name,
                    arrivant: $utilisateur->name,
                    lienPartie: route('parties.show', $campagne->slug),
                    partieLancee: $campagne->status !== CampaignStatus::Brouillon,
                ));
            }
        }

        return $campagne;
    }

    public function revoquer(Invitation $invitation): void
    {
        $invitation->update(['revoked_at' => now()]);
    }
}
