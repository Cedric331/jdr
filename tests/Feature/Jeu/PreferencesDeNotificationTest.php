<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Mail\JoueurARejoint;
use App\Mail\PartieEnCorbeille;
use App\Mail\TableConfiee;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Invitations\InvitationService;
use App\Services\Jeu\HospitaliteService;
use App\Services\Jeu\PreferencesDeNotification;
use Illuminate\Support\Facades\Mail;

/**
 * Chacun choisit les courriels qu'il recoit (7 decembre 2026).
 *
 * Deux etages, comme les images et la voix : le COMPTE donne la regle
 * generale, la TABLE l'affine, et il suffit qu'un seul dise non. Rien
 * n'est a regler pour etre prevenu : l'absence de choix vaut oui.
 */
beforeEach(function (): void {
    $this->preferences = app(PreferencesDeNotification::class);

    $this->joueur = User::factory()->create();
    $this->partie = Campaign::factory()->create(['owner_id' => $this->joueur->id]);
    $this->partie->members()->attach($this->joueur->id, [
        'role' => CampaignRole::Hote->value,
    ]);
});

it('accepte tout tant que personne n a rien reglé', function (): void {
    expect($this->preferences->pourLeCompte($this->joueur))
        ->toBe(['lancement' => true, 'relance' => true, 'fin' => true, 'table' => true]);

    expect($this->preferences->pourLaPartie($this->joueur, $this->partie))
        ->toBe(['lancement' => true, 'relance' => true, 'fin' => true, 'table' => true]);

    foreach (array_keys(PreferencesDeNotification::FAMILLES) as $famille) {
        expect($this->preferences->veut($this->joueur, $famille, $this->partie))
            ->toBeTrue();
    }
});

it('laisse le compte couper une famille pour toutes ses tables', function (): void {
    $this->preferences->enregistrerPourLeCompte($this->joueur, ['relance' => false]);

    $autre = Campaign::factory()->create();
    $autre->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    expect($this->preferences->veut($this->joueur->fresh(), 'relance', $this->partie))
        ->toBeFalse()
        ->and($this->preferences->veut($this->joueur->fresh(), 'relance', $autre))
        ->toBeFalse()
        // Les autres familles ne bougent pas : couper n'est pas tout couper.
        ->and($this->preferences->veut($this->joueur->fresh(), 'fin', $this->partie))
        ->toBeTrue();
});

it('laisse une table couper sans toucher aux autres', function (): void {
    $autre = Campaign::factory()->create();
    $autre->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->preferences->enregistrerPourLaPartie($this->joueur, $this->partie, [
        'lancement' => false,
    ]);

    expect($this->preferences->veut($this->joueur, 'lancement', $this->partie))
        ->toBeFalse()
        ->and($this->preferences->veut($this->joueur, 'lancement', $autre))
        ->toBeTrue();
});

/**
 * Le reglage d'une table ne peut pas RALLUMER ce que le compte a eteint :
 * sinon l'ecran du compte promettrait ce que le registre defait.
 */
it('ne laisse pas une table rallumer ce que le compte a coupe', function (): void {
    $this->preferences->enregistrerPourLeCompte($this->joueur, ['fin' => false]);
    $this->preferences->enregistrerPourLaPartie($this->joueur, $this->partie, ['fin' => true]);

    expect($this->preferences->veut($this->joueur->fresh(), 'fin', $this->partie))
        ->toBeFalse();
});

it('enregistre les choix du compte par sa route, et rien d autre', function (): void {
    $this->actingAs($this->joueur)
        ->patchJson(route('profile.notifications'), [
            'notifications' => ['relance' => false, 'inconnue' => true],
        ])
        ->assertNoContent();

    // `toEqual` et non `toBe` : MySQL reordonne les cles d'une colonne
    // JSON, et l'ordre n'a aucun sens ici.
    expect($this->joueur->fresh()->notifications)
        ->toEqual(['lancement' => true, 'relance' => false, 'fin' => true, 'table' => true]);
});

it('enregistre les choix d une table, pour celui qui demande seulement', function (): void {
    $voisin = User::factory()->create();
    $this->partie->members()->attach($voisin->id, ['role' => CampaignRole::Joueur->value]);

    $this->actingAs($voisin)
        ->patchJson(route('parties.notifications', $this->partie->slug), [
            'notifications' => ['table' => false],
        ])
        ->assertNoContent();

    // Le voisin a coupe POUR LUI : l'hote ne bouge pas.
    expect($this->preferences->veut($voisin, 'table', $this->partie))->toBeFalse()
        ->and($this->preferences->veut($this->joueur, 'table', $this->partie))->toBeTrue();
});

it('refuse de regler les notifications d une table ou l on n est pas', function (): void {
    $etranger = User::factory()->create();

    $this->actingAs($etranger)
        ->patchJson(route('parties.notifications', $this->partie->slug), [
            'notifications' => ['table' => false],
        ])
        ->assertForbidden();
});

/**
 * Le reglage ne vaut que s'il arrete vraiment un courriel : on le
 * verifie sur deux chemins d'envoi, pas sur l'intention.
 */
it('n envoie pas le courriel d une famille coupee', function (): void {
    Mail::fake();

    $this->preferences->enregistrerPourLaPartie($this->joueur, $this->partie, [
        'table' => false,
    ]);

    // Une arrivee a la table : l'hote a coupe, rien ne part.
    $invitations = app(InvitationService::class);
    $invitation = $invitations->pourUnePartie($this->partie, $this->joueur);
    $invitations->accepter($invitation->fresh(), User::factory()->create());

    Mail::assertNotQueued(JoueurARejoint::class);

    // L'hospitalite confiee releve de la meme famille.
    $heritier = User::factory()->create();
    $this->partie->members()->attach($heritier->id, ['role' => CampaignRole::Joueur->value]);

    $this->preferences->enregistrerPourLaPartie($heritier, $this->partie, ['table' => false]);

    app(HospitaliteService::class)->transferer($this->partie, $heritier, $this->joueur);

    Mail::assertNotQueued(TableConfiee::class);
});

/**
 * Ce qui ne se coupe pas : l'avertissement avant une perte de donnees.
 * C'est le seul delai pour emporter ses donnees, et la page de
 * confidentialite le promet.
 */
it('envoie la corbeille meme a qui a tout coupe', function (): void {
    Mail::fake();

    $joueur = User::factory()->create();
    $this->partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->preferences->enregistrerPourLeCompte($joueur, [
        'lancement' => false, 'relance' => false, 'fin' => false, 'table' => false,
    ]);

    $this->actingAs($this->joueur)
        ->delete(route('parties.destroy', $this->partie->slug));

    Mail::assertQueued(
        PartieEnCorbeille::class,
        fn ($courriel) => $courriel->hasTo($joueur->email),
    );
});
