<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\CharacterKind;
use App\Enums\CharacterStatus;
use App\Enums\MessageChannel;
use App\Mail\TableConfiee;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Invitation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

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
    Mail::fake();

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

    // Et l'heritier par courriel : il se reveille responsable d'une table,
    // de ce qu'elle depense et de sa fin.
    Mail::assertQueued(TableConfiee::class, function ($courriel) use ($joueur) {
        expect($courriel->ancienHote)->toBe('Aldric');

        return $courriel->hasTo($joueur->email);
    });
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

it('confie au MJ le personnage d un joueur qui part, sans le faire disparaitre', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);

    $personnage = Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $joueur->id,
        'name' => 'Thorra',
        'kind' => CharacterKind::Pj,
        'status' => CharacterStatus::Vivant,
    ]);

    $joueur->delete();

    $personnage = $personnage->fresh();

    // Un personnage au fond d'un gouffre ne s'evapore pas : il devient un
    // PNJ, VIVANT, que le MJ mene et fera evoluer ou sortir de l'histoire.
    expect($personnage->kind)->toBe(CharacterKind::Pnj)
        ->and($personnage->status)->toBe(CharacterStatus::Vivant)
        ->and($partie->fresh()->owner_id)->toBe($hote->id)
        ->and($partie->messages()->where('author_type', AuthorType::Systeme)
            ->where('content', 'like', '%le maître du jeu le mène%')->exists())->toBeTrue();
});

it('ne touche ni au personnage ni au fil d une partie terminee', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);
    $partie->update(['status' => CampaignStatus::Terminee]);

    $personnage = Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $joueur->id,
        'kind' => CharacterKind::Pj,
        'status' => CharacterStatus::Vivant,
    ]);

    $joueur->delete();

    // Le passe ne se reecrit pas : le personnage reste le PJ qu'il etait a
    // la fin de partie, et aucun message ne vient hanter un fil clos.
    expect($personnage->fresh()->kind)->toBe(CharacterKind::Pj)
        ->and($personnage->fresh()->status)->toBe(CharacterStatus::Vivant)
        ->and($partie->messages()->where('author_type', AuthorType::Systeme)->count())->toBe(0);
});

it('efface le nom du partant des messages systeme, et de la seulement', function (): void {
    [$partie, $hote, $joueur] = tableADeux($this);

    // Le message systeme d'une arrivee porte le nom du joueur en toutes
    // lettres ; la prose d'un autre joueur peut le porter aussi, mais
    // c'est sa parole, elle reste anonymisee sans etre reecrite.
    $systeme = Message::factory()->for($partie)->create([
        'author_type' => AuthorType::Systeme,
        'channel' => MessageChannel::Public,
        'user_id' => null,
        'content' => 'Brenna rejoint la table et prépare son personnage.',
    ]);
    $prose = Message::factory()->for($partie)->create([
        'user_id' => $hote->id,
        'channel' => MessageChannel::Public,
        'content' => 'Je fais signe à Brenna de me suivre.',
    ]);

    $joueur->delete();

    expect($systeme->fresh()->content)
        ->toBe('un joueur parti rejoint la table et prépare son personnage.')
        ->and($prose->fresh()->content)
        ->toBe('Je fais signe à Brenna de me suivre.');
});

it('supprime les invitations qui portent l adresse du compte supprime', function (): void {
    [, , $joueur] = tableADeux($this);

    $laSienne = Invitation::factory()->create(['email' => $joueur->email]);
    $uneAutre = Invitation::factory()->create(['email' => 'autre@exemple.fr']);

    $joueur->delete();

    expect(Invitation::query()->whereKey($laSienne->id)->exists())->toBeFalse()
        ->and(Invitation::query()->whereKey($uneAutre->id)->exists())->toBeTrue();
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
