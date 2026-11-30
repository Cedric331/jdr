<?php

declare(strict_types=1);

use App\Enums\AiCallStatus;
use App\Enums\AiUsage;
use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\TurnStatus;
use App\Events\NarrationChunk;
use App\Jobs\ResoudreTourJob;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\DiceRoll;
use App\Models\JournalEntry;
use App\Models\Message;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\CostGuard;
use App\Services\Gm\MemoryCompactor;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\TurnService;
use Illuminate\Support\Facades\Event;

/**
 * Un tour de bout en bout, sans jamais toucher la vraie API.
 *
 * C'est le test qui prouve que la phase 2 tient : un seul appel, mesure,
 * plafonne, applique cote serveur.
 */
beforeEach(function (): void {
    $this->mj = new FakeNarrationProvider;
    app()->instance(NarrationProvider::class, $this->mj);

    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->hote = User::factory()->create(['name' => 'Cedric']);
    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
        'session_started_at' => now(),
    ]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);

    $this->tour = app(TurnService::class)->ouvrir($this->partie);

    app(MessageService::class)->poster(
        $this->partie, $this->joueur, 'Je pousse la porte de l auberge.',
    );
});

it('resout un tour de bout en bout', function (): void {
    $this->mj->repondra(
        narration: 'La porte cede. Une odeur de biere et de tourbe vous saisit.',
        cloture: [
            'messages_prives' => [['joueur' => 'Elwen', 'contenu' => 'Tu remarques une silhouette encapuchonnee.']],
            'modifications_personnages' => [['personnage' => 'Elwen', 'xp' => 15, 'raison' => 'Entree discrete']],
            'journal' => [[
                'type' => 'lieu', 'cle' => 'poney-fringant',
                'titre' => 'Le Poney Fringant', 'contenu' => 'Auberge de Bree.',
            ]],
        ],
    );

    resoudre($this->tour->id, $this->mj);

    $tour = $this->tour->fresh();

    expect($tour->status)->toBe(TurnStatus::Resolu)
        ->and($tour->resolved_at)->not->toBeNull()
        ->and($tour->lock_token)->toBeNull();

    // La narration devient un message du MJ.
    expect(Message::where('author_type', AuthorType::Mj)->first()->content)
        ->toContain('La porte cede');

    // La cloture a ete appliquee.
    expect(JournalEntry::count())->toBe(1)
        ->and(Message::where('recipient_user_id', $this->joueur->id)->count())->toBe(1)
        ->and(Character::firstWhere('name', 'Elwen')->sheet['xp'])->toBe(15);

    // Le tour suivant est ouvert : les joueurs enchainent.
    expect($this->partie->turns()->count())->toBe(2)
        ->and($this->partie->tourCourant()->number)->toBe(2);
});

it('mesure l appel dans ai_calls', function (): void {
    // Le faux fournisseur repond SOUS LE NOM du vrai modele : c'est la
    // seule facon de parcourir le calcul de cout sans appeler l'API.
    $this->mj->repondra(
        narration: 'Le vent tombe.',
        inputTokens: 1_200, cacheReadTokens: 7_800, outputTokens: 640,
        modele: 'modele-test',
    );

    resoudre($this->tour->id, $this->mj);

    $appel = AiCall::where('status', AiCallStatus::Ok)->first();

    expect($appel)->not->toBeNull()
        ->and($appel->cache_read_tokens)->toBe(7_800)
        ->and((float) $appel->cost_usd)->toBeGreaterThan(0)
        // L'indicateur principal du projet.
        ->and($appel->tauxCacheLecture())->toBeGreaterThan(0.6);
});

/**
 * Le verrou est ce qui garantit qu'on ne paie jamais deux fois le meme
 * tour. Deux jobs lances en parallele ne doivent produire qu'un appel.
 */
it('ne resout jamais deux fois le meme tour', function (): void {
    $this->mj->repondra('Premiere narration.');
    $this->mj->repondra('Seconde narration.');

    resoudre($this->tour->id, $this->mj);
    resoudre($this->tour->id, $this->mj);

    expect(AiCall::count())->toBe(1)
        ->and(Message::where('author_type', AuthorType::Mj)->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Garde-fou de cout
|--------------------------------------------------------------------------
*/

it('ne resout pas le tour quand le plafond est atteint', function (): void {
    config()->set('jdr.budget.mensuel_usd', 0.0001);

    resoudre($this->tour->id, $this->mj);

    $tour = $this->tour->fresh();

    // Le tour reste OUVERT : les joueurs n'ont pas a rejouer leurs actions.
    expect($tour->status)->toBe(TurnStatus::Ouvert)
        ->and(AiCall::where('status', AiCallStatus::Refuse)->count())->toBe(1)
        ->and(Message::where('author_type', AuthorType::Mj)->count())->toBe(0);

    // Et les joueurs comprennent pourquoi.
    expect(Message::where('author_type', AuthorType::Systeme)->first()->content)
        ->toContain('Plafond');
});

/*
|--------------------------------------------------------------------------
| Reponse tronquee
|--------------------------------------------------------------------------
*/

/**
 * Coupee par max_tokens, la reponse peut ne pas contenir `cloturer_tour`.
 * Mieux vaut ne rien appliquer que d'appliquer une cloture a moitie.
 */
it('n applique pas une cloture issue d une reponse tronquee', function (): void {
    $this->mj->repondra(
        narration: 'La porte cede et...',
        cloture: ['modifications_personnages' => [['personnage' => 'Elwen', 'xp' => 999]]],
        stopReason: 'max_tokens',
    );

    resoudre($this->tour->id, $this->mj);

    expect(Character::firstWhere('name', 'Elwen')->sheet['xp'])->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Outils
|--------------------------------------------------------------------------
*/

it('execute les outils de lecture cote serveur', function (): void {
    $this->mj->demanderaLOutil('lancer_des', [
        'expression' => '1d20+7',
        'difficulte' => 25,
        'personnage' => 'Elwen',
        'raison' => 'Ouvrir la porte sans bruit',
    ])->repondra('Le pene cede sans un bruit.');

    resoudre($this->tour->id, $this->mj);

    $jet = DiceRoll::first();

    // Le de a ete lance par le SERVEUR, enregistre, et rattache au tour.
    expect($jet)->not->toBeNull()
        ->and($jet->expression)->toBe('1d20+7')
        ->and($jet->difficulty)->toBe(25)
        ->and($jet->turn_id)->toBe($this->tour->id)
        ->and($jet->total)->toBeGreaterThanOrEqual(8);
});

/*
|--------------------------------------------------------------------------
| Diffusion
|--------------------------------------------------------------------------
*/

it('diffuse la narration au fil de l ecriture', function (): void {
    Event::fake([NarrationChunk::class]);

    $this->mj->repondra(str_repeat('Le vent se leve sur les collines. ', 20));

    resoudre($this->tour->id, $this->mj);

    Event::assertDispatched(NarrationChunk::class);
    Event::assertDispatched(
        NarrationChunk::class,
        fn (NarrationChunk $e) => $e->termine === true,
    );
});

/*
|--------------------------------------------------------------------------
| Ce qui part reellement
|--------------------------------------------------------------------------
*/

it('transmet au MJ un prompt range et cache', function (): void {
    $this->mj->repondra('Narration.');

    resoudre($this->tour->id, $this->mj);

    $contexte = $this->mj->dernierContexte();
    $noms = collect($contexte->blocs)->pluck('nom');

    expect($noms->first())->toBe('systeme')
        ->and($noms->last())->toBe('tour_courant')
        ->and($contexte->blocsCachables())->not->toBeEmpty()
        ->and(collect($contexte->outils)->pluck('name'))->toContain('cloturer_tour');
});

/** Execute le job avec ses dependances resolues. */
function resoudre(int $turnId, FakeNarrationProvider $mj): void
{
    (new ResoudreTourJob($turnId))->handle(
        app(TurnService::class),
        app(ContextBuilder::class),
        app(CostGuard::class),
        app(ToolRegistry::class),
        app(TurnOutcomeApplier::class),
        $mj,
        app(MemoryCompactor::class),
    );
}
