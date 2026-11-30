<?php

declare(strict_types=1);

use App\Enums\MessageChannel;

/**
 * Le canal hors-jeu ne doit JAMAIS atteindre l'API. C'est une regle de cout
 * autant qu'une regle de jeu, et elle tient dans cet enum : tout le reste du
 * code s'appuie dessus.
 */
it('n_envoie jamais le canal hors-jeu a l IA', function (): void {
    expect(MessageChannel::HorsJeu->estEnvoyeAIa())->toBeFalse();
});

it('envoie le public et le prive au MJ a l IA', function (): void {
    expect(MessageChannel::Public->estEnvoyeAIa())->toBeTrue()
        ->and(MessageChannel::PriveMj->estEnvoyeAIa())->toBeTrue();
});

it('expose exactement les canaux envoyes a l IA', function (): void {
    expect(MessageChannel::valeursEnvoyeesAIa())
        ->toBe(['public', 'prive_mj'])
        ->not->toContain('hors_jeu');
});

/**
 * Garde-fou : si un canal est ajoute un jour, ce test force a decider
 * explicitement s'il part a l'API, au lieu de laisser le defaut decider.
 */
it('couvre tous les canaux declares', function (): void {
    $couverts = array_merge(
        MessageChannel::valeursEnvoyeesAIa(),
        ['hors_jeu'],
    );

    $declares = array_map(fn (MessageChannel $c) => $c->value, MessageChannel::cases());

    expect(array_diff($declares, $couverts))->toBeEmpty();
});
