<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use App\Mail\TableVousAttend;
use App\Models\Campaign;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * La relance des absents : un tour ouvert depuis trop longtemps rappelle
 * par courriel les joueurs qu'on attend, UNE fois par tour et par joueur.
 */
beforeEach(function (): void {
    Mail::fake();

    $this->hote = User::factory()->create();
    $this->retardataire = User::factory()->create();

    $this->partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::EnCours,
    ]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->retardataire->id, ['role' => CampaignRole::Joueur->value]);

    $scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
        'status' => TurnStatus::Ouvert,
        'opened_at' => now()->subHours(30),
    ]);

    // L'hote a joue, le retardataire se fait attendre.
    $this->tour->participants()->attach($this->hote->id, [
        'status' => TurnParticipationStatus::Valide->value,
    ]);
    $this->tour->participants()->attach($this->retardataire->id, [
        'status' => TurnParticipationStatus::EnAttente->value,
    ]);
});

it('relance le joueur attendu, et pas celui qui a joue', function (): void {
    $this->artisan('jdr:relancer-absents')->assertSuccessful();

    Mail::assertQueued(TableVousAttend::class, fn ($mail) => $mail->hasTo($this->retardataire->email));
    Mail::assertNotQueued(TableVousAttend::class, fn ($mail) => $mail->hasTo($this->hote->email));
});

it('ne relance jamais deux fois pour le meme tour', function (): void {
    $this->artisan('jdr:relancer-absents');
    $this->artisan('jdr:relancer-absents');

    Mail::assertQueuedCount(1);
});

it('attend le seuil avant de relancer', function (): void {
    $this->tour->update(['opened_at' => now()->subHours(2)]);

    $this->artisan('jdr:relancer-absents');

    Mail::assertNothingQueued();
});

it('laisse en paix une partie en pause ou en corbeille', function (): void {
    $this->partie->update(['status' => CampaignStatus::EnPause]);
    $this->artisan('jdr:relancer-absents');

    $this->partie->update([
        'status' => CampaignStatus::EnCours,
        'pending_deletion_at' => now(),
    ]);
    $this->artisan('jdr:relancer-absents');

    Mail::assertNothingQueued();
});
