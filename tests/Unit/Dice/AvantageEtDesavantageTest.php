<?php

declare(strict_types=1);

use App\Services\Dice\DiceRoller;

/**
 * L'avantage, le desavantage, et le tirage de caracteristiques.
 *
 * L'avantage est exactement le calcul qu'on ne doit PAS laisser au MJ : il
 * porte sur deux des, il revient plusieurs fois par round, et une erreur y
 * est invisible. Le serveur lance, le serveur garde, et il montre les deux.
 */
beforeEach(function (): void {
    $this->des = new DiceRoller;
});

it('garde le plus haut des deux des avec avantage', function (): void {
    foreach (range(1, 60) as $_) {
        $jet = $this->des->lancer('2d20kh1');

        expect($jet->des())->toHaveCount(1)
            ->and($jet->desEcartes())->toHaveCount(1)
            ->and($jet->des()[0])->toBeGreaterThanOrEqual($jet->desEcartes()[0])
            ->and($jet->total)->toBe($jet->des()[0]);
    }
});

it('garde le plus bas des deux des avec desavantage', function (): void {
    foreach (range(1, 60) as $_) {
        $jet = $this->des->lancer('2d20kl1');

        expect($jet->des()[0])->toBeLessThanOrEqual($jet->desEcartes()[0]);
    }
});

/**
 * Les des ECARTES sont montres. Un « 14 » sorti de 4d6 ne se verifie pas
 * sans voir les quatre des, et les regles imposent d'afficher le de.
 */
it('montre les des ecartes au lieu de les faire disparaitre', function (): void {
    $jet = $this->des->lancer('4d6dl1');

    expect($jet->des())->toHaveCount(3)
        ->and($jet->desEcartes())->toHaveCount(1)
        ->and($jet->desEcartes()[0])->toBeLessThanOrEqual(min($jet->des()))
        ->and($jet->total)->toBe(array_sum($jet->des()))
        ->and($jet->enTexte())->toContain('écartés');
});

it('rend les des dans l ordre ou ils sont sortis', function (): void {
    // Un joueur qui compte ses des sur l'ecran doit retrouver les siens :
    // le tri sert a CHOISIR, pas a reordonner ce qu'on affiche.
    $vuDesordonne = false;

    foreach (range(1, 80) as $_) {
        $gardes = $this->des->lancer('4d6dl1')->des();

        if ($gardes !== array_values(collect($gardes)->sortDesc()->all())) {
            $vuDesordonne = true;

            break;
        }
    }

    expect($vuDesordonne)->toBeTrue();
});

/**
 * Rien ne serait plus faux que de refuser un 20 naturel parce qu'il a ete
 * obtenu avec avantage : c'est le de GARDE qui decide.
 */
it('reconnait un critique sur le de garde', function (): void {
    $critique = false;
    $echec = false;

    foreach (range(1, 400) as $_) {
        $avantage = $this->des->lancer('2d20kh1+5');
        $desavantage = $this->des->lancer('2d20kl1');

        if ($avantage->des()[0] === 20) {
            expect($avantage->reussiteCritique)->toBeTrue();
            $critique = true;
        }

        if ($desavantage->des()[0] === 1) {
            expect($desavantage->echecCritique)->toBeTrue();
            $echec = true;
        }

        // Et jamais l'inverse : un 20 ECARTE ne vaut rien.
        if ($avantage->desEcartes()[0] === 20 && $avantage->des()[0] !== 20) {
            expect($avantage->reussiteCritique)->toBeFalse();
        }
    }

    expect($critique)->toBeTrue()->and($echec)->toBeTrue();
});

it('accepte une selection dans une expression composee', function (): void {
    $jet = $this->des->lancer('2d20kh1+1d4+3');

    expect($jet->des())->toHaveCount(2)
        ->and($jet->modificateur)->toBe(3);
});

it('refuse une selection qui ne garde rien ou tout', function (): void {
    expect(fn () => $this->des->lancer('2d20kh2'))
        ->toThrow(InvalidArgumentException::class, 'Selection impossible');

    expect(fn () => $this->des->lancer('1d20kh1'))
        ->toThrow(InvalidArgumentException::class);
});

it('laisse les expressions d avant intactes', function (): void {
    $jet = $this->des->lancer('1d20+5');

    expect($jet->des())->toHaveCount(1)
        ->and($jet->desEcartes())->toBe([])
        ->and($jet->enTexte())->not->toContain('écartés');
});
