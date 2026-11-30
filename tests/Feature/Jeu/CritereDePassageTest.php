<?php

declare(strict_types=1);

use App\Events\MessagePosted;
use App\Events\PlayerReady;
use App\Models\Campaign;
use App\Models\Invitation;
use App\Jobs\ResoudreTourJob;
use App\Models\Ruleset;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;

/**
 * Critere de passage de la phase 1 :
 * « deux joueurs echangent en direct dans une partie ».
 *
 * Ce test parcourt le chemin complet, de la creation de la partie a
 * l'echange, en passant par l'invitation. Il ne touche jamais a l'API :
 * la phase 1 n'en a pas besoin.
 */
it('fait jouer deux joueurs ensemble, de l invitation a l echange', function (): void {
    Event::fake([MessagePosted::class, PlayerReady::class]);

    // La phase 2 branche la resolution au bout du tour. Ce test couvre le
    // critere de la phase 1 : on verifie que la resolution est DECLENCHEE,
    // sans la jouer — elle a ses propres tests.
    Bus::fake([ResoudreTourJob::class]);

    Ruleset::factory()->create();

    // 1. L'hote cree sa partie.
    $hote = User::factory()->create(['name' => 'Cedric']);

    $this->actingAs($hote)->post(route('parties.store'), [
        'title' => 'Les Ombres de Bree',
        'world_prompt' => 'Troisieme Age, ton sombre.',
    ]);

    $partie = Campaign::firstWhere('title', 'Les Ombres de Bree');

    expect($partie->tourCourant())->not->toBeNull()
        ->and($partie->tourCourant()->participants()->count())->toBe(1);

    // 2. Il fabrique un lien d'invitation.
    $this->actingAs($hote)->post(route('parties.invitations.store', $partie));

    $invitation = Invitation::where('campaign_id', $partie->id)->firstOrFail();

    // 3. Un second joueur s'inscrit par ce lien et entre dans la partie.
    //    Il est sur sa propre machine : la session de l'hote n'est pas la
    //    sienne, sans quoi le middleware `guest` le renverrait.
    auth()->logout();

    $this->post(route('inscription.store', $invitation->token), [
        'name' => 'Elwen',
        'email' => 'elwen@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
    ])->assertRedirect(route('parties.show', $partie));

    $joueur = User::firstWhere('email', 'elwen@exemple.fr');

    // Arrive en cours de tour, il figure bien parmi les joueurs attendus :
    // sans cela le tour se resoudrait sans lui.
    expect($partie->members()->count())->toBe(2)
        ->and($partie->tourCourant()->participants()->count())->toBe(2);

    // 4. Les deux joueurs echangent sur les trois canaux.
    $this->actingAs($hote)->post(route('parties.messages.store', $partie), [
        'contenu' => 'Je pousse la porte du Poney Fringant.',
        'canal' => 'public',
    ]);

    $this->actingAs($joueur)->post(route('parties.messages.store', $partie), [
        'contenu' => 'Je reste en arriere et surveille la salle.',
        'canal' => 'public',
    ]);

    $this->actingAs($joueur)->post(route('parties.messages.store', $partie), [
        'contenu' => 'Je glisse la main vers la bourse du marchand.',
        'canal' => 'prive_mj',
    ]);

    $this->actingAs($hote)->post(route('parties.messages.store', $partie), [
        'contenu' => 'On fait une pause dans dix minutes ?',
        'canal' => 'hors_jeu',
    ]);

    // 5. Chacun voit ce qu'il doit voir, et rien de plus.
    $this->actingAs($hote)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page
            // Les deux publics et son propre hors-jeu : le prive du second
            // joueur ne lui est pas montre.
            ->has('messages', 3)
            ->where('partie.estHote', true));

    $this->actingAs($joueur)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page
            // Les deux publics, le hors-jeu, et son propre message prive.
            ->has('messages', 4)
            ->where('partie.estHote', false));

    // 6. Les deux valident : le tour est pret a etre resolu.
    $this->actingAs($hote)->post(route('parties.tour.valider', $partie));

    expect($partie->tourCourant()->tousOntRepondu())->toBeFalse();

    $this->actingAs($joueur)->post(route('parties.tour.valider', $partie));

    expect($partie->tourCourant()->fresh()->tousOntRepondu())->toBeTrue()
        ->and($partie->tourCourant()->fresh()->doitEtreResolu())->toBeTrue();

    // 7. Tout est bien parti en direct.
    Event::assertDispatchedTimes(MessagePosted::class, 3); // le prive a son propre canal
    Event::assertDispatchedTimes(PlayerReady::class, 2);

    // 8. Le tour part en resolution, et rien n'a encore ete facture.
    Bus::assertDispatched(ResoudreTourJob::class);

    expect($partie->aiCalls()->count())->toBe(0);
});
