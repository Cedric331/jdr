<?php

declare(strict_types=1);

use App\Services\Ai\Anthropic\AnthropicCostReport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * La depense reelle, confrontee a notre estimation.
 *
 * Aucun de ces tests n'appelle Anthropic : les reponses sont simulees.
 */
beforeEach(function (): void {
    config(['services.anthropic.admin_key' => 'sk-ant-admin-pour-test']);
    cache()->flush();
});

/** Une reponse de l'API, dans sa forme reelle. */
function reponseDeCout(array $lignes, ?string $rafraichiesA = '2026-11-30T12:00:00Z'): array
{
    return [
        'data' => $lignes,
        'data_refreshed_at' => $rafraichiesA,
        'has_more' => false,
    ];
}

function ligneDeCout(string $modele, string $centimes): array
{
    return [
        'starting_at' => '2026-11-01T00:00:00Z',
        'ending_at' => '2026-12-01T00:00:00Z',
        'group' => ['model' => $modele],
        'cost' => [
            'currency' => 'USD',
            // L'API rend des CENTIMES, en chaine, a six decimales.
            'amount' => $centimes,
            'list_amount' => $centimes,
            'requests' => 12,
        ],
    ];
}

/*
|--------------------------------------------------------------------------
| Le piege des centimes
|--------------------------------------------------------------------------
*/

it('lit les montants comme des centimes et non comme des dollars', function (): void {
    // « 41280.000000 » vaut 412,80 dollars. Les lire tels quels donnerait
    // 41 280 dollars, soit cent fois trop, et le plafond mensuel
    // refuserait tout des le premier tour.
    Http::fake([
        '*' => Http::response(reponseDeCout([
            ligneDeCout('claude-sonnet-5', '41280.000000'),
        ])),
    ]);

    $rapport = app(AnthropicCostReport::class)->moisEnCours();

    expect($rapport->total)->toBe(412.80);
});

it('additionne les lignes et les regroupe par modele', function (): void {
    Http::fake([
        '*' => Http::response(reponseDeCout([
            ligneDeCout('claude-sonnet-5', '150.000000'),
            ligneDeCout('claude-sonnet-5', '50.000000'),
            ligneDeCout('claude-haiku-4-5', '25.000000'),
        ])),
    ]);

    $rapport = app(AnthropicCostReport::class)->moisEnCours();

    expect($rapport->total)->toBe(2.25)
        ->and($rapport->parModele['claude-sonnet-5'])->toBe(2.0)
        ->and($rapport->parModele['claude-haiku-4-5'])->toBe(0.25)
        // Le plus cher en tete : c'est celui qu'on regarde en premier.
        ->and(array_key_first($rapport->parModele))->toBe('claude-sonnet-5');
});

/*
|--------------------------------------------------------------------------
| La requete envoyee
|--------------------------------------------------------------------------
*/

it('envoie les en-tetes que l API beta exige', function (): void {
    Http::fake(['*' => Http::response(reponseDeCout([]))]);

    app(AnthropicCostReport::class)->moisEnCours();

    Http::assertSent(function ($requete) {
        return str_contains($requete->url(), '/v1/organizations/analytics/cost')
            && $requete->hasHeader('x-api-key', 'sk-ant-admin-pour-test')
            && $requete->hasHeader('anthropic-version')
            // Sans cet en-tete, l'API refuse : elle est en beta.
            && $requete->hasHeader('anthropic-beta', 'analytics-usage-cost-2026-08-24');
    });
});

it('ne demande jamais plus de 31 jours, ce que l API refuserait', function (): void {
    Http::fake(['*' => Http::response(reponseDeCout([]))]);

    app(AnthropicCostReport::class)->pourLaPeriode(
        Carbon::parse('2026-01-01'),
        Carbon::parse('2026-06-01'),
    );

    Http::assertSent(function ($requete) {
        parse_str((string) parse_url($requete->url(), PHP_URL_QUERY), $params);

        $debut = Carbon::parse($params['starting_at']);
        $fin = Carbon::parse($params['ending_at']);

        return $debut->diffInDays($fin) <= 31;
    });
});

/*
|--------------------------------------------------------------------------
| Quand ca ne repond pas
|--------------------------------------------------------------------------
*/

it('se tait sans cle d administration', function (): void {
    config(['services.anthropic.admin_key' => '']);
    Http::fake();

    $service = app(AnthropicCostReport::class);

    expect($service->estConfigure())->toBeFalse()
        ->and($service->moisEnCours())->toBeNull();

    // Surtout : aucun appel n'est tente.
    Http::assertNothingSent();
});

it('rend null sur un refus sans faire tomber le tableau de bord', function (): void {
    // Le cas courant : une cle de developpeur au lieu d'une cle
    // d'administration, ou un compte sans organisation.
    Http::fake(['*' => Http::response(['error' => ['message' => 'permission denied']], 403)]);

    expect(app(AnthropicCostReport::class)->moisEnCours())->toBeNull();
});

it('rend null quand l API est injoignable', function (): void {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    expect(app(AnthropicCostReport::class)->moisEnCours())->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Fraicheur et ecart
|--------------------------------------------------------------------------
*/

it('signale des donnees trop anciennes pour etre comparees', function (): void {
    Http::fake([
        '*' => Http::response(reponseDeCout(
            [ligneDeCout('claude-sonnet-5', '100.000000')],
            rafraichiesA: '2026-11-25T12:00:00Z',
        )),
    ]);

    $rapport = app(AnthropicCostReport::class)->moisEnCours(Carbon::parse('2026-11-30T12:00:00Z'));

    // Plus de 24 h : l'ecart viendrait du delai de consolidation, pas d'une
    // erreur de tarif.
    expect($rapport->assezFraiches(Carbon::parse('2026-11-30T12:00:00Z')))->toBeFalse();
});

it('accepte des donnees sans horodatage de rafraichissement', function (): void {
    // L'API rend `null` tant qu'aucune donnee n'existe pour la periode.
    Http::fake(['*' => Http::response(reponseDeCout([], rafraichiesA: null))]);

    $rapport = app(AnthropicCostReport::class)->moisEnCours();

    expect($rapport->total)->toBe(0.0)
        ->and($rapport->rafraichiesA)->toBeNull()
        ->and($rapport->assezFraiches())->toBeFalse();
});

it('chiffre l ecart avec notre estimation', function (): void {
    Http::fake([
        '*' => Http::response(reponseDeCout([ligneDeCout('claude-sonnet-5', '200.000000')])),
    ]);

    $rapport = app(AnthropicCostReport::class)->moisEnCours();

    // Facture 2,00 $, estime 1,50 $ : nous sous-evaluons de 50 cents, soit
    // un quart de la facture. C'est le sens genant de l'ecart.
    expect($rapport->ecartAvec(1.50))->toBe(0.5)
        ->and($rapport->ecartRelatif(1.50))->toBe(0.25);
});

it('ne redemande pas le rapport a chaque affichage', function (): void {
    Http::fake(['*' => Http::response(reponseDeCout([ligneDeCout('claude-sonnet-5', '100.000000')]))]);

    $service = app(AnthropicCostReport::class);

    $service->moisEnCours(Carbon::parse('2026-11-30T12:00:00Z'));
    $service->moisEnCours(Carbon::parse('2026-11-30T12:00:00Z'));
    $service->moisEnCours(Carbon::parse('2026-11-30T12:00:00Z'));

    // Les donnees ne bougent qu'au bout de quelques heures : trois
    // affichages du tableau de bord ne font qu'un appel.
    Http::assertSentCount(1);
});
