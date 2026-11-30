<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;

/**
 * Isolement des trois canaux.
 *
 * Deux garanties distinctes sont verifiees ici :
 *  - ce qui part a l'API (le hors-jeu n'en fait jamais partie) ;
 *  - ce que voit un joueur (un prive du MJ ne fuite pas).
 */
beforeEach(function (): void {
    $this->partie = Campaign::factory()->create();
    $this->joueur = User::factory()->create();
    $this->autre = User::factory()->create();
    $this->partie->members()->attach([$this->joueur->id, $this->autre->id]);
});

it('exclut le hors-jeu de ce qui part a l IA', function (): void {
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'Je pousse la porte.',
    ]);
    Message::factory()->priveMj()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'Je vole discretement la bourse.',
    ]);
    Message::factory()->horsJeu()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'On se retrouve a 21h ?',
    ]);

    $envoyables = $this->partie->messages()->envoyableAIa()->pluck('content');

    expect($this->partie->messages()->count())->toBe(3)
        ->and($envoyables)->toHaveCount(2)
        ->and($envoyables)->not->toContain('On se retrouve a 21h ?');
});

it('n envoie pas a l IA un message masque', function (): void {
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'hidden_at' => now(),
    ]);

    expect($this->partie->messages()->envoyableAIa()->count())->toBe(0);
});

it('marque une question de regles comme hors-fiction sans la museler', function (): void {
    $question = Message::factory()->horsFiction()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'HJ : la charge donne bien -3 ?',
    ]);

    // Elle part a l'IA, contrairement au hors-jeu, mais elle est balisee :
    // c'est une question au MJ, pas une action de personnage.
    expect($question->estHorsFiction())->toBeTrue()
        ->and($question->channel->estEnvoyeAIa())->toBeTrue()
        ->and($this->partie->messages()->envoyableAIa()->count())->toBe(1);
});

it('reserve un message prive du MJ a son destinataire', function (): void {
    Message::factory()->duMj()->create([
        'campaign_id' => $this->partie->id,
        'channel' => 'prive_mj',
        'recipient_user_id' => $this->joueur->id,
        'content' => 'La bourse contient 14 pa.',
    ]);
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->autre->id,
        'content' => 'Je surveille la porte.',
    ]);

    $vuParDestinataire = Message::query()->visiblePar($this->joueur)->get();
    $vuParAutre = Message::query()->visiblePar($this->autre)->get();

    expect($vuParDestinataire)->toHaveCount(2)
        ->and($vuParAutre)->toHaveCount(1)
        ->and($vuParAutre->pluck('content'))->not->toContain('La bourse contient 14 pa.');
});

it('laisse le hors-jeu visible de toute la table', function (): void {
    Message::factory()->horsJeu()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'Pause de cinq minutes.',
    ]);

    // Muet cote IA, pas cote joueurs.
    expect(Message::query()->visiblePar($this->autre)->count())->toBe(1);
});

it('sort les messages compactes du bloc des tours recents', function (): void {
    Message::factory()->count(2)->compacte()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
    ]);
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
    ]);

    expect($this->partie->messages()->envoyableAIa()->nonCompacte()->count())->toBe(1);
});
