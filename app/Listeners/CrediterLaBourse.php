<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\User;
use App\Services\Economie\Bourse;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookReceived;

/**
 * Ce que Stripe encaisse, la bourse le credite.
 *
 * Deux chemins, et deux seulement : la facture d'un abonnement (creation
 * et renouvellement, c'est le meme evenement) remplit l'enveloppe du mois,
 * une session de paiement unique remplit la poche des recharges. Tout
 * passe par la reference Stripe, qui rend le credit idempotent : Stripe
 * rejoue ses webhooks tant qu'il n'a pas recu 200.
 *
 * Le montant credite vient de NOTRE configuration (le palier reconnu par
 * son identifiant de prix, les metadonnees posees a la creation de la
 * session), jamais d'un montant lu dans le webhook : un payload ne decide
 * pas de ce qu'on vend.
 */
class CrediterLaBourse
{
    public function __construct(
        private readonly Bourse $bourse,
    ) {}

    public function handle(WebhookReceived $event): void
    {
        match ($event->payload['type'] ?? null) {
            'invoice.payment_succeeded' => $this->mensualite($event->payload),
            'checkout.session.completed' => $this->recharge($event->payload),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function mensualite(array $payload): void
    {
        $facture = $payload['data']['object'] ?? [];

        // Seules les factures d'abonnement nous concernent : une facture
        // ponctuelle n'est pas une mensualite.
        $raison = $facture['billing_reason'] ?? '';

        if (! in_array($raison, ['subscription_create', 'subscription_cycle', 'subscription_update'], true)) {
            return;
        }

        $joueur = $this->titulaire($facture);

        if ($joueur === null) {
            return;
        }

        $jetons = $this->jetonsDuPalier($facture);

        if ($jetons > 0) {
            $this->bourse->crediterMensualite(
                $joueur,
                $jetons,
                reference: (string) ($facture['id'] ?? ''),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recharge(array $payload): void
    {
        $session = $payload['data']['object'] ?? [];

        // Une session d'abonnement passe aussi par cet evenement : c'est la
        // facture qui la creditera. Ici, seuls les paiements uniques payes.
        if (($session['mode'] ?? '') !== 'payment'
            || ($session['payment_status'] ?? '') !== 'paid') {
            return;
        }

        $jetons = (int) ($session['metadata']['jetons'] ?? 0);
        $joueur = $this->titulaire($session)
            ?? User::find((int) ($session['metadata']['user_id'] ?? 0));

        if ($joueur !== null && $jetons > 0) {
            $this->bourse->crediterRecharge(
                $joueur,
                $jetons,
                reference: (string) ($session['id'] ?? ''),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $objet
     */
    private function titulaire(array $objet): ?User
    {
        $client = $objet['customer'] ?? null;

        if (! is_string($client) || $client === '') {
            return null;
        }

        $titulaire = Cashier::findBillable($client);

        return $titulaire instanceof User ? $titulaire : null;
    }

    /**
     * Le palier se reconnait a son identifiant de prix Stripe, celui de la
     * configuration. L'API de Stripe a change deux fois la place du prix
     * dans une ligne de facture : on lit les deux.
     *
     * @param  array<string, mixed>  $facture
     */
    private function jetonsDuPalier(array $facture): int
    {
        $lignes = $facture['lines']['data'] ?? [];

        foreach ($lignes as $ligne) {
            $prix = $ligne['price']['id']
                ?? $ligne['pricing']['price_details']['price']
                ?? null;

            if ($prix === null) {
                continue;
            }

            foreach (config('jdr.economie.paliers', []) as $palier) {
                if ($prix === ($palier['stripe_price'] ?? null)) {
                    return (int) $palier['jetons'];
                }
            }
        }

        return 0;
    }
}
