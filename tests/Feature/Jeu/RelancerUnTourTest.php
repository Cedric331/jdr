<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\TurnStatus;
use App\Jobs\ResoudreTourJob;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Jeu\TurnService;
use Illuminate\Support\Facades\Queue;

/**
 * Un tour en echec doit rester rattrapable.
 *
 * Il l'etait en theorie : l'hote pouvait relancer. Mais `tourCourant()`
 * excluait l'etat `echoue`, donc la salle n'affichait plus aucun tour, et
 * l'hote n'avait ni bandeau ni bouton. On lui demandait un geste qu'on ne
 * lui donnait pas.
 */
beforeEach(function (): void {
    Queue::fake();

    $this->hote = User::factory()->create();
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->tour = app(TurnService::class)->ouvrir($this->partie);
    $this->tour->forceFill(['status' => TurnStatus::Echoue])->save();
});

it('garde un tour en echec comme tour courant', function (): void {
    expect($this->partie->fresh()->tourCourant()?->id)->toBe($this->tour->id);
});

it('montre l echec dans la salle, a l hote comme aux joueurs', function (): void {
    $this->actingAs($this->hote)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('tour.statut', 'echoue'));
});

it('laisse l hote relancer la resolution', function (): void {
    $this->actingAs($this->hote)
        ->post(route('parties.tour.relancer', $this->partie))
        ->assertRedirect()
        ->assertSessionHas('succes');

    expect($this->tour->fresh()->status)->toBe(TurnStatus::Ouvert)
        ->and($this->tour->fresh()->lock_token)->toBeNull();

    Queue::assertPushed(ResoudreTourJob::class);
});

it('conserve les actions des joueurs en relancant', function (): void {
    // Seule la reponse du MJ avait manque : on ne demande a personne de
    // reecrire ce qu'il avait deja ecrit.
    $avant = $this->tour->messages()->count();

    $this->actingAs($this->hote)->post(route('parties.tour.relancer', $this->partie));

    expect($this->tour->fresh()->messages()->count())->toBe($avant);
});

it('refuse la relance a un joueur qui n est pas l hote', function (): void {
    $this->actingAs($this->joueur)
        ->post(route('parties.tour.relancer', $this->partie))
        ->assertForbidden();

    Queue::assertNotPushed(ResoudreTourJob::class);
});

it('ne relance pas un tour qui n a pas echoue', function (): void {
    $this->tour->forceFill(['status' => TurnStatus::Ouvert])->save();

    $this->actingAs($this->hote)
        ->post(route('parties.tour.relancer', $this->partie))
        ->assertSessionHas('erreur');

    Queue::assertNotPushed(ResoudreTourJob::class);
});
