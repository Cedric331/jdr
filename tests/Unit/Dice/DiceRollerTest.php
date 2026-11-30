<?php

declare(strict_types=1);

use App\Services\Dice\DiceRoller;

/**
 * Les des sont lances par le SERVEUR, jamais par l'IA (regles, section 1).
 * Ce test est la garantie que le jeu reste honnete.
 */
beforeEach(function (): void {
    $this->des = new DiceRoller;
});

it('lance un de dans ses bornes', function (string $expression, int $min, int $max): void {
    // Un jet est aleatoire : on le repete pour que le test ait du sens.
    for ($i = 0; $i < 200; $i++) {
        $jet = $this->des->lancer($expression);

        expect($jet->total)->toBeGreaterThanOrEqual($min)
            ->and($jet->total)->toBeLessThanOrEqual($max);
    }
})->with([
    ['1d20', 1, 20],
    ['1d100', 1, 100],
    ['1d10', 1, 10],
    ['2d6', 2, 12],
    ['1d4', 1, 4],
    ['1d12', 1, 12],
]);

it('applique le modificateur au total', function (): void {
    for ($i = 0; $i < 100; $i++) {
        $jet = $this->des->lancer('1d20+5');

        expect($jet->modificateur)->toBe(5)
            ->and($jet->total)->toBe($jet->des()[0] + 5)
            ->and($jet->total)->toBeGreaterThanOrEqual(6)
            ->and($jet->total)->toBeLessThanOrEqual(25);
    }
});

it('accepte un modificateur negatif', function (): void {
    $jet = $this->des->lancer('1d20-3');

    expect($jet->modificateur)->toBe(-3)
        ->and($jet->total)->toBe($jet->des()[0] - 3);
});

it('additionne plusieurs des de types differents', function (): void {
    $jet = $this->des->lancer('1d8+1d4+2');

    expect($jet->lancers)->toHaveCount(2)
        ->and($jet->modificateur)->toBe(2)
        ->and($jet->total)->toBe(array_sum($jet->des()) + 2);
});

it('garde le detail de chaque de pour pouvoir l afficher', function (): void {
    $jet = $this->des->lancer('3d6');

    expect($jet->des())->toHaveCount(3)
        ->and($jet->lancers[0]['des'])->toBe(6);
});

/**
 * Regles section 3 : un 20 naturel est une reussite critique, un 1 naturel
 * un echec critique.
 */
it('detecte les critiques sur un jet de test', function (): void {
    $critiques = 0;
    $echecs = 0;

    for ($i = 0; $i < 2000; $i++) {
        $jet = $this->des->lancer('1d20+7');
        $naturel = $jet->des()[0];

        // Le critique porte sur le de NATUREL, jamais sur le total.
        expect($jet->reussiteCritique)->toBe($naturel === 20)
            ->and($jet->echecCritique)->toBe($naturel === 1);

        $critiques += $jet->reussiteCritique ? 1 : 0;
        $echecs += $jet->echecCritique ? 1 : 0;
    }

    // Avec 2 000 jets, ne jamais voir ni 20 ni 1 signalerait un de pipe.
    expect($critiques)->toBeGreaterThan(0)
        ->and($echecs)->toBeGreaterThan(0);
});

it('ne parle pas de critique hors d un jet de test', function (string $expression): void {
    for ($i = 0; $i < 100; $i++) {
        $jet = $this->des->lancer($expression);

        expect($jet->reussiteCritique)->toBeFalse()
            ->and($jet->echecCritique)->toBeFalse();
    }
})->with([
    '2d20',   // avantage : « naturel » ne veut plus rien dire
    '1d100',  // hasard du monde
    '1d6',    // degats
    '1d10+4', // initiative
]);

it('compare le total a la difficulte annoncee', function (): void {
    $jet = $this->des->lancer('1d20+50', difficulte: 25);

    expect($jet->difficulte)->toBe(25)
        ->and($jet->estReussi())->toBeTrue();

    $rate = $this->des->lancer('1d20-50', difficulte: 25);

    expect($rate->estReussi())->toBeFalse();
});

it('ne juge pas un jet sans difficulte', function (): void {
    // Un jet de degats ou de butin ne se reussit pas, il se compte.
    expect($this->des->lancer('2d6')->estReussi())->toBeNull();
});

it('resout une opposition par le total le plus haut', function (): void {
    $resultat = $this->des->opposer('1d20+100', '1d20');

    expect($resultat['gagnant'])->toBe('initiateur')
        ->and($resultat['initiateur']->total)
        ->toBeGreaterThan($resultat['adversaire']->total);
});

it('refuse une expression invalide', function (string $expression): void {
    $this->des->lancer($expression);
})->with([
    '',
    'bonjour',
    '1d',
    'd',
    '1d1',       // un de a une face n'est pas un de
    '0d6',
    '1d20-1d4',  // un de ne se soustrait pas
])->throws(InvalidArgumentException::class);

it('rend le jet lisible pour les joueurs', function (): void {
    $jet = $this->des->lancer('1d20+5', difficulte: 20, raison: 'Escalader le mur');

    // Les regles imposent d'afficher le de, le score ajoute, le total et la
    // difficulte.
    expect($jet->enTexte())
        ->toContain('1d20+5')
        ->toContain('+5')
        ->toContain('contre 20')
        ->and($jet->pourLaBase())
        ->toHaveKeys(['expression', 'results', 'total', 'difficulty', 'reason']);
});
