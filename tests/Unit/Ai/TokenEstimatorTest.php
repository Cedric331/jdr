<?php

declare(strict_types=1);

use App\Services\Ai\TokenEstimator;

beforeEach(function (): void {
    $this->estimateur = new TokenEstimator;
});

it('ne compte rien pour une chaine vide', function (): void {
    expect($this->estimateur->estimer(''))->toBe(0);
});

it('estime un texte francais dans un ordre de grandeur credible', function (): void {
    // 100 caracteres de francais pesent entre 20 et 35 tokens environ.
    $texte = str_repeat('Le hobbit traverse la Comte. ', 4); // ~112 caracteres

    expect($this->estimateur->estimer($texte))
        ->toBeGreaterThan(20)
        ->toBeLessThan(45);
});

/**
 * CostGuard doit pouvoir s'y fier pour REFUSER un appel. Une estimation
 * basse ferait franchir un plafond sans que personne ne le voie venir.
 */
it('surevalue plutot que de sous-evaluer', function (): void {
    $texte = str_repeat('a', 360);

    // 360 caracteres a 3,6 par token font 100 tokens pile ; la marge doit
    // nous placer au-dessus.
    expect($this->estimateur->estimer($texte))->toBeGreaterThan(100);
});

it('refuse de poser un point de cache sous le minimum du modele', function (): void {
    config()->set('jdr.prompt.minimum_cacheable', [
        'claude-sonnet-5' => 1024,
        'claude-haiku-4-5' => 4096,
    ]);

    // Un meme prefixe est cachable sur Sonnet et ne l'est pas sur Haiku :
    // sous le minimum, l'API ignore le point de cache sans prevenir.
    expect($this->estimateur->estCacheable(2000, 'claude-sonnet-5'))->toBeTrue()
        ->and($this->estimateur->estCacheable(2000, 'claude-haiku-4-5'))->toBeFalse()
        ->and($this->estimateur->estCacheable(500, 'claude-sonnet-5'))->toBeFalse();
});
