<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Jobs\RecapSeanceJob;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/**
 * La pause et la reprise suivent le statut de la partie.
 *
 * Sans ces gardes, une partie en brouillon mise en pause devenait
 * definitivement injouable (« lancer » exige le brouillon, « reprendre »
 * l'aurait mise en cours sans scene ni tour), et une partie terminee
 * ressuscitait apres son epilogue.
 */
beforeEach(function (): void {
    Queue::fake();

    $this->hote = User::factory()->create();
    $this->joueur = User::factory()->create();
    $this->admin = User::factory()->create(['is_admin' => true]);

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
});

it('met en pause une partie en cours, et seulement elle', function (): void {
    $this->actingAs($this->hote)
        ->post(route('parties.pause', $this->partie))
        ->assertRedirect();

    expect($this->partie->fresh()->status)->toBe(CampaignStatus::EnPause);
    Queue::assertPushed(RecapSeanceJob::class);
});

it('refuse de mettre en pause une partie en brouillon', function (): void {
    $this->partie->forceFill(['status' => CampaignStatus::Brouillon])->save();

    $this->actingAs($this->hote)
        ->post(route('parties.pause', $this->partie))
        ->assertForbidden();

    expect($this->partie->fresh()->status)->toBe(CampaignStatus::Brouillon);
    Queue::assertNotPushed(RecapSeanceJob::class);
});

it('refuse de reprendre une partie terminee', function (): void {
    // Reprendre une partie apres son epilogue la remettait « en cours »
    // sans tour ouvert, et « terminer » repayait un second epilogue.
    $this->partie->forceFill(['status' => CampaignStatus::Terminee])->save();

    $this->actingAs($this->hote)
        ->post(route('parties.reprendre', $this->partie))
        ->assertForbidden();

    expect($this->partie->fresh()->status)->toBe(CampaignStatus::Terminee);
});

it('reprend une partie en pause', function (): void {
    $this->partie->forceFill(['status' => CampaignStatus::EnPause])->save();

    $this->actingAs($this->hote)
        ->post(route('parties.reprendre', $this->partie))
        ->assertRedirect();

    expect($this->partie->fresh()->status)->toBe(CampaignStatus::EnCours);
});

it('reserve la pause a l hote, meme face a un joueur', function (): void {
    $this->actingAs($this->joueur)
        ->post(route('parties.pause', $this->partie))
        ->assertForbidden();
});

it('ne laisse pas un administrateur mettre en pause la partie des autres', function (): void {
    // Le droit d'administration sert a voir et corriger, pas a jouer : la
    // pause declenche un recapitulatif facture sur le budget de la table.
    $this->actingAs($this->admin)
        ->post(route('parties.pause', $this->partie))
        ->assertForbidden();

    Queue::assertNotPushed(RecapSeanceJob::class);
});
