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
use App\Services\Ai\NarrationInterrompue;
use App\Services\Ai\NarrationResult;
use App\Services\Ai\Pricing\CostCalculator;
use App\Services\Ai\PromptContext;
use App\Services\Ai\TokenEstimator;
use App\Services\Economie\Bourse;
use App\Services\Economie\PayeurDeLaTable;
use Illuminate\Support\Facades\Log;

/**
 * Le garde-fou de cout.
 *
 * Il s'execute AVANT chaque appel : il estime, compare aux plafonds, et
 * refuse au-dela. Un appel refuse n'atteint jamais l'API, donc ne coute
 * rien, mais il laisse une trace, pour qu'on comprenne pourquoi un tour a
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
            // Des qu'un outil est declare, l'API ajoute d'elle-meme un
            // prompt d'activation qui ne figure nulle part dans ce qu'on
            // envoie, mais qui est facture. Un garde-fou qui l'ignore
            // sous-evalue, et laisse passer l'appel qu'il devait refuser.
            tokensEntree: $contexte->totalTokensEstime()
                + ($contexte->outils !== [] ? TokenEstimator::SURCOUT_OUTILS : 0),
            tokensCachables: $this->tokensCachables($contexte),
            maxTokensSortie: $contexte->maxTokens,
            cacheTtl: $contexte->cacheTtl,
            allersRetours: $this->allersRetoursAttendus($contexte),
            // Aucune remise supposee : le garde-fou estime au tarif plein et
            // constate la remise apres coup, si l'appel est vraiment parti
            // en lot. Escompter une remise avant de savoir, c'est laisser
            // passer un appel qu'on aurait refuse.
            batch: false,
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
     * Combien d'appels a l'API ce prompt va-t-il reellement declencher ?
     *
     * Un tour n'en vaut pas un seul : le MJ consulte une fiche, lance deux
     * des, relit une regle, et chacun de ces allers-retours fait RELIRE tout
     * le prefixe mis en cache. L'estimation n'en tenait aucun compte et
     * sous-evaluait donc tous les tours ou le MJ se sert de ses outils,
     * mesure a 15 % sur un tour reel. Un garde-fou qui sous-evalue laisse
     * passer l'appel qu'il etait charge de refuser.
     *
     * Un prompt sans outil de LECTURE, creation de fiche ou ouverture de
     * scene, ne fait qu'un aller : son unique outil est la sortie, et une
     * sortie termine l'echange.
     */
    private function allersRetoursAttendus(PromptContext $contexte): int
    {
        if (count($contexte->outils) <= 1) {
            return 1;
        }

        return max(1, (int) config('jdr.prompt.allers_retours_estimes', 4));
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
            batch: false,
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
        $facturee = $campagne->facturee();

        // Le plafond mensuel global protege la depense de l'EXPLOITANT :
        // une table facturee est bornee par sa bourse, pas par lui. Le
        // laisser s'appliquer refuserait, a l'echelle, des clients qui ont
        // paye leur enveloppe. Le plafond de seance reste : c'est un
        // reglage de la table.
        $refus = $this->motifDeRefus(
            $depenseSeance + $estimation, $plafondSeance,
            $facturee ? 0 : $depenseMois + $estimation,
            $facturee ? 0 : $plafondMois,
        );

        // La bourse se verifie AVANT l'appel, comme les plafonds : refuser
        // apres coup serait payer l'appel qu'on refuse. Le debit, lui,
        // n'a lieu qu'au succes, dans enregistrer().
        //
        // Qui paie depend du reglage de la table : l'hote, ou le joueur
        // dont c'est le tour. Le refus n'arrive que lorsque PERSONNE ne
        // peut payer (voir PayeurDeLaTable).
        if ($refus === null && $facturee && $objet->facturable()) {
            $prix = (int) $modele->cout_jetons;

            if (app(PayeurDeLaTable::class)->pour($campagne, $prix) === null) {
                $refus = $campagne->reglage('paiement') === 'hote'
                    ? 'La bourse de l\'hôte est vide : il faut '.$prix.' tour(s) '
                        .'pour ce geste. La boutique permet de recharger, et '
                        .'l\'abonnement se renouvelle à sa date anniversaire.'
                    : 'Plus personne à la table n\'a de quoi payer ce geste ('
                        .$prix.' tour(s)). La boutique permet de recharger, et '
                        .'les abonnements se renouvellent à leur date anniversaire.';
            }
        }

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
            // Rien n'est encore parti : le chemin reellement emprunte sera
            // inscrit par `enregistrer()`.
            'batched' => false,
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
        // du vrai modele, le pire des deux mondes : rien ne marche, et
        // rien ne le dit.
        $faux = $resultat->modele === FakeNarrationProvider::NOM;

        // La remise de lot se CONSTATE, elle ne se suppose pas. C'est le
        // fournisseur qui dit par quel chemin l'appel est reellement parti :
        // demander un lot a un fournisseur qui ne sait pas le faire
        // enregistrait la moitie d'une facture entiere.
        $enLot = $resultat->enLot;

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
            batch: $enLot,
            date: $trace->created_at,
        );

        $trace->forceFill([
            'input_tokens' => $resultat->inputTokens,
            'cache_write_tokens' => $resultat->cacheWriteTokens,
            'cache_read_tokens' => $resultat->cacheReadTokens,
            'output_tokens' => $resultat->outputTokens,
            'recit_signes' => $resultat->recitSignes,
            'reflexion_signes' => $resultat->reflexionSignes,
            'outils_signes' => $resultat->outilsSignes,
            'allers_retours' => $resultat->allersRetours,
            // Un tour sans cloture est paye pour rien : le diagnostic doit
            // pouvoir le compter, et dire si le filet de relance a tire.
            'cloture_rendue' => $resultat->clotureRendue,
            'cloture_relancee' => $resultat->clotureRelancee,
            'cost_usd' => $cout,
            'latency_ms' => $resultat->latenceMs,
            'batched' => $enLot,
            'status' => AiCallStatus::Ok,
            // Le modele qui a REELLEMENT repondu, quand il differe de celui
            // qu'on a demande.
            'served_model' => $resultat->modele,
            // `max_tokens` ici veut dire : paye, et perdu. La cloture n'est
            // pas arrivee, donc le tour n'a rien applique.
            'stop_reason' => $resultat->stopReason,
        ])->save();

        // Le geste a abouti : la bourse de l'hote se debite ICI, et nulle
        // part ailleurs. Un appel relance pour cloture manquante reste le
        // meme AiCall, donc le meme debit : un tour resolu vaut un prix,
        // pas un prix par tentative.
        $this->debiterLaBourse($trace);

        // Un tour anormalement cher se SIGNALE : boucle d'outils qui
        // fouille, sortie geante. C'est la rentabilite par client qui se
        // joue, et une derive silencieuse ne se decouvre qu'a la facture.
        $seuil = (float) config('jdr.budget.alerte_tour_usd', 0);

        if ($seuil > 0 && $cout > $seuil) {
            Log::warning('Tour au-dessus du seuil de cout', [
                'campagne' => $trace->campaign_id,
                'tour' => $trace->turn_id,
                'modele' => $trace->model,
                'cout_usd' => $cout,
                'seuil_usd' => $seuil,
                'allers_retours' => $resultat->allersRetours,
                'output_tokens' => $resultat->outputTokens,
            ]);
        }

        return $trace;
    }

    /**
     * Solde un appel en erreur.
     *
     * Quand l'echec survient en pleine boucle d'outils, les allers-retours
     * deja servis ont ete FACTURES par le fournisseur : leurs compteurs
     * arrivent avec l'exception, et l'appel est solde a son cout reel.
     * L'enregistrer a zero ferait sous-compter les plafonds, exactement ce
     * qu'`ai_calls` existe pour empecher.
     */
    public function enregistrerErreur(
        AiCall $trace,
        string $message,
        ?NarrationInterrompue $interrompue = null,
    ): AiCall {
        $champs = [
            'status' => AiCallStatus::Erreur,
            'error_payload' => ['message' => $message],
        ];

        if ($interrompue?->aConsomme() === true) {
            $champs = [
                ...$champs,
                'input_tokens' => $interrompue->inputTokens,
                'cache_write_tokens' => $interrompue->cacheWriteTokens,
                'cache_read_tokens' => $interrompue->cacheReadTokens,
                'output_tokens' => $interrompue->outputTokens,
                'served_model' => $interrompue->modeleServi,
                'cost_usd' => $this->calculateur->cout(
                    provider: $trace->provider,
                    modele: $trace->model,
                    inputTokens: $interrompue->inputTokens,
                    cacheWriteTokens: $interrompue->cacheWriteTokens,
                    cacheReadTokens: $interrompue->cacheReadTokens,
                    outputTokens: $interrompue->outputTokens,
                    cacheTtl: $trace->cache_ttl ?? '5m',
                    batch: false,
                    date: $trace->created_at,
                ),
            ];
        }

        $trace->forceFill($champs)->save();

        return $trace;
    }

    /**
     * Debite la bourse de l'hote pour un geste facturable abouti.
     *
     * Un echec ne se facture pas : le client paie un tour resolu, une
     * fiche ecrite, une scene ouverte, un epilogue rendu, jamais une
     * erreur de notre cote. Le prix est celui du modele DEMANDE, le meme
     * que la facturation en dollars.
     */
    private function debiterLaBourse(AiCall $trace): void
    {
        if (! $trace->purpose->facturable()) {
            return;
        }

        $campagne = $trace->campaign;

        if ($campagne === null || ! $campagne->facturee()) {
            return;
        }

        $prix = (int) (AiModel::parIdentifiant($trace->model)?->cout_jetons ?? 1);

        // Le payeur se redesigne ici plutot que de voyager depuis la
        // verification : entre les deux, personne n'a pu payer pour CETTE
        // partie (le tour est en cours), donc la rotation rend le meme
        // joueur. Et si sa bourse a fondu ailleurs entre-temps, c'est le
        // suivant qui paie, ce qui est le comportement voulu.
        $payeur = app(PayeurDeLaTable::class)->pour($campagne, $prix);

        if ($payeur === null) {
            // Personne ne peut plus payer un geste pourtant rendu : on ne
            // fabrique pas une dette, on journalise. Le tour suivant sera
            // refuse par la verification d'avant-appel.
            Log::warning('Geste rendu sans payeur solvable', [
                'campagne' => $campagne->id,
                'appel' => $trace->id,
                'prix_jetons' => $prix,
            ]);

            return;
        }

        app(Bourse::class)->debiter($payeur, $prix, $campagne, $trace);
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
                'Plafond de séance atteint : %.2f $ estimés pour un plafond de %.2f $.',
                $seanceApres, $plafondSeance,
            );
        }

        if ($plafondMois > 0 && $moisApres > $plafondMois) {
            return sprintf(
                'Plafond mensuel atteint : %.2f $ estimés pour un plafond de %.2f $.',
                $moisApres, $plafondMois,
            );
        }

        return null;
    }
}
