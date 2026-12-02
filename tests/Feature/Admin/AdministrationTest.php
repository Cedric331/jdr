<?php

declare(strict_types=1);

use App\Enums\CampaignStatus;
use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Characters\CharacterResource;
use App\Filament\Resources\ChronicleEntries\ChronicleEntryResource;
use App\Filament\Resources\Invitations\InvitationResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\MemorySummaries\MemorySummaryResource;
use App\Filament\Resources\Messages\MessageResource;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\CharacterRevision;
use App\Models\ChronicleEntry;
use App\Models\Invitation;
use App\Models\JournalEntry;
use App\Models\MemorySummary;
use App\Models\Message;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\SheetRollback;

beforeEach(function (): void {
    $this->admin = User::factory()->create(['is_admin' => true]);
});

/*
|--------------------------------------------------------------------------
| Acces
|--------------------------------------------------------------------------
*/

it('ouvre chaque ressource a un administrateur', function (string $resource): void {
    $this->actingAs($this->admin)
        ->get($resource::getUrl('index'))
        ->assertOk();
})->with([
    CampaignResource::class,
    CharacterResource::class,
    MemorySummaryResource::class,
    JournalEntryResource::class,
    MessageResource::class,
    InvitationResource::class,
    ChronicleEntryResource::class,
]);

it('ferme l administration a qui n est pas administrateur', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get(CampaignResource::getUrl('index'))
        ->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Ce que l'administration ne doit PAS permettre
|--------------------------------------------------------------------------
*/

it('interdit de reecrire un message', function (): void {
    // Reecrire changerait ce que les joueurs ont dit, et ce que le MJ a
    // deja lu, il a pu batir un tour dessus.
    expect(MessageResource::canCreate())->toBeFalse()
        ->and(MessageResource::canEdit(Message::factory()->create()))->toBeFalse()
        ->and(MessageResource::getPages())->toHaveKey('index')
        ->and(MessageResource::getPages())->not->toHaveKey('edit');
});

it('interdit de fabriquer une invitation depuis l administration', function (): void {
    expect(InvitationResource::canCreate())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Retour en arriere sur une fiche
|--------------------------------------------------------------------------
*/

it('retablit les valeurs d avant une revision', function (): void {
    $personnage = Character::factory()->create([
        'sheet' => [
            ...Character::factory()->make()->sheet,
            'pv' => ['actuels' => 4, 'max' => 24],
        ],
    ]);

    $revision = CharacterRevision::factory()->create([
        'character_id' => $personnage->id,
        'diff' => ['pv.actuels' => 4],
        'before' => ['pv.actuels' => 24],
        'reason' => 'Coup de hache',
    ]);

    app(SheetRollback::class)->annuler($revision);

    expect($personnage->fresh()->pvActuels())->toBe(24)
        // L'annulation est elle-meme tracee : rien n'est efface.
        ->and($personnage->revisions()->count())->toBe(2)
        ->and($personnage->fresh()->version)->toBeGreaterThan($personnage->version);
});

it('refuse d annuler une revision sans etat d origine', function (): void {
    $revision = CharacterRevision::factory()->create(['before' => null]);

    expect(fn () => app(SheetRollback::class)->annuler($revision))
        ->toThrow(RuntimeException::class);
});

it('ne ressuscite personne en annulant', function (): void {
    // Remonter des PV ne defait pas une mort : elle est definitive
    // (regles, section 5).
    $personnage = Character::factory()->mort()->create();

    $revision = CharacterRevision::factory()->create([
        'character_id' => $personnage->id,
        'diff' => ['pv.actuels' => 0],
        'before' => ['pv.actuels' => 0],
    ]);

    app(SheetRollback::class)->annuler($revision);

    expect($personnage->fresh()->status)->toBe(CharacterStatus::Mort);
});

it('ne defait pas une mort meme en annulant le changement de statut', function (): void {
    // L'annulation retablit des chiffres, pas un destin : meme la revision
    // qui a tue ne se defait pas, c'est la regle du jeu (section 5), et
    // elle ne depend pas du chemin pris pour la contourner.
    $personnage = Character::factory()->mort()->create();

    $revision = CharacterRevision::factory()->create([
        'character_id' => $personnage->id,
        'diff' => ['statut' => 'mort', 'pv.actuels' => 0],
        'before' => ['statut' => 'vivant', 'pv.actuels' => 12],
    ]);

    app(SheetRollback::class)->annuler($revision);

    $personnage = $personnage->fresh();

    // Les chiffres reviennent, le destin reste.
    expect($personnage->pvActuels())->toBe(12)
        ->and($personnage->status)->toBe(CharacterStatus::Mort);
});

it('enregistre l etat d avant quand le MJ modifie une fiche', function (): void {
    $personnage = Character::factory()->create();
    $pvAvant = $personnage->pvActuels();

    app(TurnOutcomeApplier::class)->appliquer(
        Turn::factory()->create(['campaign_id' => $personnage->campaign_id]),
        [
            'modifications_personnages' => [[
                'personnage' => $personnage->name,
                'pv' => 3,
                'raison' => 'Flèche',
            ]],
        ],
    );

    $revision = $personnage->revisions()->latest('id')->firstOrFail();

    expect($revision->before)->toBe(['pv.actuels' => $pvAvant])
        ->and($revision->estAnnulable())->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| Memoire
|--------------------------------------------------------------------------
*/

it('affiche la page d edition d un resume', function (): void {
    $resume = MemorySummary::factory()->create();

    $this->actingAs($this->admin)
        ->get(MemorySummaryResource::getUrl('edit', ['record' => $resume]))
        ->assertOk();
});

/*
|--------------------------------------------------------------------------
| Chronique
|--------------------------------------------------------------------------
*/

it('ouvre l edition d une entree de chronique en brouillon', function (): void {
    $entree = ChronicleEntry::factory()->create(['published' => false]);

    $this->actingAs($this->admin)
        ->get(ChronicleEntryResource::getUrl('edit', ['record' => $entree]))
        ->assertOk();
});

/*
|--------------------------------------------------------------------------
| Parties
|--------------------------------------------------------------------------
*/

it('ouvre l edition d une partie avec ses reglages', function (): void {
    $partie = Campaign::factory()->create(['status' => CampaignStatus::EnCours]);

    $this->actingAs($this->admin)
        ->get(CampaignResource::getUrl('edit', ['record' => $partie]))
        ->assertOk();
});

it('ouvre l edition d un personnage et son historique', function (): void {
    $personnage = Character::factory()->create(['sheet_status' => SheetStatus::Prete]);

    CharacterRevision::factory()->create(['character_id' => $personnage->id]);

    $this->actingAs($this->admin)
        ->get(CharacterResource::getUrl('edit', ['record' => $personnage]))
        ->assertOk();
});

it('ouvre les listes du journal et des invitations avec des donnees', function (): void {
    $partie = Campaign::factory()->create();

    JournalEntry::factory()->create(['campaign_id' => $partie->id]);
    Invitation::factory()->create(['campaign_id' => $partie->id]);

    $this->actingAs($this->admin)
        ->get(JournalEntryResource::getUrl('index'))
        ->assertOk();

    $this->actingAs($this->admin)
        ->get(InvitationResource::getUrl('index'))
        ->assertOk();
});
