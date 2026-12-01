<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\AuthorType;
use App\Enums\MessageChannel;
use App\Enums\TurnStatus;
use App\Events\MessagePosted;
use App\Events\TurnStatusChanged;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Turn;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\CostGuard;
use App\Services\Gm\GuardDecision;
use App\Services\Gm\MemoryCompactor;
use App\Services\Gm\TamponDeNarration;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\TurnService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resout un tour : UN SEUL appel a l'API, en arriere-plan.
 *
 * Jamais dans le cycle d'une requete HTTP. Le verrou pris en entree
 * garantit qu'un tour n'est resolu qu'une fois, donc qu'on ne paie jamais
 * deux fois le meme appel.
 */
class ResoudreTourJob implements ShouldQueue
{
    use Queueable;

    /**
     * Pas de nouvelle tentative automatique : un echec a mi-chemin a pu
     * appliquer une partie de la cloture. On prefere rendre la main a
     * l'hote plutot que de rejouer un appel facture.
     */
    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public int $turnId,
    ) {}

    public function handle(
        TurnService $tours,
        ContextBuilder $contextes,
        CostGuard $garde,
        ToolRegistry $outils,
        TurnOutcomeApplier $applier,
        NarrationProvider $narrateur,
        MemoryCompactor $compacteur,
    ): void {
        $tour = Turn::with('campaign')->find($this->turnId);

        if ($tour === null || $tour->status !== TurnStatus::Ouvert) {
            return;
        }

        if ($tours->verrouiller($tour) === null) {
            // Un autre processus a deja pris ce tour.
            return;
        }

        $tour->refresh();
        $campagne = $tour->campaign;
        $decision = null;

        try {
            $contexte = $contextes->construire($tour);
            $decision = $garde->verifier($campagne, $contexte, AiPurpose::Narration, $tour);

            if (! $decision->autorise) {
                $this->refuser($tour, $tours, (string) $decision->raison);

                return;
            }

            $tampon = new TamponDeNarration($campagne->id, $tour->id);

            $resultat = $narrateur->narrer(
                contexte: $contexte,
                surMorceau: fn (string $morceau) => $tampon->ajouter($morceau),
                executerOutil: fn (string $nom, array $entree) => $outils->executer(
                    $nom, $entree, $campagne, $tour,
                ),
            );

            $tampon->terminer();

            $garde->enregistrer($decision->trace, $resultat);

            // La narration vient de la cloture. Le texte libre reste
            // accepte en complement : certains modeles ecrivent avant
            // d'appeler l'outil, et il serait dommage de le jeter.
            $this->enregistrerLaNarration($tour, trim(
                (string) ($resultat->cloture['narration'] ?? '')
            ) ?: $resultat->narration);

            if ($resultat->estTronquee()) {
                // La reponse a ete coupee par max_tokens : `cloturer_tour`
                // peut manquer. Mieux vaut ne rien appliquer que d'appliquer
                // une cloture a moitie.
                Log::warning('Narration tronquee par max_tokens', ['tour' => $tour->id]);
                $rapport = null;
            } else {
                $rapport = $resultat->cloture !== []
                    ? $applier->appliquer($tour, $resultat->cloture)
                    : null;
            }

            $tour->forceFill([
                'status' => TurnStatus::Resolu,
                'resolved_at' => now(),
                'lock_token' => null,
            ])->save();

            $campagne->forceFill(['last_played_at' => now()])->save();

            TurnStatusChanged::dispatch($tour);

            // L'histoire peut s'etre arretee d'elle-meme, par exemple a la
            // mort d'un personnage dans une partie a deux. Ouvrir le tour
            // suivant laisserait la table devant un composeur sur une
            // histoire finie.
            if (filled($rapport['conclusion'] ?? null)) {
                ConclurePartieJob::dispatch($campagne->id, (string) $rapport['conclusion']);

                return;
            }

            // Le tour suivant s'ouvre aussitot : les joueurs enchainent.
            $tours->ouvrir($campagne->fresh());

            // Le compactage part en arriere-plan : il ne doit jamais
            // retarder un tour.
            $this->compacterSiNecessaire($campagne, $rapport, $compacteur);
        } catch (Throwable $e) {
            $this->echouer($tour, $tours, $garde, $decision, $e);

            throw $e;
        }
    }

    /**
     * @param  array{scene_terminee: int|null, conclusion: string|null}|null  $rapport
     */
    private function compacterSiNecessaire(
        Campaign $campagne,
        ?array $rapport,
        MemoryCompactor $compacteur,
    ): void {
        $sceneTerminee = $rapport['scene_terminee'] ?? null;

        if ($sceneTerminee !== null) {
            CompacterMemoireJob::dispatch($campagne->id, $sceneTerminee);

            return;
        }

        if ($compacteur->doitCompacter($campagne)) {
            CompacterMemoireJob::dispatch($campagne->id);
        }
    }

    private function refuser(Turn $tour, TurnService $tours, string $raison): void
    {
        // Le tour reste OUVERT : les joueurs n'ont pas a rejouer leurs
        // actions, l'hote ajuste le budget et relance.
        $tours->liberer($tour, echoue: false);

        $this->messageSysteme(
            $tour,
            "Le tour n'a pas ete resolu. {$raison} Ajustez le budget dans les "
            .'reglages de la partie, ou reprenez plus tard.',
        );
    }

    private function echouer(
        Turn $tour,
        TurnService $tours,
        CostGuard $garde,
        ?GuardDecision $decision,
        Throwable $e,
    ): void {
        if ($decision !== null) {
            $garde->enregistrerErreur($decision->trace, $e->getMessage());
        }

        $tours->liberer($tour, echoue: true);

        $this->messageSysteme(
            $tour,
            "Le MJ n'a pas pu repondre. L'hote peut relancer la resolution.",
        );

        Log::error('Resolution de tour en echec', [
            'tour' => $tour->id,
            'erreur' => $e->getMessage(),
        ]);
    }

    private function enregistrerLaNarration(Turn $tour, string $narration): void
    {
        if (trim($narration) === '') {
            return;
        }

        MessagePosted::dispatch(Message::create([
            'campaign_id' => $tour->campaign_id,
            'turn_id' => $tour->id,
            'author_type' => AuthorType::Mj,
            'channel' => MessageChannel::Public,
            'content' => trim($narration),
        ]));
    }

    private function messageSysteme(Turn $tour, string $contenu): void
    {
        MessagePosted::dispatch(Message::create([
            'campaign_id' => $tour->campaign_id,
            'turn_id' => $tour->id,
            'author_type' => AuthorType::Systeme,
            'channel' => MessageChannel::Public,
            'content' => $contenu,
        ]));
    }
}
