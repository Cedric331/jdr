<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\CharacterStatus;
use App\Events\RecapPret;
use App\Jobs\RecapSeanceJob;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\ChronicleEntry;
use App\Models\Message;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\Fake\FakeSummaryProvider;
use App\Services\Ai\TokenEstimator;
use App\Services\Gm\CostGuard;
use App\Services\Gm\TurnOutcomeApplier;
use Illuminate\Support\Facades\Bus;

beforeEach(function (): void {
    $this->resumeur = new FakeSummaryProvider;
    app()->instance(SummaryProvider::class, $this->resumeur);

    AiModel::factory()->pour(AiUsage::Resume)->defautPour(AiUsage::Resume)
        ->avecPrix(1, 5)->create(['model_id' => 'resumeur']);

    $this->hote = User::factory()->create();
    $this->partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'session_started_at' => now()->subHours(2),
    ]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);

    $this->scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);
    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
    ]);
});

/*
|--------------------------------------------------------------------------
| Chronique du monde
|--------------------------------------------------------------------------
*/

/**
 * Regles section 12 : ce que les anciens personnages ont fait reste vrai
 * pour les suivants. L'entree est preparee sans aucun appel a l'IA, les
 * faits sont deja sur la fiche.
 */
it('prepare l entree de Chronique quand un personnage meurt', function (): void {
    $personnage = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        'name' => 'Durbak',
    ]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Durbak', 'pv' => 0]],
    ]);

    $entree = ChronicleEntry::first();

    expect($personnage->fresh()->status)->toBe(CharacterStatus::Mort)
        ->and($entree)->not->toBeNull()
        ->and($entree->name)->toBe('Durbak')
        // Brouillon : les regles demandent l'accord du joueur avant
        // d'inscrire quoi que ce soit.
        ->and($entree->published)->toBeFalse()
        ->and(AiCall::count())->toBe(0);
});

it('n inscrit pas deux fois le meme personnage', function (): void {
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        'name' => 'Durbak',
    ]);

    foreach ([0, 0] as $pv) {
        app(TurnOutcomeApplier::class)->appliquer($this->tour, [
            'modifications_personnages' => [['personnage' => 'Durbak', 'pv' => $pv]],
        ]);
    }

    expect(ChronicleEntry::count())->toBe(1);
});

it('ne met pas les PNJ dans la Chronique', function (): void {
    Character::factory()->pnj()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Gobelin',
    ]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Gobelin', 'pv' => 0]],
    ]);

    expect(ChronicleEntry::count())->toBe(0);
});

it('ne montre que les entrees publiees aux nouvelles parties', function (): void {
    ChronicleEntry::factory()->count(2)->create(['published' => false]);
    ChronicleEntry::factory()->create(['published' => true, 'name' => 'Elendil']);

    expect(ChronicleEntry::query()->publiee()->pluck('name'))->toContain('Elendil')
        ->and(ChronicleEntry::query()->publiee()->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Recapitulatif de seance
|--------------------------------------------------------------------------
*/

it('lance le recapitulatif quand l hote met la partie en pause', function (): void {
    Bus::fake([RecapSeanceJob::class]);

    $this->actingAs($this->hote)
        ->post(route('parties.pause', $this->partie))
        ->assertRedirect();

    expect($this->partie->fresh()->status)->toBe(CampaignStatus::EnPause);

    Bus::assertDispatched(RecapSeanceJob::class);
});

/**
 * Rien ne presse : la seance est finie et personne n'attend, donc le recap
 * est DEMANDE en lot, ce qui le ferait payer moitie prix.
 *
 * Mais la remise se constate, elle ne se suppose pas : tant qu'aucun
 * fournisseur ne sait reellement deposer un lot, l'appel part en synchrone
 * et doit etre compte plein tarif. Enregistrer la remise sur une facture
 * entiere ferait mentir les comptes du projet, ce qui est precisement ce
 * que `ai_calls` existe pour empecher.
 */
it('demande le recapitulatif en lot sans escompter la remise', function (): void {
    Message::factory()->count(3)->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => Turn::factory()->resolu()->create([
            'campaign_id' => $this->partie->id,
            'scene_id' => $this->scene->id,
            'number' => 2,
        ])->id,
        'user_id' => $this->hote->id,
    ]);

    $this->resumeur->repondra('Precedemment : la compagnie atteignait le gue.');

    (new RecapSeanceJob($this->partie->id))->handle(
        $this->resumeur,
        app(TokenEstimator::class),
        app(CostGuard::class),
    );

    $appel = AiCall::where('purpose', 'recap_seance')->first();

    expect(end($this->resumeur->appels)['lot'])->toBeTrue()
        ->and($appel->batched)->toBeFalse()
        ->and($this->partie->fresh()->reglage('recap_seance'))
        ->toContain('Precedemment');
});

/**
 * Le plafond de seance repart a zero a la reprise : sinon une partie
 * reprise le lendemain aurait deja consomme son budget.
 */
it('remet le compteur de seance a zero a la reprise', function (): void {
    $avant = $this->partie->session_started_at;

    // Seule une partie en pause se reprend : c'est le flux reel d'une fin
    // de seance, et la garde de statut est testee par PauseEtRepriseTest.
    $this->partie->forceFill(['status' => CampaignStatus::EnPause])->save();

    $this->actingAs($this->hote)->post(route('parties.reprendre', $this->partie));

    expect($this->partie->fresh()->session_started_at->greaterThan($avant))->toBeTrue()
        ->and($this->partie->fresh()->status)->toBe(CampaignStatus::EnCours);
});

it('reserve la pause a l hote', function (): void {
    $joueur = User::factory()->create();
    $this->partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->actingAs($joueur)
        ->post(route('parties.pause', $this->partie))
        ->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Le rappel demande en pleine partie
|--------------------------------------------------------------------------
*/

/**
 * Le recap etait paye a chaque fin de seance et affiche nulle part. Il est
 * desormais lu, et on peut en redemander un quand la table a perdu le fil.
 *
 * Reserve a l'hote : c'est un appel facture, et quatre joueurs qui cliquent
 * chacun leur tour paieraient quatre fois le meme texte.
 */
it('laisse l hote demander un rappel en cours de partie', function (): void {
    Bus::fake([RecapSeanceJob::class]);

    $this->partie->update(['status' => CampaignStatus::EnCours]);

    $this->actingAs($this->hote)
        ->post(route('parties.recap', $this->partie))
        ->assertRedirect();

    Bus::assertDispatched(
        RecapSeanceJob::class,
        fn (RecapSeanceJob $job) => $job->derniersTours === RecapSeanceJob::TOURS_PAR_DEFAUT,
    );
});

it('refuse le rappel a un joueur', function (): void {
    Bus::fake([RecapSeanceJob::class]);

    $joueur = User::factory()->create();
    $this->partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);
    $this->partie->update(['status' => CampaignStatus::EnCours]);

    $this->actingAs($joueur)
        ->post(route('parties.recap', $this->partie))
        ->assertForbidden();

    Bus::assertNotDispatched(RecapSeanceJob::class);
});

/**
 * Un rappel ne renvoie pas l'histoire entiere a l'API : ce serait repayer
 * ce que la memoire condensee porte deja, pour un texte lu en dix secondes.
 */
it('ne resume que les derniers tours quand on demande un rappel', function (): void {
    $vieux = Turn::factory()->resolu()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'number' => 2,
    ]);

    $recent = Turn::factory()->resolu()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'number' => 3,
    ]);

    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => $vieux->id,
        'user_id' => $this->hote->id,
        'content' => 'Une vieille histoire',
    ]);

    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => $recent->id,
        'user_id' => $this->hote->id,
        'content' => 'Le pont de Tharbad',
    ]);

    (new RecapSeanceJob($this->partie->id, derniersTours: 1))->handle(
        $this->resumeur,
        app(TokenEstimator::class),
        app(CostGuard::class),
    );

    $matiere = end($this->resumeur->appels)['matiere'];

    expect($matiere)->toContain('Le pont de Tharbad')
        ->not->toContain('Une vieille histoire');
});

/**
 * Le titre change avec l'usage : « Precedemment » n'a aucun sens quand la
 * partie est en cours.
 */
it('nomme le rappel autrement que le precedemment', function (): void {
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => Turn::factory()->resolu()->create([
            'campaign_id' => $this->partie->id,
            'scene_id' => $this->scene->id,
            'number' => 4,
        ])->id,
        'user_id' => $this->hote->id,
    ]);

    (new RecapSeanceJob($this->partie->id, derniersTours: 3))->handle(
        $this->resumeur,
        app(TokenEstimator::class),
        app(CostGuard::class),
    );

    expect($this->partie->fresh()->reglage('recap_seance_titre'))
        ->toBe('Où en êtes-vous');
});

/**
 * Paye une fois, relu autant qu'on veut. Il etait ecrit en base et affiche
 * nulle part.
 */
it('sert le recapitulatif a la salle', function (): void {
    $this->partie->forceFill([
        'status' => CampaignStatus::EnCours,
        'settings' => [
            ...$this->partie->settings,
            'recap_seance' => 'Précédemment : la compagnie atteignait le gué.',
            'recap_seance_titre' => 'Précédemment',
        ],
    ])->save();

    $this->actingAs($this->hote)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('recap.titre', 'Précédemment')
            ->where('recap.texte', 'Précédemment : la compagnie atteignait le gué.'));
});

/**
 * Le recap est ecrit par un job, bien apres que la page a repondu : sans un
 * signal au navigateur, celui qui l'a demande payait un appel puis ne voyait
 * rien avant de recharger. Constate en partie reelle le 3 decembre.
 */
it('previent la table quand le recapitulatif atterrit', function (): void {
    Event::fake([RecapPret::class]);

    // Sans matiere, le job s'arrete avant d'appeler quoi que ce soit : il
    // lui faut au moins un tour joue.
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => Turn::factory()->resolu()->create([
            'campaign_id' => $this->partie->id,
            'scene_id' => $this->scene->id,
            'number' => 5,
        ])->id,
        'user_id' => $this->hote->id,
        'content' => 'Le souper est sauve.',
    ]);

    $this->resumeur->repondra('La table a sauve le souper, et les hommes du Sud se sont presentes.');

    (new RecapSeanceJob($this->partie->id, derniersTours: 2))->handle(
        $this->resumeur,
        app(TokenEstimator::class),
        app(CostGuard::class),
    );

    Event::assertDispatched(RecapPret::class, function ($e) {
        return data_get($e->broadcastWith(), 'recap.texte') !== ''
            && data_get($e->broadcastWith(), 'recap.titre') === 'Où en êtes-vous';
    });
});
