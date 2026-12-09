<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\MessageChannel;
use App\Mail\PartieEnCorbeille;
use App\Mail\PartieRestauree;
use App\Models\Campaign;
use App\Models\DiceRoll;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * La corbeille des parties, et l'export des donnees.
 *
 * Supprimer etait immediat et definitif, pour toute la table, et les
 * joueurs le decouvraient devant une porte close. La partie attend
 * desormais sept jours, chacun est prevenu et peut exporter, l'hote peut
 * se raviser. Et une partie TERMINEE ne se supprime plus du tout : c'est
 * elle qui garantit que les donnees restent recuperables.
 */
beforeEach(function (): void {
    $this->hote = User::factory()->create();
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::EnCours,
    ]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
});

it('previent chaque joueur par courriel quand la partie entre a la corbeille', function (): void {
    Mail::fake();

    $this->actingAs($this->hote)
        ->delete(route('parties.destroy', $this->partie))
        ->assertRedirect(route('parties.index'));

    // Le joueur est prevenu ; l'hote, qui vient de cliquer, ne recoit pas
    // un avis sur son propre geste.
    Mail::assertQueued(PartieEnCorbeille::class, fn ($mail) => $mail->hasTo($this->joueur->email));
    Mail::assertNotQueued(PartieEnCorbeille::class, fn ($mail) => $mail->hasTo($this->hote->email));
});

it('ne previent pas deux fois si on remet une partie deja en corbeille', function (): void {
    Mail::fake();

    $this->partie->update(['pending_deletion_at' => now()->subDay()]);

    $this->actingAs($this->hote)
        ->delete(route('parties.destroy', $this->partie));

    Mail::assertNothingQueued();
});

it('laisse le proprietaire restaurer une partie en corbeille', function (): void {
    Mail::fake();

    $this->partie->update(['pending_deletion_at' => now()]);

    $this->actingAs($this->hote)
        ->post(route('parties.restaurer', $this->partie));

    expect($this->partie->fresh()->enCorbeille())->toBeFalse();

    // Une boucle qui s'ouvre se referme : chaque joueur a recu l'annonce
    // d'une fin, certains ont exporte pour rien.
    Mail::assertQueued(
        PartieRestauree::class,
        fn ($courriel) => $courriel->hasTo($this->joueur->email),
    );

    // L'hote s'est ravise lui-meme : il n'a pas besoin qu'on le lui dise.
    Mail::assertNotQueued(
        PartieRestauree::class,
        fn ($courriel) => $courriel->hasTo($this->hote->email),
    );
});

it('refuse la restauration a un simple joueur', function (): void {
    $this->partie->update(['pending_deletion_at' => now()]);

    $this->actingAs($this->joueur)
        ->post(route('parties.restaurer', $this->partie))
        ->assertForbidden();
});

it('purge une partie dont le sejour a la corbeille est echu, et pas avant', function (): void {
    $echue = $this->partie;
    $echue->update(['pending_deletion_at' => now()->subDays(8)]);

    $recente = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'pending_deletion_at' => now()->subDays(2),
    ]);
    // Un autre joueur a la table : les sept jours s'appliquent.
    $recente->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->artisan('jdr:purger-parties')->assertSuccessful();

    expect(Campaign::find($echue->id))->toBeNull()
        ->and(Campaign::find($recente->id))->not->toBeNull();
});

it('purge en une heure la table ou l hote est seul, pas avant', function (): void {
    // Seul a sa table, l'hote ne condamne que lui-meme : une heure pour se
    // raviser d'un clic malheureux, pas sept jours d'attente.
    $seul = User::factory()->create();

    $echue = Campaign::factory()->create([
        'owner_id' => $seul->id,
        'pending_deletion_at' => now()->subMinutes(90),
    ]);
    $recente = Campaign::factory()->create([
        'owner_id' => $seul->id,
        'pending_deletion_at' => now()->subMinutes(30),
    ]);

    $this->artisan('jdr:purger-parties')->assertSuccessful();

    expect(Campaign::find($echue->id))->toBeNull()
        ->and(Campaign::find($recente->id))->not->toBeNull();
});

it('refuse de supprimer une partie terminee', function (): void {
    // Decision du 6 decembre 2026 : une partie terminee garantit aux
    // joueurs de pouvoir recuperer leurs donnees pour toujours.
    $this->partie->update(['status' => CampaignStatus::Terminee]);

    $this->actingAs($this->hote)
        ->delete(route('parties.destroy', $this->partie))
        ->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Export des donnees
|--------------------------------------------------------------------------
*/

it('exporte au joueur ce qu il peut lire, et rien de plus', function (): void {
    // Un message public, un prive du joueur, un prive de l'hote.
    Message::factory()->for($this->partie)->create([
        'user_id' => $this->joueur->id,
        'channel' => MessageChannel::Public,
        'content' => 'Je pousse la porte de la crypte.',
    ]);
    Message::factory()->for($this->partie)->create([
        'user_id' => $this->joueur->id,
        'channel' => MessageChannel::PriveMj,
        'content' => 'Je cache la gemme dans ma botte.',
    ]);
    Message::factory()->for($this->partie)->create([
        'user_id' => $this->hote->id,
        'channel' => MessageChannel::PriveMj,
        'content' => 'Je trahis le groupe au prochain carrefour.',
    ]);

    // Un jet visible, un jet encore cache.
    DiceRoll::factory()->for($this->partie)->create([
        'reason' => 'Percevoir le piege',
        'secret' => false,
    ]);
    DiceRoll::factory()->for($this->partie)->create([
        'reason' => 'Le suiveur reste-t-il inapercu',
        'secret' => true,
    ]);

    $reponse = $this->actingAs($this->joueur)
        ->get(route('parties.export', $this->partie))
        ->assertOk()
        ->assertDownload();

    $contenu = $reponse->getContent();

    expect($contenu)
        ->toContain('Je pousse la porte de la crypte.')
        ->toContain('Je cache la gemme dans ma botte.')
        // Le prive d'un autre n'entre pas plus dans un export que dans
        // un ecran.
        ->not->toContain('Je trahis le groupe au prochain carrefour.')
        ->toContain('Percevoir le piege')
        // Un jet cache reste cache, meme dans un export.
        ->not->toContain('Le suiveur reste-t-il inapercu');
});

it('refuse l export a qui n est pas a la table', function (): void {
    $etranger = User::factory()->create();

    $this->actingAs($etranger)
        ->get(route('parties.export', $this->partie))
        ->assertForbidden();
});

it('exporte le compte entier : identite, preferences, et chaque table du joueur', function (): void {
    // Une table ou le joueur n'a pas sa place : elle ne doit pas entrer.
    $autre = Campaign::factory()->create(['title' => 'La table des autres']);

    Message::factory()->for($this->partie)->create([
        'user_id' => $this->joueur->id,
        'channel' => MessageChannel::Public,
        'content' => 'Je pousse la porte de la crypte.',
    ]);

    $reponse = $this->actingAs($this->joueur)
        ->get(route('profile.export'))
        ->assertOk()
        ->assertDownload();

    $contenu = $reponse->getContent();

    expect($contenu)
        ->toContain($this->joueur->name)
        ->toContain($this->joueur->email)
        ->toContain($this->partie->title)
        ->toContain('Je pousse la porte de la crypte.')
        ->not->toContain('La table des autres');
});

it('reserve l export du compte aux joueurs connectes', function (): void {
    $this->get(route('profile.export'))->assertRedirect(route('login'));
});
