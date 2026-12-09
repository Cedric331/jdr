<?php

declare(strict_types=1);

use App\Enums\CampaignStatus;
use App\Mail\BienvenueAuSeuil;
use App\Models\AppSetting;
use App\Models\Campaign;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/**
 * L'inscription a deux portes : la publique, gouvernee par un interrupteur
 * d'administration, et l'invitation, qui garde ses privileges.
 *
 * La porte publique fermee doit redevenir le site d'avant : on n'entre que
 * par un lien, et la route repond 404 comme si elle n'avait jamais existe.
 * C'est un garde-fou de cout autant que de securite : chaque compte qui
 * entre peut declencher des appels factures.
 */

/** Referme la porte publique, comme le ferait la bascule Filament. */
function fermerLInscriptionPublique(): void
{
    AppSetting::query()
        ->where('cle', 'inscription_publique')
        ->first()
        ->update(['actif' => false]);
}

it('n expose aucune route register a la Laravel', function (): void {
    expect(Route::has('register'))->toBeFalse();

    $this->get('/register')->assertNotFound();
});

it('ouvre le formulaire public quand l interrupteur est leve', function (): void {
    $this->get(route('inscription.ouverte'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Auth/Register')
            // Pas de jeton : le formulaire sait qu'il sert la porte
            // publique, et ne montre aucun bandeau d'invitation.
            ->missing('token'));
});

it('fait disparaitre le formulaire public quand l interrupteur est coupe', function (): void {
    fermerLInscriptionPublique();

    $this->get(route('inscription.ouverte'))->assertNotFound();
});

it('cree un compte par la porte publique, sans partie a rejoindre', function (): void {
    Mail::fake();
    Notification::fake();

    $this->post(route('inscription.ouverte.store'), [
        'name' => 'Baldric',
        'email' => 'baldric@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
        'cgu' => true,
        'age_minimum' => true,
    ])->assertRedirect(route('parties.index'));

    $this->assertAuthenticated();

    $compte = User::where('email', 'baldric@exemple.fr')->first();

    // Plus de verification d'office par cette porte (9 decembre 2026) :
    // personne n'a prouve que l'adresse existe, le lien de confirmation
    // part tout de suite, et le compte joue sans attendre. Les deux
    // acceptations du formulaire sont datees : c'est la preuve.
    expect($compte)->not->toBeNull()
        ->and($compte->email_verified_at)->toBeNull()
        ->and($compte->cgu_acceptees_at)->not->toBeNull()
        ->and($compte->age_minimum_declare_at)->not->toBeNull()
        ->and($compte->campaigns()->count())->toBe(0);

    Notification::assertSentTo($compte, VerifyEmail::class);

    // Celui qui arrive de lui-meme n'a recu aucun courriel : le mot de
    // bienvenue est le premier, et il dit par ou commencer.
    Mail::assertQueued(BienvenueAuSeuil::class, function ($courriel) use ($compte) {
        expect($courriel->prenom)->toBe('Baldric');

        return $courriel->hasTo($compte->email);
    });
});

it('verifie d office quand le transport de courrier n envoie rien', function (): void {
    // Le cas de la production du 9 decembre 2026 : MAIL_MAILER=log. Un
    // compte non verifie avec un lien qui n'arrive jamais serait un compte
    // coince, et le message d'accueil un mensonge.
    config(['mail.default' => 'log']);
    Notification::fake();

    $this->post(route('inscription.ouverte.store'), [
        'name' => 'Baldric',
        'email' => 'baldric@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
        'cgu' => true,
        'age_minimum' => true,
    ]);

    expect(User::firstWhere('email', 'baldric@exemple.fr')->email_verified_at)
        ->not->toBeNull();

    Notification::assertNothingSent();
});

it('refuse un compte sans acceptation des conditions ou sans l age minimum', function (): void {
    $this->post(route('inscription.ouverte.store'), [
        'name' => 'Baldric',
        'email' => 'baldric@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
    ])->assertSessionHasErrors(['cgu', 'age_minimum']);

    $this->assertGuest();
    expect(User::where('email', 'baldric@exemple.fr')->exists())->toBeFalse();
});

/**
 * L'invite, lui, vient de recevoir son invitation : deux courriels en
 * trente secondes seraient du bruit.
 */
it('n envoie pas le mot de bienvenue a qui entre par une invitation', function (): void {
    Mail::fake();

    $invitation = Invitation::factory()->create(['email' => null]);

    $this->post(route('inscription.store', $invitation->token), [
        'name' => 'Berwen',
        'email' => 'berwen@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
        'cgu' => true,
        'age_minimum' => true,
    ]);

    $this->assertAuthenticated();

    Mail::assertNothingQueued();

    // L'invitation garde son privilege : le lien est arrive a cette
    // adresse, elle est donc prouvee, aucun courriel de verification.
    expect(User::firstWhere('email', 'berwen@exemple.fr')->email_verified_at)
        ->not->toBeNull();
});

it('refuse la soumission publique quand l interrupteur est coupe', function (): void {
    fermerLInscriptionPublique();

    $this->post(route('inscription.ouverte.store'), [
        'name' => 'Baldric',
        'email' => 'baldric@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
        'cgu' => true,
        'age_minimum' => true,
    ])->assertNotFound();

    $this->assertGuest();
    expect(User::where('email', 'baldric@exemple.fr')->exists())->toBeFalse();
});

it('borne le debit de la porte publique', function (): void {
    // L'invitation faisait office de barriere ; la porte publique a la
    // sienne, sans quoi un script remplirait la table des comptes.
    foreach (range(1, 6) as $i) {
        $this->post(route('inscription.ouverte.store'), [
            'name' => "Essai {$i}",
            'email' => "essai-{$i}@exemple.fr",
            'password' => 'motdepasse-solide',
            'password_confirmation' => 'motdepasse-solide',
            'cgu' => true,
            'age_minimum' => true,
        ]);

        // Chaque inscription reussie connecte : on ressort pour que la
        // tentative suivante reste celle d'un visiteur.
        auth()->logout();
    }

    $this->post(route('inscription.ouverte.store'), [
        'name' => 'Un de trop',
        'email' => 'un-de-trop@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
        'cgu' => true,
        'age_minimum' => true,
    ])->assertTooManyRequests();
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
        'cgu' => true,
        'age_minimum' => true,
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
        'cgu' => true,
        'age_minimum' => true,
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
        'cgu' => true,
        'age_minimum' => true,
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
