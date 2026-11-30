<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\AiUsage;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Turn;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Ai\NarrationResult;
use App\Services\Ai\Pricing\CostCalculator;
use App\Services\Ai\PromptContext;

/**
 * Le garde-fou de cout.
 *
 * Il s'execute AVANT chaque appel : il estime, compare aux plafonds, et
 * refuse au-dela. Un appel refuse n'atteint jamais l'API, donc ne coute
 * rien — mais il laisse une trace, pour qu'on comprenne pourquoi un tour a
 * bloque.
 *
 * Il tient aussi le second role prevu par la specification : quand le
 * budget approche de sa limite, basculer sur un modele moins cher plutot
 * que de s'arreter net.
 */
class CostGuard
{
    public function __construct(
        private readonly CostCalculator $calculateur,
    ) {}

    /**
     * Autorise ou refuse un appel, et trace l'estimation.
     */
    public function verifier(
        Campaign $campagne,
        PromptContext $contexte,
        AiPurpose $objet,
        ?Turn $tour = null,
    ): GuardDecision {
        $modele = $contexte->modele;

        $depenseSeance = $this->depenseSeance($campagne);
        $depenseMois = AiCall::depenseMois();

        $plafondSeance = (float) $campagne->reglage('budget_seance_usd', 2.0);
        $plafondMois = (float) config('jdr.budget.mensuel_usd', 10);
        $seuilAlerte = (int) config('jdr.budget.alerte_pourcent', 80) / 100;

        $alerte = ($plafondSeance > 0 && $depenseSeance >= $plafondSeance * $seuilAlerte)
            || ($plafondMois > 0 && $depenseMois >= $plafondMois * $seuilAlerte);

        // Plutot que de s'arreter net, on peut finir la seance sur un modele
        // moins cher. L'option est eteinte par defaut : changer de modele en
        // cours de partie change aussi le ton du recit.
        $retrograde = false;

        if ($alerte && $this->basculeActive($campagne)) {
            $moinsCher = AiModel::moinsCherPour(AiUsage::Narration);

            if ($moinsCher !== null
                && $moinsCher->id !== $modele->id
                && $moinsCher->coutIndicatifParMTok() < $modele->coutIndicatifParMTok()) {
                $modele = $moinsCher;
                $retrograde = true;
            }
        }

        $estimation = $this->calculateur->estimer(
            provider: $modele->provider,
            modele: $modele->model_id,
            tokensEntree: $contexte->totalTokensEstime(),
            tokensCachables: $this->tokensCachables($contexte),
            maxTokensSortie: $contexte->maxTokens,
            cacheTtl: $contexte->cacheTtl,
            batch: $objet->passeParLot(),
        );

        return $this->trancher(
            campagne: $campagne,
            modele: $modele,
            objet: $objet,
            estimation: $estimation,
            depenseSeance: $depenseSeance,
            depenseMois: $depenseMois,
            plafondSeance: $plafondSeance,
            plafondMois: $plafondMois,
            alerte: $alerte,
            retrograde: $retrograde,
            tour: $tour,
            promptVersion: $contexte->promptVersion,
            cacheTtl: $contexte->cacheTtl,
        );
    }

    /**
     * Verification d'un appel sans prompt en couches.
     *
     * Les resumes et le compactage n'ont ni cache a menager ni outils : ils
     * passent par ici. Ils restent soumis aux memes plafonds, parce qu'un
     * compactage qui s'emballe coute aussi cher qu'une narration.
     */
    public function verifierSimple(
        Campaign $campagne,
        AiModel $modele,
        int $tokensEntree,
        int $maxTokensSortie,
        AiPurpose $objet,
    ): GuardDecision {
        $depenseSeance = $this->depenseSeance($campagne);
        $depenseMois = AiCall::depenseMois();

        $plafondSeance = (float) $campagne->reglage('budget_seance_usd', 2.0);
        $plafondMois = (float) config('jdr.budget.mensuel_usd', 10);
        $seuilAlerte = (int) config('jdr.budget.alerte_pourcent', 80) / 100;

        $estimation = $this->calculateur->estimer(
            provider: $modele->provider,
            modele: $modele->model_id,
            tokensEntree: $tokensEntree,
            tokensCachables: 0,
            maxTokensSortie: $maxTokensSortie,
            batch: $objet->passeParLot(),
        );

        return $this->trancher(
            campagne: $campagne,
            modele: $modele,
            objet: $objet,
            estimation: $estimation,
            depenseSeance: $depenseSeance,
            depenseMois: $depenseMois,
            plafondSeance: $plafondSeance,
            plafondMois: $plafondMois,
            alerte: ($plafondSeance > 0 && $depenseSeance >= $plafondSeance * $seuilAlerte),
            retrograde: false,
        );
    }

    private function trancher(
        Campaign $campagne,
        AiModel $modele,
        AiPurpose $objet,
        float $estimation,
        float $depenseSeance,
        float $depenseMois,
        float $plafondSeance,
        float $plafondMois,
        bool $alerte,
        bool $retrograde,
        ?Turn $tour = null,
        ?string $promptVersion = null,
        ?string $cacheTtl = null,
    ): GuardDecision {
        $refus = $this->motifDeRefus(
            $depenseSeance + $estimation, $plafondSeance,
            $depenseMois + $estimation, $plafondMois,
        );

        $trace = AiCall::create([
            'campaign_id' => $campagne->id,
            'turn_id' => $tour?->id,
            'ruleset_id' => $campagne->ruleset_id,
            'provider' => $modele->provider,
            'model' => $modele->model_id,
            'purpose' => $objet,
            'prompt_version' => $promptVersion,
            'estimated_cost_usd' => $estimation,
            'cache_ttl' => $cacheTtl,
            'batched' => $objet->passeParLot(),
            'status' => $refus === null ? AiCallStatus::Estime : AiCallStatus::Refuse,
            'error_payload' => $refus === null ? null : ['motif' => $refus],
        ]);

        return new GuardDecision(
            autorise: $refus === null,
            modele: $modele,
            trace: $trace,
            coutEstime: $estimation,
            raison: $refus,
            modeleRetrograde: $retrograde,
            alerte: $alerte,
        );
    }

    /**
     * Ecrit le cout REEL apres l'appel.
     *
     * Les compteurs viennent de la reponse de l'API : c'est la seule source
     * fiable. L'estimation reste a cote, pour qu'on puisse verifier qu'elle
     * ne sous-evalue jamais.
     */
    public function enregistrer(AiCall $trace, NarrationResult $resultat): AiCall
    {
        // Un appel servi par le faux fournisseur ne coute rien, et doit se
        // voir. Sans cette distinction, une cle ajoutee apres le demarrage
        // du worker donnerait des reponses toutes faites, facturees au nom
        // du vrai modele — le pire des deux mondes : rien ne marche, et
        // rien ne le dit.
        $faux = $resultat->modele === FakeNarrationProvider::NOM;

        // On facture d'apres le modele DEMANDE, pas celui qui a repondu :
        // l'API sert parfois un identifiant date (`...-20260101`) qui n'a
        // pas de ligne dans `ai_prices`, ce qui donnerait un cout nul.
        $cout = $faux ? 0.0 : $this->calculateur->cout(
            provider: $trace->provider,
            modele: $trace->model,
            inputTokens: $resultat->inputTokens,
            cacheWriteTokens: $resultat->cacheWriteTokens,
            cacheReadTokens: $resultat->cacheReadTokens,
            outputTokens: $resultat->outputTokens,
            cacheTtl: $trace->cache_ttl ?? '5m',
            batch: $trace->batched,
            date: $trace->created_at,
        );

        $trace->forceFill([
            'input_tokens' => $resultat->inputTokens,
            'cache_write_tokens' => $resultat->cacheWriteTokens,
            'cache_read_tokens' => $resultat->cacheReadTokens,
            'output_tokens' => $resultat->outputTokens,
            'cost_usd' => $cout,
            'latency_ms' => $resultat->latenceMs,
            'status' => AiCallStatus::Ok,
            // Le modele qui a REELLEMENT repondu, quand il differe de celui
            // qu'on a demande.
            'served_model' => $resultat->modele,
        ])->save();

        return $trace;
    }

    public function enregistrerErreur(AiCall $trace, string $message): AiCall
    {
        $trace->forceFill([
            'status' => AiCallStatus::Erreur,
            'error_payload' => ['message' => $message],
        ])->save();

        return $trace;
    }

    /**
     * Depense de la seance en cours.
     *
     * Sans point de depart, ce plafond se confondrait avec le mensuel des la
     * deuxieme soiree.
     */
    public function depenseSeance(Campaign $campagne): float
    {
        return AiCall::depenseCampagne(
            $campagne->id,
            $campagne->session_started_at ?? $campagne->created_at,
        );
    }

    /**
     * Tokens qui seront ecrits en cache lors de cet appel.
     */
    private function tokensCachables(PromptContext $contexte): int
    {
        $dernier = null;

        foreach ($contexte->blocs as $index => $bloc) {
            if ($bloc->cachable) {
                $dernier = $index;
            }
        }

        if ($dernier === null) {
            return 0;
        }

        $total = $contexte->tokensParBloc['outils'] ?? 0;

        foreach (array_slice($contexte->blocs, 0, $dernier + 1) as $bloc) {
            $total += $contexte->tokensParBloc[$bloc->nom] ?? 0;
        }

        return $total;
    }

    private function basculeActive(Campaign $campagne): bool
    {
        return (bool) ($campagne->reglage('bascule_modele_moins_cher')
            ?? config('jdr.budget.bascule_modele_moins_cher', false));
    }

    private function motifDeRefus(
        float $seanceApres,
        float $plafondSeance,
        float $moisApres,
        float $plafondMois,
    ): ?string {
        if ($plafondSeance > 0 && $seanceApres > $plafondSeance) {
            return sprintf(
                'Plafond de seance atteint : %.2f $ estimes pour un plafond de %.2f $.',
                $seanceApres, $plafondSeance,
            );
        }

        if ($plafondMois > 0 && $moisApres > $plafondMois) {
            return sprintf(
                'Plafond mensuel atteint : %.2f $ estimes pour un plafond de %.2f $.',
                $moisApres, $plafondMois,
            );
        }

        return null;
    }
}
