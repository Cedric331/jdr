<?php

declare(strict_types=1);

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\AiUsage;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Ai\NarrationInterrompue;
use App\Services\Ai\NarrationResult;
use App\Services\Ai\Pricing\CostCalculator;
use App\Services\Ai\PromptBlock;
use App\Services\Ai\PromptContext;
use App\Services\Ai\TokenEstimator;
use App\Services\Gm\CostGuard;

beforeEach(function (): void {
    $this->modele = AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-cher', 'label' => 'Cher']);

    $this->partie = Campaign::factory()->create([
        'settings' => [
            ...Campaign::REGLAGES_PAR_DEFAUT,
            'budget_seance_usd' => 1.0,
            'max_tokens' => 1000,
        ],
        'session_started_at' => now(),
    ]);

    $this->guard = app(CostGuard::class);
    $this->calculateur = app(CostCalculator::class);
});

/** Contexte minimal : 10 000 tokens d'entree dont 8 000 cachables. */
function contexteDe(
    AiModel $modele,
    int $entree = 10_000,
    int $cachable = 8_000,
    int $sortie = 1_000,
    bool $avecOutilsDeLecture = false,
): PromptContext {
    // Deux outils ou plus veut dire qu'il y en a d'autres que la sortie,
    // donc que le MJ peut consulter, donc des allers-retours a payer.
    $outils = $avecOutilsDeLecture
        ? [['name' => 'lancer_des'], ['name' => 'cloturer_tour']]
        : [];

    return new PromptContext(
        blocs: [
            new PromptBlock('systeme', 'systeme', 'system', true),
            new PromptBlock('tour_courant', 'actions', 'user'),
        ],
        outils: $outils,
        modele: $modele,
        maxTokens: $sortie,
        cacheTtl: '5m',
        promptVersion: 'test',
        tokensParBloc: [
            'outils' => 0,
            'systeme' => $cachable,
            'tour_courant' => $entree - $cachable,
        ],
    );
}

/*
|--------------------------------------------------------------------------
| Calcul du cout
|--------------------------------------------------------------------------
*/

it('chiffre un appel depuis la grille tarifaire', function (): void {
    // 1 M de tokens d'entree a 3 $, 1 M de sortie a 15 $.
    $cout = $this->calculateur->cout(
        provider: 'anthropic',
        modele: 'modele-cher',
        inputTokens: 1_000_000,
        outputTokens: 1_000_000,
    );

    expect($cout)->toBe(18.0);
});

it('fait payer l ecriture d une heure plus cher que celle de cinq minutes', function (): void {
    $cinqMinutes = $this->calculateur->cout('anthropic', 'modele-cher', cacheWriteTokens: 1_000_000, cacheTtl: '5m');
    $uneHeure = $this->calculateur->cout('anthropic', 'modele-cher', cacheWriteTokens: 1_000_000, cacheTtl: '1h');

    // x1,25 contre x2 : le cache long ne se justifie que s'il survit assez
    // longtemps pour etre relu.
    expect($cinqMinutes)->toBe(3.75)
        ->and($uneHeure)->toBe(6.0);
});

it('rend la lecture de cache dix fois moins chere que l entree', function (): void {
    $entree = $this->calculateur->cout('anthropic', 'modele-cher', inputTokens: 1_000_000);
    $cache = $this->calculateur->cout('anthropic', 'modele-cher', cacheReadTokens: 1_000_000);

    expect($cache)->toBe(round($entree * 0.1, 6));
});

it('applique la remise de l API Batch', function (): void {
    $normal = $this->calculateur->cout('anthropic', 'modele-cher', outputTokens: 1_000_000);
    $lot = $this->calculateur->cout('anthropic', 'modele-cher', outputTokens: 1_000_000, batch: true);

    expect($lot)->toBe($normal / 2);
});

/**
 * Mieux vaut un cout manquant, visible dans les totaux, qu'un cout invente.
 */
it('ne devine aucun tarif pour un modele inconnu', function (): void {
    expect($this->calculateur->cout('anthropic', 'modele-fantome', inputTokens: 1_000_000))
        ->toBe(0.0);
});

/**
 * L'estimation d'avant appel suppose le PIRE : que tout le prefixe cachable
 * sera a reecrire. Un plafond ne doit jamais etre franchi parce qu'on avait
 * vu trop optimiste.
 */
it('estime au pire, en supposant le cache a reecrire', function (): void {
    $estime = $this->calculateur->estimer(
        provider: 'anthropic',
        modele: 'modele-cher',
        tokensEntree: 10_000,
        tokensCachables: 8_000,
        maxTokensSortie: 1_000,
    );

    $siToutEtaitRelu = $this->calculateur->cout(
        'anthropic', 'modele-cher',
        inputTokens: 2_000, cacheReadTokens: 8_000, outputTokens: 1_000,
    );

    expect($estime)->toBeGreaterThan($siToutEtaitRelu);
});

/*
|--------------------------------------------------------------------------
| Plafonds
|--------------------------------------------------------------------------
*/

it('autorise un appel sous les plafonds et trace l estimation', function (): void {
    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele), AiPurpose::Narration,
    );

    expect($decision->autorise)->toBeTrue()
        ->and($decision->raison)->toBeNull()
        ->and($decision->trace->status)->toBe(AiCallStatus::Estime)
        ->and((float) $decision->trace->estimated_cost_usd)->toBeGreaterThan(0);
});

it('refuse un appel qui ferait depasser le plafond de seance', function (): void {
    // Une depense deja proche du plafond d'un dollar.
    AiCall::factory()->create([
        'campaign_id' => $this->partie->id,
        'cost_usd' => 0.99,
        'status' => AiCallStatus::Ok,
    ]);

    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele), AiPurpose::Narration,
    );

    expect($decision->autorise)->toBeFalse()
        ->and($decision->raison)->toContain('Plafond de séance')
        ->and($decision->trace->status)->toBe(AiCallStatus::Refuse)
        ->and((float) $decision->trace->cost_usd)->toBe(0.0);
});

it('refuse un appel qui ferait depasser le plafond mensuel', function (): void {
    config()->set('jdr.budget.mensuel_usd', 0.001);

    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele), AiPurpose::Narration,
    );

    expect($decision->autorise)->toBeFalse()
        ->and($decision->raison)->toContain('Plafond mensuel');
});

/**
 * Un appel refuse n'a jamais atteint l'API : il ne doit pas gonfler les
 * totaux, mais il doit rester visible pour qu'on comprenne le blocage.
 */
it('ne compte pas un appel refuse dans la depense', function (): void {
    config()->set('jdr.budget.mensuel_usd', 0.001);

    $this->guard->verifier($this->partie, contexteDe($this->modele), AiPurpose::Narration);

    expect(AiCall::count())->toBe(1)
        ->and($this->guard->depenseSeance($this->partie))->toBe(0.0);
});

/**
 * Le plafond de seance a besoin d'un point de depart : sans lui, il se
 * confondrait avec le mensuel des la deuxieme soiree.
 */
it('ne compte que la depense de la seance en cours', function (): void {
    AiCall::factory()->create([
        'campaign_id' => $this->partie->id,
        'cost_usd' => 5.0,
        'status' => AiCallStatus::Ok,
        'created_at' => now()->subDays(3),
    ]);

    expect($this->guard->depenseSeance($this->partie))->toBe(0.0);
});

/*
|--------------------------------------------------------------------------
| Bascule vers un modele moins cher
|--------------------------------------------------------------------------
*/

it('bascule sur un modele moins cher quand l alerte est franchie', function (): void {
    // Les modeles sedimentes par les migrations (Haiku 5.5 en tete)
    // fausseraient la bascule : seuls les gabarits du test comptent.
    AiModel::query()->update(['actif' => false]);

    AiModel::factory()->pour(AiUsage::Narration)->avecPrix(1, 5)
        ->create(['model_id' => 'modele-economique']);

    $this->partie->update([
        'settings' => [
            ...$this->partie->settings,
            'bascule_modele_moins_cher' => true,
        ],
    ]);

    // 85 % du plafond d'un dollar : au-dela du seuil d'alerte de 80 %.
    AiCall::factory()->create([
        'campaign_id' => $this->partie->id,
        'cost_usd' => 0.85,
        'status' => AiCallStatus::Ok,
    ]);

    $decision = $this->guard->verifier(
        $this->partie->fresh(), contexteDe($this->modele, 1000, 0, 100), AiPurpose::Narration,
    );

    expect($decision->alerte)->toBeTrue()
        ->and($decision->modeleRetrograde)->toBeTrue()
        ->and($decision->modele->model_id)->toBe('modele-economique')
        ->and($decision->trace->model)->toBe('modele-economique');
});

/**
 * Changer de modele change aussi le ton du recit : la bascule reste un
 * choix explicite de l'hote.
 */
it('ne bascule pas tant que l option est eteinte', function (): void {
    AiModel::factory()->pour(AiUsage::Narration)->avecPrix(1, 5)
        ->create(['model_id' => 'modele-economique']);

    AiCall::factory()->create([
        'campaign_id' => $this->partie->id,
        'cost_usd' => 0.85,
        'status' => AiCallStatus::Ok,
    ]);

    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele, 1000, 0, 100), AiPurpose::Narration,
    );

    expect($decision->alerte)->toBeTrue()
        ->and($decision->modeleRetrograde)->toBeFalse()
        ->and($decision->modele->model_id)->toBe('modele-cher');
});

/*
|--------------------------------------------------------------------------
| Cout reel
|--------------------------------------------------------------------------
*/

it('ecrit les compteurs reels apres l appel', function (): void {
    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele), AiPurpose::Narration,
    );

    $this->guard->enregistrer($decision->trace, new NarrationResult(
        narration: 'Le vent se leve sur Bree.',
        inputTokens: 1_200,
        cacheWriteTokens: 0,
        cacheReadTokens: 7_800,
        outputTokens: 640,
        latenceMs: 4200,
        modele: 'modele-cher',
        allersRetours: 3,
    ));

    $trace = $decision->trace->fresh();

    expect($trace->status)->toBe(AiCallStatus::Ok)
        ->and($trace->cache_read_tokens)->toBe(7_800)
        ->and($trace->latency_ms)->toBe(4200)
        ->and((float) $trace->cost_usd)->toBeGreaterThan(0)
        // L'indicateur principal du projet : plus de 60 % de l'entree relue.
        ->and($trace->tauxCacheLecture())->toBeGreaterThan(0.6)
        // Le compte reel des allers-retours, pour confronter l'estimation
        // de CostGuard a la mesure apres chaque seance.
        ->and($trace->allers_retours)->toBe(3);
});

it('garde l estimation a cote du reel pour verifier qu elle ne sous-evalue pas', function (): void {
    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele), AiPurpose::Narration,
    );

    $this->guard->enregistrer($decision->trace, new NarrationResult(
        narration: '...',
        inputTokens: 2_000,
        cacheWriteTokens: 8_000,
        cacheReadTokens: 0,
        outputTokens: 1_000,
        modele: 'modele-cher',
    ));

    $trace = $decision->trace->fresh();

    // Meme dans le pire des cas, tout le cache reecrit, sortie au maximum
    // l'estimation reste au-dessus du reel.
    expect((float) $trace->estimated_cost_usd)
        ->toBeGreaterThanOrEqual((float) $trace->cost_usd);
});

it('trace une erreur d appel sans la confondre avec un refus', function (): void {
    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele), AiPurpose::Narration,
    );

    $this->guard->enregistrerErreur($decision->trace, 'Surcharge temporaire.');

    expect($decision->trace->fresh()->status)->toBe(AiCallStatus::Erreur);
});

/*
|--------------------------------------------------------------------------
| Le faux fournisseur ne doit jamais passer pour le vrai
|--------------------------------------------------------------------------
|
| Le piege : on renseigne ANTHROPIC_API_KEY sans redemarrer le worker. Celui-ci
| garde en memoire la configuration lue a son demarrage, continue de servir des
| reponses toutes faites, et rien ne le signale. On joue une seance entiere en
| croyant parler au MJ.
|
*/

it('n impute aucun cout a un appel servi par le faux fournisseur', function (): void {
    $campagne = Campaign::factory()->create(['session_started_at' => now()]);
    $modele = AiModel::factory()
        ->pour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test']);

    $decision = app(CostGuard::class)->verifierSimple(
        campagne: $campagne,
        modele: $modele,
        tokensEntree: 5_000,
        maxTokensSortie: 900,
        objet: AiPurpose::Narration,
    );

    $trace = app(CostGuard::class)->enregistrer(
        $decision->trace,
        new NarrationResult(
            narration: 'Rien ne se passe.',
            inputTokens: 5_000,
            outputTokens: 400,
            modele: FakeNarrationProvider::NOM,
        ),
    );

    expect((float) $trace->cost_usd)->toBe(0.0)
        // Le nom demandé reste lisible, mais la trace dit qui a répondu.
        ->and($trace->model)->toBe('modele-test')
        ->and($trace->served_model)->toBe(FakeNarrationProvider::NOM);
});

it('facture d apres le modele demande, pas l identifiant date renvoye', function (): void {
    // L'API sert parfois « claude-sonnet-5-20260101 », qui n'a pas de ligne
    // dans `ai_prices`. Facturer d'apres ce nom donnerait un cout nul.
    $campagne = Campaign::factory()->create(['session_started_at' => now()]);
    $modele = AiModel::factory()
        ->pour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test']);

    $decision = app(CostGuard::class)->verifierSimple(
        campagne: $campagne,
        modele: $modele,
        tokensEntree: 5_000,
        maxTokensSortie: 900,
        objet: AiPurpose::Narration,
    );

    $trace = app(CostGuard::class)->enregistrer(
        $decision->trace,
        new NarrationResult(
            narration: 'Le vent se lève.',
            inputTokens: 5_000,
            outputTokens: 400,
            modele: 'modele-test-20260101',
        ),
    );

    expect((float) $trace->cost_usd)->toBeGreaterThan(0)
        ->and($trace->served_model)->toBe('modele-test-20260101');
});

/*
|--------------------------------------------------------------------------
| Ce qu'un tour coute VRAIMENT
|--------------------------------------------------------------------------
*/

/**
 * Un tour n'est pas un appel.
 *
 * Le MJ consulte une fiche, lance deux des, relit une regle : chacun de ces
 * allers-retours RELIT tout le prefixe mis en cache. L'estimation n'en
 * tenait aucun compte et sous-evaluait donc tous les tours ou le MJ se sert
 * de ses outils, mesure a 15 % sur un tour reel. Un garde-fou qui
 * sous-evalue laisse passer l'appel qu'il etait charge de refuser.
 */
it('compte les allers-retours d outils dans son estimation', function (): void {
    config()->set('jdr.prompt.allers_retours_estimes', 4);

    $sansOutils = $this->guard->verifier(
        campagne: $this->partie,
        contexte: contexteDe($this->modele),
        objet: AiPurpose::Narration,
    );

    $avecOutils = $this->guard->verifier(
        campagne: $this->partie,
        contexte: contexteDe($this->modele, avecOutilsDeLecture: true),
        objet: AiPurpose::Narration,
    );

    // Quatre allers : le prefixe est ecrit une fois puis relu trois fois,
    // et la part non cachable repart a chaque tour. La sortie, elle, ne se
    // compte qu'une fois : les allers intermediaires ne portent que des
    // appels d'outils. S'y ajoute le prompt d'activation des outils que
    // l'API insere d'elle-meme et facture (SURCOUT_OUTILS).
    $attendu = $this->calculateur->cout(
        provider: 'anthropic',
        modele: 'modele-cher',
        inputTokens: (2_000 + TokenEstimator::SURCOUT_OUTILS) * 4,
        cacheWriteTokens: 8_000,
        cacheReadTokens: 8_000 * 3,
        outputTokens: 1_000,
    );

    expect($avecOutils->coutEstime)->toBe($attendu)
        ->and($avecOutils->coutEstime)->toBeGreaterThan($sansOutils->coutEstime);
});

/**
 * Un prompt dont le seul outil est la sortie ne fait qu'un aller : une
 * cloture termine l'echange. Creation de fiche et ouverture de scene ne
 * doivent donc pas etre surestimees.
 */
it('n invente pas d allers-retours quand il n y a rien a consulter', function (): void {
    config()->set('jdr.prompt.allers_retours_estimes', 4);

    $decision = $this->guard->verifier(
        campagne: $this->partie,
        contexte: contexteDe($this->modele),
        objet: AiPurpose::CreationFiche,
    );

    expect($decision->coutEstime)->toBe($this->calculateur->cout(
        provider: 'anthropic',
        modele: 'modele-cher',
        inputTokens: 2_000,
        cacheWriteTokens: 8_000,
        outputTokens: 1_000,
    ));
});

/**
 * La remise de lot se CONSTATE, elle ne se suppose pas.
 *
 * Demander un lot a un fournisseur qui ne sait pas le deposer faisait
 * enregistrer la moitie d'une facture entiere : nos comptes disaient autre
 * chose que ceux d'Anthropic, ce que `ai_calls` existe justement pour
 * empecher.
 */
it('n applique la remise de lot que si l appel est vraiment parti en lot', function (): void {
    $plein = $this->guard->enregistrer(
        $this->guard->verifierSimple(
            campagne: $this->partie,
            modele: $this->modele,
            tokensEntree: 5_000,
            maxTokensSortie: 400,
            objet: AiPurpose::RecapSeance,
        )->trace,
        new NarrationResult(
            narration: 'Précédemment...',
            inputTokens: 5_000,
            outputTokens: 400,
            modele: 'modele-cher',
            enLot: false,
        ),
    );

    $enLot = $this->guard->enregistrer(
        $this->guard->verifierSimple(
            campagne: $this->partie,
            modele: $this->modele,
            tokensEntree: 5_000,
            maxTokensSortie: 400,
            objet: AiPurpose::RecapSeance,
        )->trace,
        new NarrationResult(
            narration: 'Précédemment...',
            inputTokens: 5_000,
            outputTokens: 400,
            modele: 'modele-cher',
            enLot: true,
        ),
    );

    expect($plein->batched)->toBeFalse()
        ->and($enLot->batched)->toBeTrue()
        ->and((float) $enLot->cost_usd)->toBe(round((float) $plein->cost_usd * 0.5, 6));
});

/**
 * Et l'estimation ne l'escompte jamais : refuser un appel trop tard parce
 * qu'on avait compte sur une remise revient a ne pas avoir de plafond.
 */
it('estime au tarif plein meme pour un objet qui part en lot', function (): void {
    $recap = $this->guard->verifierSimple(
        campagne: $this->partie,
        modele: $this->modele,
        tokensEntree: 5_000,
        maxTokensSortie: 400,
        objet: AiPurpose::RecapSeance,
    );

    $narration = $this->guard->verifierSimple(
        campagne: $this->partie,
        modele: $this->modele,
        tokensEntree: 5_000,
        maxTokensSortie: 400,
        objet: AiPurpose::Narration,
    );

    expect($recap->coutEstime)->toBe($narration->coutEstime);
});

/*
|--------------------------------------------------------------------------
| Solde d'un appel en erreur
|--------------------------------------------------------------------------
*/

/**
 * Une erreur au troisieme aller-retour n'annule pas la facture des deux
 * premiers : Anthropic les a servis. Les enregistrer a zero ferait
 * sous-compter les plafonds, exactement ce qu'ai_calls existe pour empecher.
 */
it('solde au cout reel un appel interrompu en pleine boucle d outils', function (): void {
    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele), AiPurpose::Narration,
    );

    $interrompue = new NarrationInterrompue(
        new RuntimeException('coupure reseau'),
        inputTokens: 2_000,
        cacheWriteTokens: 0,
        cacheReadTokens: 16_000,
        outputTokens: 800,
        modeleServi: 'modele-cher-20260101',
    );

    $trace = $this->guard->enregistrerErreur($decision->trace, $interrompue->getMessage(), $interrompue);

    expect($trace->status)->toBe(AiCallStatus::Erreur)
        ->and($trace->output_tokens)->toBe(800)
        ->and((float) $trace->cost_usd)->toBeGreaterThan(0)
        ->and($trace->served_model)->toBe('modele-cher-20260101');
});

it('solde a zero une erreur survenue avant tout aller-retour', function (): void {
    $decision = $this->guard->verifier(
        $this->partie, contexteDe($this->modele), AiPurpose::Narration,
    );

    $interrompue = new NarrationInterrompue(
        new RuntimeException('cle invalide'),
        inputTokens: 0, cacheWriteTokens: 0, cacheReadTokens: 0, outputTokens: 0,
    );

    $trace = $this->guard->enregistrerErreur($decision->trace, $interrompue->getMessage(), $interrompue);

    expect($trace->status)->toBe(AiCallStatus::Erreur)
        ->and((float) $trace->cost_usd)->toBe(0.0);
});
