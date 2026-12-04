<?php

declare(strict_types=1);

use App\Models\Character;

/*
 * Les fiches creees avant la reparation du depouillement portent toujours
 * leurs balises, et un joueur les lit au milieu de son propre resume. La
 * commande recoupe ce qui est deja en base, sans payer un appel.
 */

it('repare les fiches en base et les mots du MJ, pas ceux des joueurs', function (): void {
    $pollue = Character::factory()->create([
        'sheet' => [
            'peuple' => 'Homme',
            'resume' => 'Tu as accepté de payer.</resume> <parameter name="traits">Il parle peu.',
        ],
        'creation_echanges' => [
            ['de' => 'joueur', 'texte' => 'Je veux un air <mystérieux>.'],
            ['de' => 'mj', 'texte' => 'Ta fiche.</resume> <parameter name="traits">Il parle peu.'],
        ],
    ]);

    $propre = Character::factory()->create([
        'sheet' => ['peuple' => 'Homme', 'resume' => 'Rien à redire.'],
    ]);
    $ligneAvant = $propre->compact_line;

    $this->artisan('jdr:reparer-fiches')
        ->expectsOutputToContain('1 fiche(s) reparee(s).')
        ->assertSuccessful();

    $pollue->refresh();

    expect($pollue->sheet['resume'])->toBe('Tu as accepté de payer.')
        ->and($pollue->sheet['traits'])->toBe('Il parle peu.')
        ->and($pollue->creation_echanges[1]['texte'])->toBe('Ta fiche. Il parle peu.')
        // Le texte d'un joueur n'est pas a nous, chevrons compris.
        ->and($pollue->creation_echanges[0]['texte'])->toBe('Je veux un air <mystérieux>.')
        ->and($propre->fresh()->compact_line)->toBe($ligneAvant);
});
