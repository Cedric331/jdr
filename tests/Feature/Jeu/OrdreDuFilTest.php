<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\DiceRoll;
use App\Models\Message;
use App\Models\User;

/**
 * L'ordre du fil.
 *
 * Messages, jets de des et illustrations sont trois flux distincts cote
 * serveur, mais une seule histoire cote joueur : ils sont recolles par leur
 * horodatage. A la seconde pres, c'etait insuffisant. Un tour se resout en
 * UN SEUL appel : le MJ demande un jet, puis ecrit la narration qui le
 * commente, et les deux tombent dans la meme seconde. L'ordre se jouait
 * alors sur un depart d'egalite arbitraire, et le jet passait avant
 * l'action qui l'avait provoque.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->personnage = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);
});

it('garde les millisecondes jusque dans la base', function (): void {
    $message = Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'author_type' => AuthorType::Mj,
        'created_at' => now()->startOfSecond()->addMilliseconds(432),
    ]);

    // Sans precision en base, Eloquent tronque a la seconde et toute la
    // chaine suivante devient indecidable.
    expect($message->fresh()->created_at->format('v'))->toBe('432');
});

it('range le jet apres l action qui l a provoque et avant la narration', function (): void {
    $seconde = now()->startOfSecond();

    // Les trois dans la MEME seconde, comme a la resolution d'un vrai tour.
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'character_id' => $this->personnage->id,
        'author_type' => AuthorType::Joueur,
        'channel' => MessageChannel::Public,
        'content' => 'J’essaie de lire ses intentions.',
        'created_at' => $seconde,
    ]);

    DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'character_id' => $this->personnage->id,
        'created_at' => $seconde->copy()->addMilliseconds(300),
    ]);

    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::Public,
        'content' => 'Son regard ne dit rien que vous puissiez lire.',
        'created_at' => $seconde->copy()->addMilliseconds(700),
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            // Le navigateur range le fil sur ces chaines : si elles
            // s'arretent a la seconde, il ne peut plus rien departager.
            ->where('messages.0.date', fn (string $date) => str_contains($date, '.000'))
            ->where('jets.0.date', fn (string $date) => str_contains($date, '.300'))
            ->where('messages.1.date', fn (string $date) => str_contains($date, '.700')));
});
