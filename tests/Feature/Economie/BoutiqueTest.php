<?php

declare(strict_types=1);

use App\Models\JetonMouvement;
use App\Models\User;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * La boutique et les webhooks Stripe.
 *
 * Aucun test n'appelle Stripe : on teste ce qui est a nous, la page, les
 * verrous (renoncement a la retractation, boutique fermee sans cle), et le
 * credit de la bourse quand un webhook authentifie arrive. Le paiement
 * lui-meme est l'affaire de Stripe, et se verifie avec une cle de test.
 */
it('montre la boutique, en tours, avec le catalogue de la configuration', function (): void {
    $joueur = User::factory()->create();
    $joueur->forceFill(['jetons_mois' => 12, 'jetons_recharge' => 5])->save();

    $this->actingAs($joueur)
        ->get(route('boutique'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Boutique')
            ->where('solde.tours', 17)
            ->where('boutiquePrete', false)
            ->has('paliers', 2)
            ->where('paliers.0.nom', 'Le Feu de camp')
            ->where('paliers.0.prix', 5)
            ->where('paliers.0.tours', 350)
            ->where('paliers.1.tours', 1050)
            ->has('recharges', 3));
});

it('exige le renoncement expres a la retractation avant tout paiement', function (): void {
    $joueur = User::factory()->create();

    $this->actingAs($joueur)
        ->post(route('boutique.abonner', 'veillee'))
        ->assertSessionHasErrors('renoncement');

    $this->actingAs($joueur)
        ->post(route('boutique.recharger', 0), ['renoncement' => false])
        ->assertSessionHasErrors('renoncement');
});

it('refuse poliment quand la boutique n est pas branchee a Stripe', function (): void {
    $joueur = User::factory()->create();

    $this->actingAs($joueur)
        ->from(route('boutique'))
        ->post(route('boutique.abonner', 'veillee'), ['renoncement' => true])
        ->assertRedirect(route('boutique'))
        ->assertSessionHas('erreur');
});

it('refuse un palier inconnu', function (): void {
    $joueur = User::factory()->create();

    $this->actingAs($joueur)
        ->post(route('boutique.abonner', 'palier-fantome'), ['renoncement' => true])
        ->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| Les webhooks qui creditent
|--------------------------------------------------------------------------
*/

/** La facture d'abonnement telle que Stripe l'envoie, reduite a l'utile. */
function factureStripe(User $joueur, string $prix, string $id = 'in_test_1'): array
{
    return [
        'type' => 'invoice.payment_succeeded',
        'data' => ['object' => [
            'id' => $id,
            'customer' => $joueur->stripe_id,
            'billing_reason' => 'subscription_cycle',
            'lines' => ['data' => [['price' => ['id' => $prix]]]],
        ]],
    ];
}

it('credite la mensualite du palier a la facture d abonnement, une seule fois', function (): void {
    config(['jdr.economie.paliers.veillee.stripe_price' => 'price_veillee']);

    $joueur = User::factory()->create();
    $joueur->forceFill(['stripe_id' => 'cus_test', 'jetons_mois' => 40])->save();

    event(new WebhookReceived(factureStripe($joueur, 'price_veillee')));

    $joueur->refresh();

    // L'enveloppe est REMPLACEE (les 40 restants expirent), la dotation
    // suit, et le grand livre porte la reference de la facture.
    expect($joueur->jetons_mois)->toBe(1050)
        ->and($joueur->jetons_dotation)->toBe(1050)
        ->and(JetonMouvement::where('reference', 'in_test_1')->count())->toBe(1);

    // Stripe rejoue ses webhooks : la meme facture ne credite pas deux fois.
    event(new WebhookReceived(factureStripe($joueur, 'price_veillee')));

    expect($joueur->fresh()->jetons_mois)->toBe(1050)
        ->and(JetonMouvement::where('reference', 'in_test_1')->count())->toBe(1);
});

it('ignore une facture dont le prix n est pas un palier du catalogue', function (): void {
    $joueur = User::factory()->create();
    $joueur->forceFill(['stripe_id' => 'cus_test'])->save();

    event(new WebhookReceived(factureStripe($joueur, 'price_inconnu')));

    expect($joueur->fresh()->jetons_mois)->toBe(0)
        ->and(JetonMouvement::count())->toBe(0);
});

it('credite une recharge a la session payee, une seule fois, dans la poche qui reste', function (): void {
    $joueur = User::factory()->create();
    $joueur->forceFill(['stripe_id' => 'cus_test'])->save();

    $session = fn () => new WebhookReceived([
        'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => 'cs_test_1',
            'customer' => 'cus_test',
            'mode' => 'payment',
            'payment_status' => 'paid',
            'metadata' => ['jetons' => 300, 'user_id' => $joueur->id],
        ]],
    ]);

    event($session());
    event($session());

    expect($joueur->fresh()->jetons_recharge)->toBe(300)
        ->and(JetonMouvement::where('reference', 'cs_test_1')->count())->toBe(1);
});

it('n accepte pas une session d abonnement ou impayee comme recharge', function (): void {
    $joueur = User::factory()->create();
    $joueur->forceFill(['stripe_id' => 'cus_test'])->save();

    event(new WebhookReceived([
        'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => 'cs_test_2',
            'customer' => 'cus_test',
            'mode' => 'subscription',
            'payment_status' => 'paid',
            'metadata' => ['jetons' => 300],
        ]],
    ]));

    event(new WebhookReceived([
        'type' => 'checkout.session.completed',
        'data' => ['object' => [
            'id' => 'cs_test_3',
            'customer' => 'cus_test',
            'mode' => 'payment',
            'payment_status' => 'unpaid',
            'metadata' => ['jetons' => 300],
        ]],
    ]));

    expect($joueur->fresh()->jetons_recharge)->toBe(0);
});
