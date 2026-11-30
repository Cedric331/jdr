<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\TurnStatus;
use App\Models\Campaign;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\TokenEstimator;
use App\Services\Gm\CostGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Le « precedemment... » affiche a la reprise.
 *
 * Rien ne presse : la seance est terminee et personne n'attend. L'appel
 * part donc en LOT, ce qui le fait payer moitie prix. C'est exactement le
 * cas d'usage de l'API Batch.
 */
class RecapSeanceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    private const MAX_TOKENS = 400;

    public function __construct(
        public int $campaignId,
    ) {}

    public function handle(
        SummaryProvider $resumeur,
        TokenEstimator $estimateur,
        CostGuard $garde,
    ): void {
        $campagne = Campaign::find($this->campaignId);
        $modele = $campagne?->modeleResume();

        if ($campagne === null || $modele === null) {
            return;
        }

        $matiere = $this->matiere($campagne);

        if ($matiere === '') {
            return;
        }

        $decision = $garde->verifierSimple(
            campagne: $campagne,
            modele: $modele,
            tokensEntree: $estimateur->estimer($matiere),
            maxTokensSortie: self::MAX_TOKENS,
            objet: AiPurpose::RecapSeance,
        );

        if (! $decision->autorise) {
            return;
        }

        $resultat = $resumeur->resumer(
            consigne: $this->consigne(),
            matiere: $matiere,
            modele: $decision->modele,
            maxTokens: self::MAX_TOKENS,
            enLot: true,
        );

        $garde->enregistrer($decision->trace, $resultat);

        $campagne->forceFill([
            'settings' => [
                ...$campagne->settings,
                'recap_seance' => trim($resultat->narration),
                'recap_seance_le' => now()->toIso8601String(),
            ],
        ])->save();
    }

    /**
     * La matiere, c'est la seance qui vient de s'achever.
     */
    private function matiere(Campaign $campagne): string
    {
        $depuis = $campagne->session_started_at ?? $campagne->created_at;

        $messages = $campagne->messages()
            ->envoyableAIa()
            ->where('created_at', '>=', $depuis)
            ->whereHas('turn', fn ($q) => $q->where('status', TurnStatus::Resolu))
            ->with(['user:id,name', 'character:id,name'])
            ->orderBy('id')
            ->get();

        if ($messages->isEmpty()) {
            return (string) ($campagne->resumeCampagne()?->content ?? '');
        }

        return $messages
            ->map(fn ($m) => ($m->character?->name ?? $m->user?->name ?? 'MJ').' : '.$m->content)
            ->implode("\n");
    }

    private function consigne(): string
    {
        return <<<'TXT'
        Tu rediges le « precedemment... » d'une partie de jeu de role, celui
        qu'on lit a voix haute au debut de la seance suivante.

        Six a dix lignes, en francais, au passe. Rappelle ou en sont les
        personnages, ce qui les menace, et la question restee en suspens.

        Ecris-le pour des joueurs qui reprennent apres deux semaines : ils
        ont oublie les noms secondaires, pas les enjeux.

        Rends le texte seul, sans titre ni commentaire.
        TXT;
    }
}
