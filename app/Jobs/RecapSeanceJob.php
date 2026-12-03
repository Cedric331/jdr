<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AiPurpose;
use App\Enums\TurnStatus;
use App\Events\RecapPret;
use App\Models\Campaign;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\TokenEstimator;
use App\Services\Gm\CostGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Le « precedemment... » affiche a la reprise.
 *
 * Rien ne presse : la seance est terminee et personne n'attend. L'appel est
 * donc DEMANDE en lot, ce qui le ferait payer moitie prix. La remise, elle,
 * se constate : tant qu'aucun fournisseur ne sait deposer un lot, l'appel
 * part en synchrone et est compte plein tarif.
 *
 * Le meme job sert deux usages, et c'est voulu : la fin de seance, et le
 * rappel demande en pleine partie par l'hote, quand la table a perdu le fil.
 * Seule la matiere change, et avec elle le ton du texte rendu.
 */
class RecapSeanceJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    private const MAX_TOKENS = 400;

    /**
     * @param  int|null  $derniersTours  Nombre de tours a resumer. Vide, c'est
     *                                   toute la seance qui s'acheve.
     */
    public function __construct(
        public int $campaignId,
        public ?int $derniersTours = null,
    ) {}

    /** Un rappel en cours de partie ne remonte pas plus loin que cela. */
    public const TOURS_PAR_DEFAUT = 6;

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
                // Le titre affiche change avec l'usage : « Precedemment »
                // n'a aucun sens quand la partie est en cours.
                'recap_seance_titre' => $this->derniersTours === null
                    ? 'Précédemment'
                    : 'Où en êtes-vous',
            ],
        ])->save();

        // Sans ce signal, l'hote payait l'appel puis ne voyait rien : le
        // recap est ecrit par ce job, bien apres que la page a repondu.
        RecapPret::dispatch($campagne->fresh());
    }

    /**
     * La matiere : toute la seance, ou seulement les derniers tours.
     *
     * Un rappel demande en pleine partie ne renvoie pas l'histoire entiere a
     * l'API. Ce serait payer une seconde fois ce que la memoire condensee
     * porte deja, et pour un texte que la table va lire en dix secondes.
     */
    private function matiere(Campaign $campagne): string
    {
        $messages = $campagne->messages()
            ->envoyableAIa()
            ->dejaJoue()
            ->when(
                $this->derniersTours !== null,
                fn ($q) => $q->whereIn('turn_id', $this->derniersToursResolus($campagne)),
                fn ($q) => $q->where(
                    'created_at',
                    '>=',
                    $campagne->session_started_at ?? $campagne->created_at,
                ),
            )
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

    /**
     * Les derniers tours resolus de la partie.
     *
     * @return array<int, int>
     */
    private function derniersToursResolus(Campaign $campagne): array
    {
        return $campagne->turns()
            ->where('status', TurnStatus::Resolu)
            ->latest('number')
            ->limit(max(1, (int) $this->derniersTours))
            ->pluck('id')
            ->all();
    }

    private function consigne(): string
    {
        if ($this->derniersTours !== null) {
            return <<<'TXT'
            Tu rappelles a une table de jeu de role ou elle en est, en pleine
            partie, parce que quelqu'un a perdu le fil.

            Quatre a six lignes, en francais, au present. Dis ou sont les
            personnages, ce qu'ils viennent de faire, qui est devant eux, et
            ce qui est en jeu maintenant.

            Ne raconte pas l'histoire depuis le debut : seulement de quoi
            reprendre la main tout de suite.

            Rends le texte seul, sans titre ni commentaire.
            TXT;
        }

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
