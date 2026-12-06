<?php

declare(strict_types=1);

use App\Models\ChronicleEntry;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Les obligations d'un site devenu public (6 decembre 2026) : des pages
 * legales qui disent qui edite et ce que deviennent les donnees, un
 * transport de courrier verifiable d'un geste, la Chronique lisible en
 * entier, et les reglages de lecture qui suivent le compte.
 */
it('sert les pages legales a tout le monde, avec l adresse de contact', function (): void {
    config(['jdr.contact' => 'bonjour@exemple.fr']);

    $this->get(route('mentions-legales'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Legal/MentionsLegales')
            ->where('contact', 'bonjour@exemple.fr'));

    $this->get(route('confidentialite'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Legal/Confidentialite'));
});

it('refuse d essayer le courrier quand le transport n envoie rien', function (): void {
    // Le piege constate en production : MAIL_MAILER=log annonce des liens
    // envoyes que personne ne recoit. La commande doit le DIRE.
    config(['mail.default' => 'log']);

    $this->artisan('jdr:courrier-essai', ['adresse' => 'cedric@exemple.fr'])
        ->expectsOutputToContain('rien ne partira')
        ->assertFailed();
});

it('envoie l essai de courrier par le transport configure', function (): void {
    Mail::fake();
    config(['mail.default' => 'smtp']);

    $this->artisan('jdr:courrier-essai', ['adresse' => 'cedric@exemple.fr'])
        ->assertSuccessful();
});

it('reserve la Chronique entiere aux joueurs connectes', function (): void {
    $this->get(route('chronique.index'))->assertRedirect(route('login'));
});

it('liste la Chronique publiee, et elle seule, filtrable par jeu', function (): void {
    ChronicleEntry::factory()->publiee()->create(['name' => 'Elwen', 'systeme' => 'terre-du-milieu']);
    ChronicleEntry::factory()->publiee()->create(['name' => 'Baldur', 'systeme' => 'dnd5e']);
    ChronicleEntry::factory()->create(['name' => 'Brouillon-Invisible']);

    $this->actingAs(User::factory()->create());

    $this->get(route('chronique.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Chronique/Index')
            ->has('entrees.data', 2));

    $this->get(route('chronique.index', ['jeu' => 'dnd5e']))
        ->assertInertia(fn ($page) => $page
            ->has('entrees.data', 1)
            ->where('entrees.data.0.nom', 'Baldur'));

    // Un jeu inconnu ne filtre pas : on montre tout plutot qu'une page
    // vide inexplicable.
    $this->get(route('chronique.index', ['jeu' => 'nimporte-quoi']))
        ->assertInertia(fn ($page) => $page->has('entrees.data', 2));
});

it('garde au compte les reglages de lecture, en filtrant les cles', function (): void {
    $joueur = User::factory()->create();

    $this->actingAs($joueur)
        ->patchJson(route('profile.lecture'), [
            'reglages' => [
                'jdr.theme' => 'sombre',
                'jdr.lecture.taille' => '19',
                'cle.inconnue' => 'ignoree',
                'jdr.lecture.policeRecit' => ['pas' => 'un scalaire'],
            ],
        ])
        ->assertNoContent();

    expect($joueur->fresh()->reglages_lecture)->toBe([
        'jdr.theme' => 'sombre',
        'jdr.lecture.taille' => '19',
    ]);
});

it('ne garde aucun reglage pour un visiteur', function (): void {
    $this->patchJson(route('profile.lecture'), [
        'reglages' => ['jdr.theme' => 'sombre'],
    ])->assertUnauthorized();
});
