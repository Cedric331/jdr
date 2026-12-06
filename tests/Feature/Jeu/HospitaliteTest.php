<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\CharacterStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;

/**
 * L'hospitalite d'une table, et le depart d'un compte (politique arbitree
 * par Cedric le 6 decembre 2026).
 *
 * Avant : la suppression du compte de l'hote emportait la table ENTIERE en
 * cascade, sans prevenir personne, et celle d'un joueur laissait un
 * personnage fantome que le MJ attendait pour toujours.
 */
function tableADeux($test): array
{
    $hote = User::factory()->create(['name' => 'Aldric']);
    $joueur = User::factory()->create(['name' => 'Brenna']);

    $partie = Campaign::factory()->create(['owner_id' => $hote->id]);
    $partie->members()->attach($hote->id, ['role' => CampaignRole::Hote->value]);
    $partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);

    return [$partie, $hote, $joueur];
}

it('laisse l hote confier la table a un autre joueur', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);

    $this->actingAs($hote)
        ->post(route('parties.hote', $partie->slug), ['user_id' => $joueur->id])
        ->assertRedirect()
        ->assertSessionHas('succes');

    $partie->refresh();

    expect($partie->owner_id)->toBe($joueur->id)
        ->and($joueur->estHoteDe($partie))->toBeTrue()
        // Confier n'est pas partir : l'ancien hote reste, en joueur.
        ->and($partie->members()->whereKey($hote->id)->first()->pivot->role)
        ->toBe(CampaignRole::Joueur->value);

    // La table est prevenue par un message systeme.
    expect($partie->messages()->where('author_type', AuthorType::Systeme)
        ->where('content', 'like', '%Brenna devient l\'hôte%')->exists())->toBeTrue();
});

it('refuse le transfert a qui n est pas l hote, ou hors de la table', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);
    $etranger = User::factory()->create();

    $this->actingAs($joueur)
        ->post(route('parties.hote', $partie->slug), ['user_id' => $joueur->id])
        ->assertForbidden();

    $this->actingAs($hote)
        ->post(route('parties.hote', $partie->slug), ['user_id' => $etranger->id])
        ->assertSessionHasErrors('user_id');
});

it('fait heriter la table a un joueur quand l hote supprime son compte', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);

    $hote->delete();

    $partie->refresh();

    expect($partie->owner_id)->toBe($joueur->id)
        ->and($joueur->estHoteDe($partie))->toBeTrue()
        ->and($partie->messages()->where('author_type', AuthorType::Systeme)
            ->where('content', 'like', '%en hérite%')->exists())->toBeTrue();
});

it('laisse partir avec le compte une table ou il n y a personne d autre', function (): void {
    $hote = User::factory()->create();
    $partie = Campaign::factory()->create(['owner_id' => $hote->id]);
    $partie->members()->attach($hote->id, ['role' => CampaignRole::Hote->value]);

    $hote->delete();

    expect(Campaign::query()->whereKey($partie->id)->exists())->toBeFalse();
});

it('fait disparaitre de l histoire le personnage d un joueur qui part', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);

    $personnage = Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $joueur->id,
        'name' => 'Thorra',
        'status' => CharacterStatus::Vivant,
    ]);

    $joueur->delete();

    expect($personnage->fresh()->status)->toBe(CharacterStatus::Disparu)
        ->and($partie->fresh()->owner_id)->toBe($hote->id)
        ->and($partie->messages()->where('author_type', AuthorType::Systeme)
            ->where('content', 'like', '%Thorra disparaît%')->exists())->toBeTrue();
});

it('ne touche ni au personnage ni au fil d une partie terminee', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);
    $partie->update(['status' => CampaignStatus::Terminee]);

    $personnage = Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $joueur->id,
        'status' => CharacterStatus::Vivant,
    ]);

    $joueur->delete();

    // Le passe ne se reecrit pas : le destin du personnage reste celui de
    // la fin de partie, et aucun message ne vient hanter un fil clos.
    expect($personnage->fresh()->status)->toBe(CharacterStatus::Vivant)
        ->and($partie->messages()->where('author_type', AuthorType::Systeme)->count())->toBe(0);
});

it('transfere aussi une partie terminee : les autres gardent leur lecture', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);
    $partie->update(['status' => CampaignStatus::Terminee]);

    $hote->delete();

    $partie->refresh();

    expect($partie->owner_id)->toBe($joueur->id)
        // Sans message : rien ne vient hanter un fil clos.
        ->and($partie->messages()->where('author_type', AuthorType::Systeme)->count())->toBe(0);
});
