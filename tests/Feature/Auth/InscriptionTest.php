<?php

declare(strict_types=1);

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\Invitation;
use App\Models\User;

/**
 * L'inscription est fermee : on n'entre que par un lien.
 *
 * C'est la premiere barriere de securite du projet, et aussi un garde-fou de
 * cout : chaque compte qui entre peut declencher des appels factures.
 */
it('n expose aucune route d inscription ouverte', function (): void {
    expect(Route::has('register'))->toBeFalse();

    $this->get('/register')->assertNotFound();
});

it('affiche le formulaire au bout d une invitation valable', function (): void {
    $invitation = Invitation::factory()->create();

    $this->get(route('inscription', $invitation->token))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/Register')
            ->where('token', $invitation->token));
});

it('refuse un jeton inconnu', function (): void {
    $this->get(route('inscription', 'jeton-invente'))->assertNotFound();
});

it('refuse une invitation expiree, revoquee ou epuisee', function (string $etat): void {
    $invitation = Invitation::factory()->{$etat}()->create();

    $this->get(route('inscription', $invitation->token))->assertNotFound();
})->with(['expiree', 'revoquee', 'epuisee']);

it('cree le compte et consomme l invitation', function (): void {
    $invitation = Invitation::factory()->create();

    $this->post(route('inscription.store', $invitation->token), [
        'name' => 'Elwen',
        'email' => 'elwen@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
    ])->assertRedirect(route('parties.index'));

    $this->assertAuthenticated();

    expect(User::where('email', 'elwen@exemple.fr')->exists())->toBeTrue()
        ->and($invitation->fresh()->uses)->toBe(1);
});

it('fait entrer directement dans la partie quand l invitation en porte une', function (): void {
    // Une invitation se joue pendant la mise en place : une partie lancee
    // ne se rejoint plus, meme avec un lien valable.
    $partie = Campaign::factory()->create(['status' => CampaignStatus::Brouillon]);
    $invitation = Invitation::factory()->create(['campaign_id' => $partie->id]);

    $this->post(route('inscription.store', $invitation->token), [
        'name' => 'Durbak',
        'email' => 'durbak@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
    ])->assertRedirect(route('parties.show', $partie));

    $joueur = User::where('email', 'durbak@exemple.fr')->first();

    expect($partie->members()->whereKey($joueur->id)->exists())->toBeTrue();
});

it('reserve une invitation nominative a la personne visee', function (): void {
    $invitation = Invitation::factory()->create(['email' => 'elwen@exemple.fr']);

    $this->post(route('inscription.store', $invitation->token), [
        'name' => 'Quelqu un d autre',
        'email' => 'autre@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
    expect($invitation->fresh()->uses)->toBe(0);
});

it('fait rejoindre un joueur deja inscrit sans repasser par l inscription', function (): void {
    // Une invitation se joue pendant la mise en place : une partie lancee
    // ne se rejoint plus, meme avec un lien valable.
    $partie = Campaign::factory()->create(['status' => CampaignStatus::Brouillon]);
    $invitation = Invitation::factory()->create(['campaign_id' => $partie->id]);
    $joueur = User::factory()->create();

    $this->actingAs($joueur)
        ->get(route('invitations.rejoindre', $invitation->token))
        ->assertRedirect(route('parties.show', $partie));

    expect($partie->members()->whereKey($joueur->id)->exists())->toBeTrue();
});

it('envoie un visiteur non connecte vers le formulaire d inscription', function (): void {
    $invitation = Invitation::factory()->create();

    $this->get(route('invitations.rejoindre', $invitation->token))
        ->assertRedirect(route('inscription', $invitation->token));
});

it('ne compte pas deux fois un joueur qui reclique sur le lien', function (): void {
    // Une invitation se joue pendant la mise en place : une partie lancee
    // ne se rejoint plus, meme avec un lien valable.
    $partie = Campaign::factory()->create(['status' => CampaignStatus::Brouillon]);
    $invitation = Invitation::factory()->create([
        'campaign_id' => $partie->id,
        'max_uses' => 5,
    ]);
    $joueur = User::factory()->create();

    $this->actingAs($joueur)->get(route('invitations.rejoindre', $invitation->token));
    $this->actingAs($joueur)->get(route('invitations.rejoindre', $invitation->token));

    expect($partie->members()->count())->toBe(1)
        ->and($invitation->fresh()->uses)->toBe(1);
});
