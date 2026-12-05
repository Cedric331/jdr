<?php

declare(strict_types=1);

use App\Enums\AiCallStatus;
use App\Enums\AiUsage;
use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use App\Jobs\ResoudreTourJob;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Message;
use App\Models\Ruleset;
use App\Models\Turn;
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
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Support\Facades\Queue;

/**
 * Ce qui se passe quand la resolution tourne mal.
 *
 * Trois impasses fermees ici : le verrou qu'un worker mort ne rendait
 * jamais, le tour resolu qu'un echec tardif rebasculait en echec (et que
 * l'hote repayait), et le refus de budget que le planificateur redispatchait
 * chaque minute, un message systeme a chaque fois.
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

/*
|--------------------------------------------------------------------------
| Refus de budget : une fois, pas une fois par minute
|--------------------------------------------------------------------------
*/

it('suspend la relance automatique quand le budget refuse le tour', function (): void {
    config()->set('jdr.budget.mensuel_usd', 0.0001);

    tousValident($this->tour);
    resoudreLeTour($this->tour->id, $this->mj);

    $tour = $this->tour->fresh();

    // Le tour reste ouvert, les actions sont conservees, mais il n'est plus
    // candidat a la resolution automatique : sans cela, le planificateur le
    // redispatcherait chaque minute, un message systeme et une ligne
    // ai_calls refusee a chaque fois, toute la nuit.
    expect($tour->status)->toBe(TurnStatus::Ouvert)
        ->and($tour->budget_refused_at)->not->toBeNull()
        ->and($tour->doitEtreResolu())->toBeFalse();

    Queue::fake();
    $this->artisan('jdr:resoudre-tours-expires');
    Queue::assertNotPushed(ResoudreTourJob::class);

    expect(Message::where('author_type', AuthorType::Systeme)->count())->toBe(1);
});

it('leve la suspension quand l hote force la resolution', function (): void {
    $this->tour->forceFill(['budget_refused_at' => now()])->save();

    Queue::fake();

    $this->actingAs($this->hote)
        ->post(route('parties.tour.forcer', $this->partie))
        ->assertRedirect();

    expect($this->tour->fresh()->budget_refused_at)->toBeNull();
    Queue::assertPushed(ResoudreTourJob::class);
});

it('leve la suspension a la reprise de seance', function (): void {
    // Le plafond de seance repart a zero a la reprise : la raison du refus
    // vient de disparaitre, le tour redevient eligible.
    $this->tour->forceFill(['budget_refused_at' => now()])->save();
    $this->partie->forceFill(['status' => CampaignStatus::EnPause])->save();

    $this->actingAs($this->hote)
        ->post(route('parties.reprendre', $this->partie))
        ->assertRedirect();

    expect($this->tour->fresh()->budget_refused_at)->toBeNull()
        ->and($this->partie->fresh()->status)->toBe(CampaignStatus::EnCours);
});

/*
|--------------------------------------------------------------------------
| Un tour resolu ne se rebascule jamais
|--------------------------------------------------------------------------
*/

it('ne rebascule jamais un tour resolu en echec', function (): void {
    // Un tour resolu est un tour paye et applique : si l'ouverture du tour
    // suivant ou le compactage echoue apres coup, le rebasculer en echec
    // inviterait l'hote a relancer, donc a payer et appliquer deux fois.
    $this->tour->forceFill([
        'status' => TurnStatus::Resolu,
        'resolved_at' => now(),
    ])->save();

    app(TurnService::class)->liberer($this->tour, echoue: true);

    expect($this->tour->fresh()->status)->toBe(TurnStatus::Resolu);
});

/*
|--------------------------------------------------------------------------
| Le verrou se rend toujours
|--------------------------------------------------------------------------
*/

it('rend le verrou quand le job echoue sans passer par le catch', function (): void {
    app(TurnService::class)->verrouiller($this->tour);

    (new ResoudreTourJob($this->tour->id))->failed(new RuntimeException('worker tue'));

    $tour = $this->tour->fresh();

    expect($tour->status)->toBe(TurnStatus::Echoue)
        ->and($tour->lock_token)->toBeNull();

    expect(Message::where('author_type', AuthorType::Systeme)->first()->content)
        ->toContain('relancer');
});

it('ne touche pas un tour deja resolu quand failed() arrive en retard', function (): void {
    $this->tour->forceFill([
        'status' => TurnStatus::Resolu,
        'resolved_at' => now(),
    ])->save();

    (new ResoudreTourJob($this->tour->id))->failed(null);

    expect($this->tour->fresh()->status)->toBe(TurnStatus::Resolu)
        ->and(Message::where('author_type', AuthorType::Systeme)->count())->toBe(0);
});

it('passe en echec un tour dont le verrou est perime', function (): void {
    app(TurnService::class)->verrouiller($this->tour);

    // Le worker est mort sans rien rendre : le verrou date d'avant le
    // timeout du job plus la marge.
    $this->tour->fresh()->forceFill(['locked_at' => now()->subSeconds(600)])->save();

    AiCall::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => $this->tour->id,
        'status' => AiCallStatus::Estime,
        'cost_usd' => 0,
    ]);

    $this->artisan('jdr:resoudre-tours-expires');

    $tour = $this->tour->fresh();

    expect($tour->status)->toBe(TurnStatus::Echoue)
        ->and($tour->lock_token)->toBeNull();

    // L'appel du worker mort est solde : il ne reste pas « estime » a
    // fausser le tableau de bord.
    expect(AiCall::where('turn_id', $this->tour->id)->first()->status)
        ->toBe(AiCallStatus::Erreur);

    // Et la table sait quoi faire.
    expect(Message::where('author_type', AuthorType::Systeme)->first()->content)
        ->toContain('relancer');
});

it('laisse en paix un verrou encore frais', function (): void {
    app(TurnService::class)->verrouiller($this->tour);

    $this->artisan('jdr:resoudre-tours-expires');

    expect($this->tour->fresh()->status)->toBe(TurnStatus::EnResolution);
});

/*
|--------------------------------------------------------------------------
| La bascule de modele est honnete
|--------------------------------------------------------------------------
*/

/**
 * Quand le garde retrograde vers un modele moins cher, c'est ce modele-la
 * qui doit repondre. Sans cela, le modele cher repondait et `ai_calls`
 * facturait au tarif du pas cher : la trace mentait, ce que le projet
 * s'interdit.
 */
it('fait repondre le modele retrograde, pas le modele cher', function (): void {
    // Les modeles sedimentes par les migrations (Haiku 5.5 en tete)
    // fausseraient la bascule : seuls les gabarits du test comptent.
    AiModel::query()->update(['actif' => false]);

    AiModel::factory()->pour(AiUsage::Narration)->avecPrix(1, 5)
        ->create(['model_id' => 'modele-economique', 'min_cacheable_tokens' => 10]);

    $this->partie->update([
        'settings' => [
            ...$this->partie->settings,
            'budget_seance_usd' => 1.0,
            'bascule_modele_moins_cher' => true,
        ],
    ]);

    // 85 % du plafond : l'alerte est franchie, la bascule s'applique.
    AiCall::factory()->create([
        'campaign_id' => $this->partie->id,
        'cost_usd' => 0.85,
        'status' => AiCallStatus::Ok,
    ]);

    $this->mj->repondra('Le vent retombe.');
    resoudreLeTour($this->tour->id, $this->mj);

    expect($this->mj->dernierContexte()->modele->model_id)->toBe('modele-economique')
        ->and(AiCall::where('turn_id', $this->tour->id)->first()->model)->toBe('modele-economique');
});

/*
|--------------------------------------------------------------------------
| Pas de tour ouvert sur une histoire finie
|--------------------------------------------------------------------------
*/

it('n ouvre pas de tour suivant sur une partie terminee', function (): void {
    // La partie a ete close pendant que le MJ ecrivait : la resolution va a
    // son terme (le tour est paye), mais aucun tour ne s'ouvre sur une
    // histoire terminee.
    $this->partie->forceFill(['status' => CampaignStatus::Terminee])->save();

    $this->mj->repondra('Le vent retombe.');
    resoudreLeTour($this->tour->id, $this->mj);

    expect($this->tour->fresh()->status)->toBe(TurnStatus::Resolu)
        ->and($this->partie->turns()->count())->toBe(1);
});

function tousValident(Turn $tour): void
{
    foreach ($tour->participants()->pluck('users.id') as $userId) {
        $tour->participants()->updateExistingPivot($userId, [
            'status' => TurnParticipationStatus::Valide->value,
            'ready_at' => now(),
        ]);
    }

    $tour->forceFill(['first_ready_at' => now()])->save();
}

/** Execute le job avec ses dependances resolues. */
function resoudreLeTour(int $turnId, FakeNarrationProvider $mj): void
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

/*
|--------------------------------------------------------------------------
| L'hote doit POUVOIR relancer
|--------------------------------------------------------------------------
|
| Un refus de budget laisse le tour ouvert ET complet : plus personne
| n'est attendu, et le statut n'est pas « echoue ». Le bandeau n'offrait
| alors aucun bouton, ni « forcer » qui exige des joueurs attendus, ni
| « relancer » qui exige un echec. L'hote ajustait son budget et restait
| devant une table figee, sans rien a cliquer.
*/
it('annonce le refus de budget a la salle', function (): void {
    // Tout le monde a joue : c'est bien pour cela que la resolution est
    // partie, et c'est ce qui faisait disparaitre le bouton.
    $this->tour->participants()->update([
        'status' => TurnParticipationStatus::Valide->value,
    ]);
    $this->tour->forceFill(['budget_refused_at' => now()])->save();

    $reponse = $this->actingAs($this->hote)->get(route('parties.show', $this->partie));

    $tour = $reponse->viewData('page')['props']['tour'];

    expect($tour['budgetRefuse'])->toBeTrue()
        ->and($tour['statut'])->toBe('ouvert')
        ->and($tour['attendus'])->toBeEmpty();
});

/** Hors refus, le drapeau reste baisse : il ne se deduit d'aucun statut. */
it('ne signale aucun refus sur un tour ordinaire', function (): void {
    $reponse = $this->actingAs($this->hote)->get(route('parties.show', $this->partie));

    expect($reponse->viewData('page')['props']['tour']['budgetRefuse'])->toBeFalse();
});

/**
 * Le message de refus promet que le budget s'ajuste « dans les reglages
 * de la partie ». Il n'y etait pas : l'hote devait quitter la table pour
 * l'administration afin de debloquer sa propre partie.
 */
it('laisse l hote ajuster le budget depuis la salle', function (): void {
    $this->actingAs($this->hote)
        ->patch(route('parties.reglages', $this->partie), [
            'budget_seance_usd' => 12.5,
            'images_enabled' => false,
            'voix_openai_enabled' => true,
        ])
        ->assertRedirect();

    expect((float) $this->partie->fresh()->reglage('budget_seance_usd'))->toBe(12.5);
});

/*
|--------------------------------------------------------------------------
| La file ne reprend pas un job qui tourne encore
|--------------------------------------------------------------------------
*/

/**
 * Deux tours d'une seance de trois heures ont ete repris a la
 * quatre-vingt-dixieme seconde, pendant que l'appel a l'API etait encore en
 * vol : `retry_after` valait 90 secondes, et une narration d'Opus en prend
 * 60 a 85. La reprise echouait aussitot (`$tries = 1`), rendait le verrou,
 * et annoncait a la table « Le MJ n'a pas pu repondre » QUINZE SECONDES
 * avant que la narration n'arrive pour de bon.
 *
 * C'est le garde-fou central du projet qui sautait : un tour paye une
 * seule fois. La creation de fiche, qui n'a pas `$tries = 1`, pouvait elle
 * etre payee trois fois.
 *
 * Le test lit les `timeout` reels des jobs : ajouter demain un job plus
 * long que `retry_after` le fera echouer, ce qui est exactement le moment
 * ou il faut le savoir.
 */
it('laisse a chaque job plus de temps que son timeout avant de le reprendre', function (): void {
    $timeouts = collect(glob(app_path('Jobs/*.php')))
        ->map(fn (string $chemin): string => 'App\\Jobs\\'.basename($chemin, '.php'))
        ->filter(fn (string $classe): bool => class_exists($classe))
        ->map(fn (string $classe) => (new ReflectionClass($classe))
            ->getDefaultProperties()['timeout'] ?? 0)
        ->map(fn ($valeur): int => (int) $valeur);

    expect($timeouts->max())->toBeGreaterThan(0)
        ->and(config('queue.connections.redis.retry_after'))
        ->toBeGreaterThan($timeouts->max());
});

/**
 * Et si la file reprenait quand meme un job encore en cours, la reprise ne
 * doit toucher a rien : un verrou ne se rend que par la tentative qui l'a
 * pris, ou par le tour de garde du planificateur, qui seul sait distinguer
 * un worker tue d'un worker lent.
 */
it('ne rend pas le verrou d une resolution encore en vol', function (): void {
    app(TurnService::class)->verrouiller($this->tour);

    $enVol = $this->tour->fresh();

    expect($enVol->status)->toBe(TurnStatus::EnResolution);

    (new ResoudreTourJob($this->tour->id))->failed(
        new MaxAttemptsExceededException,
    );

    $apres = $this->tour->fresh();

    expect($apres->status)->toBe(TurnStatus::EnResolution)
        ->and($apres->lock_token)->toBe($enVol->lock_token)
        ->and(Message::where('author_type', AuthorType::Systeme)->count())->toBe(0);
});
