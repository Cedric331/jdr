<?php

declare(strict_types=1);

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/**
 * Ouvrir un compte depuis l'administration.
 *
 * L'inscription publique est fermee : on n'entre que par un lien
 * d'invitation, fabrique depuis une partie. Il restait donc un trou :
 * impossible de donner acces au site a quelqu'un qui n'est invite nulle
 * part, alors que c'est exactement ce qu'il faut pour le laisser creer SA
 * propre partie.
 */
beforeEach(function (): void {
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);
});

it('ouvre un compte utilisable immediatement', function (): void {
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Elwen',
            'email' => 'elwen@exemple.fr',
            'password' => 'une-phrase-de-passe-longue',
            'is_admin' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $elwen = User::firstWhere('email', 'elwen@exemple.fr');

    // `email_verified_at` n'est pas remplissable : un `create()` ordinaire
    // l'aurait laisse tomber en silence, et le compte serait ne sans
    // pouvoir se connecter.
    expect($elwen)->not->toBeNull()
        ->and($elwen->email_verified_at)->not->toBeNull()
        ->and($elwen->is_admin)->toBeFalse()
        ->and(Hash::check('une-phrase-de-passe-longue', $elwen->password))->toBeTrue();
});

it('accorde vraiment les droits quand on coche administrateur', function (): void {
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Second',
            'email' => 'second@exemple.fr',
            'password' => 'une-phrase-de-passe-longue',
            'is_admin' => true,
        ])
        ->call('create');

    // Meme piege : `is_admin` n'est pas remplissable, et un compte
    // d'administration ne doit pas naitre sans ses droits.
    expect(User::firstWhere('email', 'second@exemple.fr')->is_admin)->toBeTrue();
});

it('ne touche pas au mot de passe quand le champ est laisse vide', function (): void {
    $joueur = User::factory()->create(['password' => 'ancien-mot-de-passe']);
    $empreinte = $joueur->password;

    Livewire::test(EditUser::class, ['record' => $joueur->getRouteKey()])
        ->fillForm(['name' => 'Nom corrigé', 'password' => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    // Ouvrir une fiche pour corriger un nom ne doit pas enfermer dehors
    // celui dont on corrige le nom.
    expect($joueur->fresh()->name)->toBe('Nom corrigé')
        ->and($joueur->fresh()->password)->toBe($empreinte);
});

it('ne laisse pas un administrateur se retirer ses propres droits', function (): void {
    Livewire::test(EditUser::class, ['record' => $this->admin->getRouteKey()])
        ->fillForm(['is_admin' => false])
        ->call('save');

    // Il faudrait un autre administrateur pour les lui rendre, et il n'y en
    // a peut-etre aucun.
    expect($this->admin->fresh()->is_admin)->toBeTrue();
});

it('ferme la porte a qui n est pas administrateur', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => false]))
        ->get('/admin/users')
        ->assertForbidden();
});
