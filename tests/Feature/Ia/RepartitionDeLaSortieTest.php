<?php

declare(strict_types=1);

use App\Models\AiCall;
use App\Services\Ai\NarrationResult;

/**
 * Ce que le MJ ecrit n'est pas ce que la table lit.
 *
 * Mesure sur la production : 4 043 tokens de sortie par tour en moyenne,
 * pour 554 tokens de recit affiche. `ai_calls` ne savait dire que le total,
 * donc personne ne pouvait voir ou passaient les sept huitiemes restants,
 * ni les 44 secondes d'attente qui vont avec.
 */
it('mesure la part du recit dans la sortie', function (): void {
    $resultat = new NarrationResult(
        narration: 'Le recit.',
        recitSignes: 200,
        reflexionSignes: 600,
        outilsSignes: 200,
    );

    expect($resultat->partDuRecit())->toBe(0.2);
});

it('ne divise pas par zero quand rien n\'a ete ecrit', function (): void {
    expect((new NarrationResult(narration: ''))->partDuRecit())->toBe(0.0);
});

/**
 * Un appel anterieur a la mesure rend NULL, et non zero : zero se lirait
 * comme un tour ou le MJ n'a rien raconte.
 */
it('distingue le non-mesure du recit vide', function (): void {
    $appel = new AiCall;
    $appel->recit_signes = null;

    expect($appel->partDuRecit())->toBeNull();

    $appel->recit_signes = 0;
    $appel->reflexion_signes = 10;

    expect($appel->partDuRecit())->toBe(0.0);
});
