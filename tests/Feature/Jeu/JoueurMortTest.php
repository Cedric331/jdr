<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CharacterStatus;
use App\Enums\TurnParticipationStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Message;
use App\Models\User;
use App\Services\Jeu\TurnService;

/**
 * Le joueur mort reste a la table, mais son personnage ne joue plus.
 *
 * La partie continue avec les survivants, a deux joueurs comme a cinq : on
 * n'attend plus rien du mort, il lit tout, et le hors-jeu lui reste ouvert.
 * Ce qui lui est ferme, c'est la fiction : une action publiee au nom d'un
 * personnage mort partirait au MJ comme si de rien n'etait.
 */
beforeEach(function (): void {
    $this->hote = User::factory()->create(['name' => 'Cedric']);
    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->pjHote = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        'name' => 'Baldor',
    ]);

    $this->pjJoueur = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);
});

it('n attend plus un joueur dont le personnage est mort', function (): void {
    $this->pjJoueur->forceFill(['status' => CharacterStatus::Mort])->save();

    $tour = app(TurnService::class)->ouvrir($this->partie);

    expect($tour->participants()->pluck('users.id')->all())->toBe([$this->hote->id]);
});

it('n attend plus un joueur dont le personnage est perdu dans l Ombre', function (): void {
    $this->pjJoueur->forceFill(['status' => CharacterStatus::Perdu])->save();

    $tour = app(TurnService::class)->ouvrir($this->partie);

    expect($tour->participants()->pluck('users.id')->all())->toBe([$this->hote->id]);
});

it('retire le mort d un tour deja ouvert a la synchronisation', function (): void {
    $tour = app(TurnService::class)->ouvrir($this->partie);

    expect($tour->participants()->count())->toBe(2);

    $this->pjJoueur->forceFill(['status' => CharacterStatus::Mort])->save();

    app(TurnService::class)->synchroniserParticipants($tour);

    expect($tour->participants()->pluck('users.id')->all())->toBe([$this->hote->id]);
});

it('ne laisse pas un mort se reinscrire au tour en validant', function (): void {
    $tour = app(TurnService::class)->ouvrir($this->partie);
    $this->pjJoueur->forceFill(['status' => CharacterStatus::Mort])->save();
    app(TurnService::class)->synchroniserParticipants($tour);

    app(TurnService::class)->marquer($tour, $this->joueur, TurnParticipationStatus::Valide);

    expect($tour->participants()->pluck('users.id')->all())->toBe([$this->hote->id]);
});

it('ferme la fiction au joueur dont le personnage est mort', function (): void {
    $this->pjJoueur->forceFill(['status' => CharacterStatus::Mort])->save();
    app(TurnService::class)->ouvrir($this->partie);

    $this->actingAs($this->joueur)
        ->post(route('parties.messages.store', $this->partie), [
            'contenu' => 'Je me releve et je frappe.',
            'canal' => 'public',
        ])
        ->assertForbidden();

    expect(Message::count())->toBe(0);
});

it('laisse le hors-jeu ouvert au joueur dont le personnage est mort', function (): void {
    $this->pjJoueur->forceFill(['status' => CharacterStatus::Mort])->save();

    $this->actingAs($this->joueur)
        ->post(route('parties.messages.store', $this->partie), [
            'contenu' => 'Bien joue, je vous regarde finir.',
            'canal' => 'hors_jeu',
        ])
        ->assertRedirect();

    expect(Message::count())->toBe(1);
});

it('laisse jouer normalement un personnage vivant', function (): void {
    app(TurnService::class)->ouvrir($this->partie);

    $this->actingAs($this->joueur)
        ->post(route('parties.messages.store', $this->partie), [
            'contenu' => 'Je pousse la porte.',
            'canal' => 'public',
        ])
        ->assertRedirect();

    expect(Message::count())->toBe(1);
});
