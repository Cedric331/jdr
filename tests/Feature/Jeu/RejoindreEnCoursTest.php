<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Enums\TurnStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Jeu\CampaignService;

/**
 * Rejoindre une partie en cours : l'arrivant cree sa fiche pendant que la
 * table joue, puis le MJ l'introduit dans la fiction.
 */
beforeEach(function (): void {
    $this->hote = User::factory()->create();
    $this->arrivant = User::factory()->create();

    $this->partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::EnCours,
    ]);
    $this->partie->members()->attach($this->hote->id, [
        'role' => CampaignRole::Hote->value, 'active' => true,
    ]);
    // L'arrivant vient d'accepter son invitation : membre, mais inactif.
    $this->partie->members()->attach($this->arrivant->id, [
        'role' => CampaignRole::Joueur->value, 'active' => false,
    ]);

    $scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);
    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
        'status' => TurnStatus::Ouvert,
        'opened_at' => now(),
    ]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        'kind' => CharacterKind::Pj,
        'status' => CharacterStatus::Vivant,
        'sheet_status' => SheetStatus::Prete,
        'name' => 'Aldric',
    ]);

    $this->fiche = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->arrivant->id,
        'kind' => CharacterKind::Pj,
        'status' => CharacterStatus::Vivant,
        'sheet_status' => SheetStatus::Prete,
        'name' => 'Brenna',
    ]);
});

it('active l arrivant quand sa fiche est validee, et le MJ recevra la consigne', function (): void {
    app(CampaignService::class)->accueillirEnCours($this->partie, $this->arrivant, $this->fiche);

    $membre = $this->partie->members()->whereKey($this->arrivant->id)->first();

    expect((bool) $membre->pivot->active)->toBeTrue()
        ->and($this->fiche->fresh()->a_introduire_depuis)->not->toBeNull()
        // Le tour ouvert l'attend desormais.
        ->and($this->tour->fresh()->participants()->whereKey($this->arrivant->id)->exists())->toBeTrue();

    // Et la table est prevenue.
    expect($this->partie->messages()->where('content', 'like', '%Brenna rejoint la compagnie%')->exists())
        ->toBeTrue();
});

it('ne refait rien pour un joueur deja actif', function (): void {
    app(CampaignService::class)->accueillirEnCours($this->partie, $this->arrivant, $this->fiche);
    $this->fiche->fresh()->update(['a_introduire_depuis' => null]);

    app(CampaignService::class)->accueillirEnCours($this->partie, $this->arrivant, $this->fiche->fresh());

    // Le marqueur n'est pas repose : l'arrivee ne se rejoue pas.
    expect($this->fiche->fresh()->a_introduire_depuis)->toBeNull()
        ->and($this->partie->messages()->where('content', 'like', '%rejoint la compagnie%')->count())
        ->toBe(1);
});

it('porte la consigne d introduction dans le prompt du tour, puis plus', function (): void {
    $this->fiche->update(['a_introduire_depuis' => now()]);

    $bloc = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant');

    expect($bloc->contenu)
        ->toContain('[NOUVEAU : ce personnage')
        ->toContain('Brenna');

    $this->fiche->update(['a_introduire_depuis' => null]);

    $bloc = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant');

    expect($bloc->contenu)->not->toContain('[NOUVEAU : ce personnage');
});
