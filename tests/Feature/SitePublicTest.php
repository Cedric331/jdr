<?php

declare(strict_types=1);

use App\Mail\CourrierDEssai;
use App\Models\ChronicleEntry;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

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

    $this->get(route('conditions-generales'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Legal/ConditionsGenerales')
            ->where('contact', 'bonjour@exemple.fr'));

    // Les CGV portent la grille de la boutique, depuis la MEME
    // configuration : un texte recopie divergerait un jour.
    $this->get(route('conditions-de-vente'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Legal/ConditionsDeVente')
            ->where('paliers.0.prix', 5)
            ->where('paliers.1.tours', 1050)
            ->has('recharges', 3));
});

it('affiche l editeur professionnel des que son identite est configuree', function (): void {
    // Tant que le nom est vide : l'anonymat LCEN du site non professionnel.
    $this->get(route('mentions-legales'))
        ->assertInertia(fn ($page) => $page->where('editeur.nom', null));

    // Rempli (ouverture de la boutique) : l'identite s'affiche.
    config(['jdr.editeur.nom' => 'Cédric Exemple', 'jdr.editeur.siren' => '123 456 789']);

    $this->get(route('mentions-legales'))
        ->assertInertia(fn ($page) => $page
            ->where('editeur.nom', 'Cédric Exemple')
            ->where('editeur.siren', '123 456 789'));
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

    // L'essai passe par le MEME gabarit que les courriels du jeu : il
    // verifie le transport, et montre ce que les joueurs recevront.
    Mail::assertSent(CourrierDEssai::class, fn ($mail) => $mail->hasTo('cedric@exemple.fr'));
});

/**
 * Les deux courriels que Laravel ecrit a notre place partaient en anglais
 * (« Hello! », « Reset Password ») sur une application entierement
 * francaise, et celui du mot de passe est le premier qu'un joueur public
 * recoit. Ils sont reecrits dans notre gabarit.
 */
it('ecrit en francais le courriel de mot de passe oublie', function (): void {
    $joueur = User::factory()->create(['email' => 'cedric@exemple.fr']);

    Notification::fake();

    $this->post(route('password.email'), ['email' => $joueur->email]);

    Notification::assertSentTo($joueur, ResetPassword::class, function ($notification) use ($joueur) {
        $courriel = $notification->toMail($joueur);

        expect($courriel->subject)->toContain('mot de passe')
            ->and($courriel->markdown)->toBe('mail.mot-de-passe-oublie')
            ->and($courriel->viewData['lien'])->toContain('reset-password');

        return true;
    });
});

it('ecrit en francais le courriel de verification d adresse', function (): void {
    $joueur = User::factory()->unverified()->create();

    $courriel = (new VerifyEmail)->toMail($joueur);

    expect($courriel->subject)->toContain('confirmez votre adresse')
        ->and($courriel->markdown)->toBe('mail.verifier-adresse');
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
