<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\CharacterStatus;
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
 * pour les suivants. L'entree est preparee sans aucun appel a l'IA — les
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
 * Rien ne presse : la seance est finie et personne n'attend. L'appel part
 * en LOT, ce qui le fait payer moitie prix.
 */
it('fait partir le recapitulatif en lot', function (): void {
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

    expect($appel->batched)->toBeTrue()
        ->and(end($this->resumeur->appels)['lot'])->toBeTrue()
        ->and($this->partie->fresh()->reglage('recap_seance'))
        ->toContain('Precedemment');
});

/**
 * Le plafond de seance repart a zero a la reprise : sinon une partie
 * reprise le lendemain aurait deja consomme son budget.
 */
it('remet le compteur de seance a zero a la reprise', function (): void {
    $avant = $this->partie->session_started_at;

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
