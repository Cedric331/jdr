<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * L'inscription est fermee : sans ce chemin, une installation neuve n'a
 * aucune porte d'entree et personne ne peut fabriquer d'invitation.
 */
it('cree un administrateur verifie', function () {
    $this->artisan('jdr:creer-admin', [
        '--nom' => 'Cedric',
        '--email' => 'cedric@exemple.fr',
        '--mot-de-passe' => 'un-mot-de-passe-long',
    ])->assertSuccessful();

    $compte = User::where('email', 'cedric@exemple.fr')->firstOrFail();

    expect($compte->is_admin)->toBeTrue()
        ->and($compte->email_verified_at)->not->toBeNull();
});

it('ne garde jamais le mot de passe en clair', function () {
    $this->artisan('jdr:creer-admin', [
        '--nom' => 'Cedric',
        '--email' => 'cedric@exemple.fr',
        '--mot-de-passe' => 'un-mot-de-passe-long',
    ])->assertSuccessful();

    $compte = User::where('email', 'cedric@exemple.fr')->firstOrFail();

    expect($compte->password)->not->toBe('un-mot-de-passe-long')
        ->and(Hash::check('un-mot-de-passe-long', $compte->password))->toBeTrue();
});

it('refuse un mot de passe trop court', function () {
    $this->artisan('jdr:creer-admin', [
        '--nom' => 'Cedric',
        '--email' => 'cedric@exemple.fr',
        '--mot-de-passe' => 'court',
    ])->assertFailed();

    expect(User::where('email', 'cedric@exemple.fr')->exists())->toBeFalse();
});

it('refuse une adresse qui n en est pas une', function () {
    $this->artisan('jdr:creer-admin', [
        '--nom' => 'Cedric',
        '--email' => 'pas-une-adresse',
        '--mot-de-passe' => 'un-mot-de-passe-long',
    ])->assertFailed();

    expect(User::count())->toBe(0);
});

it('promeut un compte existant au lieu de le dupliquer', function () {
    $joueur = User::factory()->create(['email' => 'cedric@exemple.fr', 'is_admin' => false]);

    $this->artisan('jdr:creer-admin', ['--email' => 'cedric@exemple.fr'])
        ->expectsConfirmation('Le compte cedric@exemple.fr existe deja. Le passer administrateur ?', 'yes')
        ->assertSuccessful();

    expect($joueur->fresh()->is_admin)->toBeTrue()
        ->and(User::where('email', 'cedric@exemple.fr')->count())->toBe(1);
});

it('ne touche a rien si on refuse la promotion', function () {
    $joueur = User::factory()->create(['email' => 'cedric@exemple.fr', 'is_admin' => false]);

    $this->artisan('jdr:creer-admin', ['--email' => 'cedric@exemple.fr'])
        ->expectsConfirmation('Le compte cedric@exemple.fr existe deja. Le passer administrateur ?', 'no')
        ->assertFailed();

    expect($joueur->fresh()->is_admin)->toBeFalse();
});
