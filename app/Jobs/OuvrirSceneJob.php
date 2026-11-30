<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\AuthorType;
use App\Enums\CampaignStatus;
use App\Enums\MessageChannel;
use App\Enums\SceneStatus;
use App\Events\MessagePosted;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Scene;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Ai\NarrationResult;
use App\Services\Gm\CostGuard;
use App\Services\Gm\ScenePromptBuilder;
use App\Services\Gm\TamponDeNarration;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\TurnService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ouvre la partie : UN SEUL appel.
 *
 * Il pose le decor et le journal de depart, puis ouvre le premier tour. Le
 * statut de la partie ne passe a « en cours » qu'une fois la scene ecrite :
 * tant que l'appel n'a pas abouti, l'hote peut relancer sans que les
 * joueurs se retrouvent devant un tour ouvert sur rien.
 */
class OuvrirSceneJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public int $campaignId,
    ) {}

    public function handle(
        ScenePromptBuilder $prompts,
        CostGuard $garde,
        NarrationProvider $narrateur,
        TurnOutcomeApplier $applier,
        TurnService $tours,
    ): void {
        $campagne = Campaign::with('ruleset')->find($this->campaignId);

        if ($campagne === null || $campagne->status !== CampaignStatus::Brouillon) {
            return;
        }

        // Une partie deja ouverte ne se reouvre pas : ce serait un second
        // appel pour une scene qui existe.
        if ($campagne->scenes()->exists()) {
            return;
        }

        $decision = null;

        try {
            $contexte = $prompts->construire($campagne);
            $decision = $garde->verifier($campagne, $contexte, AiPurpose::OuvertureScene);

            if (! $decision->autorise) {
                $this->prevenir($campagne, (string) $decision->raison);

                return;
            }

            $tampon = new TamponDeNarration($campagne->id, 0);

            $resultat = $narrateur->narrer(
                contexte: $contexte,
                surMorceau: fn (string $morceau) => $tampon->ajouter($morceau),
            );

            $tampon->terminer();

            $garde->enregistrer($decision->trace, $resultat);

            if (trim($resultat->narration) === '') {
                $this->prevenir($campagne, $resultat->modele === FakeNarrationProvider::NOM
                    // Meme piege que pour les fiches : cle presente dans le
                    // .env, mais worker demarre avant.
                    ? 'Aucune cle d\'API active dans le worker : c\'est le faux '
                        .'fournisseur qui a repondu. Lancez `make cle`, puis relancez.'
                    : 'Le MJ n\'a pas ecrit de scene d\'ouverture.');

                return;
            }

            $this->ouvrir($campagne, $resultat, $applier, $tours);
        } catch (Throwable $e) {
            if ($decision !== null) {
                $garde->enregistrerErreur($decision->trace, $e->getMessage());
            }

            $this->prevenir($campagne, 'L\'ouverture a echoue. Vous pouvez relancer.');

            Log::error('Ouverture de scene en echec', [
                'partie' => $campagne->id,
                'erreur' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function ouvrir(
        Campaign $campagne,
        NarrationResult $resultat,
        TurnOutcomeApplier $applier,
        TurnService $tours,
    ): void {
        $cloture = $resultat->cloture;
        $rejets = [];

        $scene = DB::transaction(function () use ($campagne, $resultat, $cloture, $applier, &$rejets): Scene {
            $scene = $campagne->scenes()->create([
                'number' => 1,
                'title' => trim((string) ($cloture['titre_scene'] ?? '')) ?: 'Ouverture',
                'status' => SceneStatus::EnCours,
            ]);

            $applier->ecrireAuJournal(
                $campagne,
                is_array($cloture['journal'] ?? null) ? $cloture['journal'] : [],
                $rejets,
            );

            $campagne->forceFill([
                'status' => CampaignStatus::EnCours,
                'session_started_at' => now(),
                'last_played_at' => now(),
            ])->save();

            MessagePosted::dispatch(Message::create([
                'campaign_id' => $campagne->id,
                'turn_id' => null,
                'author_type' => AuthorType::Mj,
                'channel' => MessageChannel::Public,
                'content' => trim($resultat->narration),
            ]));

            return $scene;
        });

        if ($rejets !== []) {
            Log::info('Entrees de journal rejetees a l ouverture', [
                'partie' => $campagne->id,
                'rejets' => $rejets,
            ]);
        }

        // Le premier tour s'ouvre sur la scene qui vient d'etre posee.
        $tours->ouvrir($campagne->fresh(), $scene);
    }

    private function prevenir(Campaign $campagne, string $raison): void
    {
        MessagePosted::dispatch(Message::create([
            'campaign_id' => $campagne->id,
            'turn_id' => null,
            'author_type' => AuthorType::Systeme,
            'channel' => MessageChannel::HorsJeu,
            'content' => "La partie n'a pas pu s'ouvrir. {$raison}",
        ]));
    }
}
