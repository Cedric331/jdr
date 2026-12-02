<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\MemoryLevel;
use App\Enums\SceneStatus;
use App\Enums\TurnStatus;
use App\Jobs\CompacterMemoireJob;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\MemorySummary;
use App\Models\Message;
use App\Models\Ruleset;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\Fake\FakeSummaryProvider;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\MemoryCompactor;

/**
 * Le compactage est ce qui empeche le cout d'un tour d'augmenter avec l'age
 * de la campagne. Sans lui, le bloc des tours recents grossirait
 * indefiniment et chaque tour couterait un peu plus que le precedent.
 */
beforeEach(function (): void {
    $this->resumeur = new FakeSummaryProvider;
    app()->instance(SummaryProvider::class, $this->resumeur);

    AiModel::factory()->pour(AiUsage::Narration)->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)->create(['model_id' => 'narrateur', 'min_cacheable_tokens' => 10]);
    AiModel::factory()->pour(AiUsage::Resume)->defautPour(AiUsage::Resume)
        ->avecPrix(1, 5)->create(['model_id' => 'resumeur']);

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create()->id,
        'session_started_at' => now(),
        'settings' => [...Campaign::REGLAGES_PAR_DEFAUT, 'seuil_compactage_tokens' => 300],
    ]);

    $this->joueur = User::factory()->create();
    $this->partie->members()->attach($this->joueur->id);

    $this->scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => SceneStatus::EnCours,
    ]);

    $this->compacteur = app(MemoryCompactor::class);
});

/** Cree un tour resolu portant des messages. */
function tourResoluAvec(int $nombre, int $longueur = 200): Turn
{
    $test = test();

    $tour = Turn::factory()->resolu()->create([
        'campaign_id' => $test->partie->id,
        'scene_id' => $test->scene->id,
        'number' => (int) $test->partie->turns()->max('number') + 1,
    ]);

    Message::factory()->count($nombre)->create([
        'campaign_id' => $test->partie->id,
        'turn_id' => $tour->id,
        'user_id' => $test->joueur->id,
        'content' => str_repeat('Le groupe avance dans la brume. ', (int) ceil($longueur / 32)),
    ]);

    return $tour;
}

it('ne compacte pas tant que le seuil n est pas franchi', function (): void {
    tourResoluAvec(1, 100);

    expect($this->compacteur->doitCompacter($this->partie))->toBeFalse();
});

it('compacte une fois le seuil franchi', function (): void {
    tourResoluAvec(8, 300);

    expect($this->compacteur->doitCompacter($this->partie))->toBeTrue();
});

/**
 * On n'enleve jamais un message isolement : cela changerait le prefixe et
 * ferait sauter le cache. Ils sortent par PAQUETS, absorbes dans un resume.
 */
it('absorbe les messages dans un resume et les marque en bloc', function (): void {
    tourResoluAvec(8, 300);

    $this->resumeur->repondra('Le groupe a traverse la brume jusqu au gue.');

    $resume = $this->compacteur->compacter($this->partie);

    expect($resume)->not->toBeNull()
        ->and($resume->level)->toBe(MemoryLevel::Scene)
        ->and($resume->content)->toContain('brume')
        ->and($this->partie->messages()->nonCompacte()->count())->toBe(0);
});

it('fait disparaitre du prompt ce qui a ete compacte', function (): void {
    tourResoluAvec(8, 300);

    $tourCourant = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'number' => 99,
        'status' => TurnStatus::Ouvert,
    ]);

    $avant = app(ContextBuilder::class)->construire($tourCourant)->totalTokensEstime();

    $this->resumeur->repondra('Resume court.');
    $this->compacteur->compacter($this->partie);

    $apres = app(ContextBuilder::class)->construire($tourCourant->fresh())->totalTokensEstime();

    // C'est tout l'interet : le prompt retrecit au lieu de grossir.
    expect($apres)->toBeLessThan($avant);
});

/**
 * Un tour en cours n'est pas encore de l'histoire : le compacter
 * supprimerait le contexte dont le MJ a besoin pour le resoudre.
 */
it('ne touche pas aux messages d un tour non resolu', function (): void {
    $ouvert = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'number' => 1,
        'status' => TurnStatus::Ouvert,
    ]);

    Message::factory()->count(8)->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => $ouvert->id,
        'user_id' => $this->joueur->id,
        'content' => str_repeat('Beaucoup de texte. ', 30),
    ]);

    expect($this->compacteur->doitCompacter($this->partie))->toBeFalse()
        ->and($this->compacteur->compacter($this->partie))->toBeNull();
});

it('mesure le compactage dans ai_calls', function (): void {
    tourResoluAvec(8, 300);

    $this->resumeur->repondra('Resume.');
    $this->compacteur->compacter($this->partie);

    $appel = AiCall::where('purpose', 'compactage')->first();

    expect($appel)->not->toBeNull()
        // Le compactage passe par le modele bon marche, pas par celui de
        // narration.
        ->and($appel->model)->toBe('resumeur')
        ->and((int) $appel->input_tokens)->toBeGreaterThan(0)
        // Sans cle, c'est le faux resumeur qui a repondu : la trace le dit,
        // et rien n'est facture.
        ->and($appel->served_model)->toBe('faux-fournisseur')
        ->and((float) $appel->cost_usd)->toBe(0.0);
});

/**
 * Le compactage reste soumis aux plafonds : un compactage qui s'emballe
 * coute aussi cher qu'une narration.
 */
it('renonce au compactage quand le budget le refuse', function (): void {
    tourResoluAvec(8, 300);

    config()->set('jdr.budget.mensuel_usd', 0.00001);

    expect($this->compacteur->compacter($this->partie))->toBeNull()
        // Le jeu continue : le bloc restera simplement plus gros.
        ->and($this->partie->messages()->nonCompacte()->count())->toBeGreaterThan(0);
});

/**
 * Un resume corrige a la main dans Filament ne doit pas etre ecrase par le
 * prochain compactage automatique.
 */
it('respecte un resume verrouille', function (): void {
    tourResoluAvec(8, 300);

    $verrouille = MemorySummary::create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'level' => MemoryLevel::Scene,
        'content' => 'Version corrigee a la main.',
        'locked' => true,
    ]);

    $this->resumeur->repondra('Version automatique.');
    $this->compacteur->compacter($this->partie);

    expect($verrouille->fresh()->content)->toBe('Version corrigee a la main.')
        // Le verrou gele le compactage EN AMONT : pas d'appel paye pour un
        // resume qui serait jete, et surtout pas de messages marques
        // compactes sans etre entres nulle part, ce serait une amnesie
        // silencieuse du MJ.
        ->and($this->resumeur->appels)->toBeEmpty()
        ->and($this->partie->messages()->nonCompacte()->count())->toBeGreaterThan(0);
});

/**
 * « Relancer le compactage » promet de compacter sans attendre le seuil :
 * le drapeau du job doit tenir cette promesse, sinon l'action annonce un
 * appel facture puis ne fait rien, sans un mot.
 */
it('compacte sous le seuil quand on le force', function (): void {
    tourResoluAvec(1, 100);

    expect($this->compacteur->doitCompacter($this->partie))->toBeFalse();

    $this->resumeur->repondra('Resume force.');

    (new CompacterMemoireJob($this->partie->id, sansSeuil: true))
        ->handle($this->compacteur);

    expect($this->partie->messages()->nonCompacte()->count())->toBe(0)
        ->and(MemorySummary::where('level', MemoryLevel::Scene)->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Fin de scene
|--------------------------------------------------------------------------
*/

it('verse le resume de scene dans l histoire de la campagne', function (): void {
    tourResoluAvec(4, 200);

    MemorySummary::create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'level' => MemoryLevel::Scene,
        'content' => 'Le groupe a quitte Bree.',
    ]);

    $this->resumeur->repondra('La compagnie avait quitte Bree et atteint le gue.');

    $resume = $this->compacteur->terminerScene($this->scene);

    expect($resume->level)->toBe(MemoryLevel::Campagne)
        ->and($resume->content)->toContain('Bree')
        // Tout ce qui restait est absorbe : le bloc repart a zero.
        ->and($this->partie->messages()->nonCompacte()->count())->toBe(0);
});

it('donne au resumeur la matiere attendue', function (): void {
    tourResoluAvec(2, 150);

    MemorySummary::create([
        'campaign_id' => $this->partie->id,
        'level' => MemoryLevel::Campagne,
        'content' => 'Histoire precedente.',
    ]);

    $this->compacteur->terminerScene($this->scene);

    $appel = end($this->resumeur->appels);

    expect($appel['matiere'])->toContain('Histoire precedente.')
        ->and($appel['consigne'])->toContain('histoire jusqu\'ici')
        // Le journal se consulte par outil : le repeter dans le resume
        // serait paye a chaque tour.
        ->and($appel['consigne'])->toContain('journal');
});
