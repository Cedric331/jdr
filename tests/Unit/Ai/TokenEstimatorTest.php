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

    // Bornes recalees sur la mesure faite contre l'API : 2,15 caracteres
    // par token sur Sonnet 5, et non 3,6 comme on le croyait. L'estimateur
    // surevalue legerement, a dessein.
    expect($this->estimateur->estimer($texte))
        ->toBeGreaterThan(40)
        ->toBeLessThan(70);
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
    // Un meme prefixe est cachable sur un modele a 1 024 et ne l'est pas sur
    // un modele a 4 096 : sous le minimum, l'API ignore le point de cache
    // sans prevenir, et on paie l'ecriture sans jamais relire.
    expect($this->estimateur->estCacheable(2000, 1024))->toBeTrue()
        ->and($this->estimateur->estCacheable(2000, 4096))->toBeFalse()
        ->and($this->estimateur->estCacheable(500, 1024))->toBeFalse()
        ->and($this->estimateur->estCacheable(5000, 0))->toBeFalse();
});

/**
 * Le calibrage, verrouille sur une mesure reelle.
 *
 * Le 30 novembre 2026, un appel de creation de fiche a envoye 11 768
 * caracteres et l'API en a compte 5 468 tokens d'entree. C'est le seul
 * chiffre dur dont on dispose : si quelqu'un retouche la constante, ce
 * test doit l'arreter.
 */
it('reste fidele a la seule mesure reelle dont on dispose', function (): void {
    $estime = $this->estimateur->estimer(str_repeat('a', 11_768));

    // Entre la mesure et 15 % au-dessus. En dessous, on sous-evalue, et
    // c'est le sens dangereux : un plafond franchi sans qu'on le voie.
    expect($estime)->toBeGreaterThanOrEqual(5_468)
        ->and($estime)->toBeLessThan(6_300);
});
