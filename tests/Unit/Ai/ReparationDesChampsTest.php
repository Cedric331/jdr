<?php

declare(strict_types=1);

use App\Services\Ai\ReparationDesChamps;

/*
 * Observe en production : le modele a ecrit la valeur de `resume`, puis a
 * continue dans la MEME chaine avec « </resume> <parameter name="traits"> »,
 * sa syntaxe interne d'appel d'outil. Le joueur lisait ces balises au milieu
 * de sa fiche, et `traits` restait vide alors que son texte etait la.
 */

it('rend au champ son texte et aux champs nommes le leur', function (): void {
    $repare = ReparationDesChamps::reparer([
        'resume' => 'Tu as accepté de payer.</resume> <parameter name="traits">Sorën parle peu.',
        'nom' => 'Sorën',
    ]);

    expect($repare['resume'])->toBe('Tu as accepté de payer.')
        ->and($repare['traits'])->toBe('Sorën parle peu.')
        ->and($repare['nom'])->toBe('Sorën');
});

it('repartit plusieurs champs fuis a la suite', function (): void {
    $repare = ReparationDesChamps::reparer([
        'resume' => 'Le début.</resume> <parameter name="traits">Discret. <parameter name="ideal">Savoir.</parameter>',
    ]);

    expect($repare['resume'])->toBe('Le début.')
        ->and($repare['traits'])->toBe('Discret.')
        ->and($repare['ideal'])->toBe('Savoir.');
});

it('ne touche pas un champ que le modele avait rempli par le bon chemin', function (): void {
    $repare = ReparationDesChamps::reparer([
        'resume' => 'Le début.</resume> <parameter name="traits">Une redite.',
        'traits' => 'Déjà là.',
    ]);

    expect($repare['resume'])->toBe('Le début.')
        ->and($repare['traits'])->toBe('Déjà là.');
});

it('rend une entree propre a l identique', function (): void {
    $entree = [
        'resume' => 'Deux phrases ordinaires, sans la moindre balise.',
        'journal' => [['titre' => 'Bree', 'contenu' => 'Une auberge.']],
    ];

    expect(ReparationDesChamps::reparer($entree))->toBe($entree);
});

it('repare aussi les champs des objets imbriques', function (): void {
    $repare = ReparationDesChamps::reparer([
        'journal' => [[
            'contenu' => 'Le lieu.</contenu> <parameter name="titre">Perce-Brume',
            'titre' => '',
        ]],
    ]);

    expect($repare['journal'][0]['contenu'])->toBe('Le lieu.')
        ->and($repare['journal'][0]['titre'])->toBe('Perce-Brume');
});

/*
 * Pour un texte deja ecrit en base, les champs d'origine n'existent plus
 * autour de lui : retirer les balises est la seule reparation possible.
 */
it('nettoie les balises d un texte seul sans toucher au reste', function (): void {
    expect(ReparationDesChamps::nettoyer(
        'La fin.</resume> <parameter name="traits">Il parle peu.</parameter>',
    ))->toBe('La fin. Il parle peu.');
});
