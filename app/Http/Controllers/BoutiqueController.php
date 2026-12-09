<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Economie\Bourse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * La boutique : deux abonnements, des recharges, et la bourse en tours.
 *
 * Le catalogue vit dans la configuration (`jdr.economie`), les prix Stripe
 * dans le .env : la page s'affiche sans cle Stripe (on peut relire son
 * solde), mais ne vend que si les identifiants de prix sont renseignes.
 *
 * Les montants ne transitent jamais par le navigateur : le client choisit
 * un palier ou une recharge PAR SA CLE, et c'est le serveur qui sait ce
 * qu'elle vaut. Un formulaire qui enverrait un prix serait un formulaire
 * qui negocie.
 */
class BoutiqueController extends Controller
{
    public function index(Request $request, Bourse $bourse): Response
    {
        $joueur = $request->user();

        $abonnement = $joueur->subscription('defaut');
        $palierActuel = null;

        if ($abonnement !== null && $abonnement->valid()) {
            foreach (config('jdr.economie.paliers', []) as $cle => $palier) {
                if ($abonnement->stripe_price === ($palier['stripe_price'] ?? null)) {
                    $palierActuel = $cle;
                }
            }
        }

        return Inertia::render('Boutique', [
            'solde' => [
                'tours' => $bourse->solde($joueur),
                'mois' => (int) $joueur->jetons_mois,
                'recharge' => (int) $joueur->jetons_recharge,
            ],
            'paliers' => collect((array) config('jdr.economie.paliers', []))
                ->map(fn (array $p, string $cle) => [
                    'cle' => $cle,
                    'nom' => $p['nom'],
                    'prix' => $p['prix_eur'],
                    'tours' => $p['jetons'],
                    'disponible' => filled($p['stripe_price'] ?? null),
                ])->values(),
            'recharges' => collect((array) config('jdr.economie.recharges', []))
                ->map(fn (array $r, int $index) => [
                    'index' => $index,
                    'prix' => $r['prix_eur'],
                    'tours' => $r['jetons'],
                    'disponible' => filled($r['stripe_price'] ?? null),
                ])->values(),
            'abonnement' => $palierActuel,
            // Sans cle Stripe, la page le dit au lieu de proposer des
            // boutons qui echouent.
            'boutiquePrete' => filled(config('cashier.secret')),
            'economieActive' => Bourse::active(),
        ]);
    }

    /** Depart vers le paiement d'un abonnement, chez Stripe. */
    public function abonner(Request $request, string $palier): SymfonyResponse|RedirectResponse
    {
        $choisi = config("jdr.economie.paliers.{$palier}");

        abort_if($choisi === null, 404);

        // Le renoncement expres au delai de retractation : exige par le
        // code de la consommation pour un service numerique execute
        // immediatement, et il se coche, il ne se presume pas.
        $request->validate(
            ['renoncement' => ['accepted']],
            ['renoncement.accepted' => 'Pour payer, acceptez l\'exécution immédiate et le renoncement au délai de rétractation.'],
        );

        if (! filled($choisi['stripe_price'] ?? null) || ! filled(config('cashier.secret'))) {
            return back()->with('erreur', 'La boutique n\'est pas encore ouverte.');
        }

        // Deja abonne : le changement de palier passe par le portail
        // Stripe, qui gere le prorata mieux que nous.
        if ($request->user()->subscribed('defaut')) {
            return $request->user()->redirectToBillingPortal(route('boutique'));
        }

        $session = $request->user()
            ->newSubscription('defaut', (string) $choisi['stripe_price'])
            ->checkout([
                'success_url' => route('boutique').'?paiement=merci',
                'cancel_url' => route('boutique'),
            ]);

        // Une redirection EXTERNE : Inertia doit lacher la main au
        // navigateur, pas suivre en XHR vers un autre domaine.
        return Inertia::location($session->asStripeCheckoutSession()->url);
    }

    /** Depart vers le paiement d'une recharge, en un paiement unique. */
    public function recharger(Request $request, int $recharge): SymfonyResponse|RedirectResponse
    {
        $choisie = config('jdr.economie.recharges')[$recharge] ?? null;

        abort_if($choisie === null, 404);

        $request->validate(
            ['renoncement' => ['accepted']],
            ['renoncement.accepted' => 'Pour payer, acceptez l\'exécution immédiate et le renoncement au délai de rétractation.'],
        );

        if (! filled($choisie['stripe_price'] ?? null) || ! filled(config('cashier.secret'))) {
            return back()->with('erreur', 'La boutique n\'est pas encore ouverte.');
        }

        $session = $request->user()->checkout(
            [(string) $choisie['stripe_price'] => 1],
            [
                'success_url' => route('boutique').'?paiement=merci',
                'cancel_url' => route('boutique'),
                // C'est par ces metadonnees que le webhook saura quoi
                // crediter : le montant vient de notre configuration,
                // jamais du payload.
                'metadata' => [
                    'jetons' => (int) $choisie['jetons'],
                    'user_id' => $request->user()->id,
                ],
            ],
        );

        return Inertia::location($session->asStripeCheckoutSession()->url);
    }

    /** Le portail Stripe : factures, carte, resiliation en trois clics. */
    public function portail(Request $request): SymfonyResponse|RedirectResponse
    {
        if (! filled(config('cashier.secret')) || $request->user()->stripe_id === null) {
            return back()->with('erreur', 'Aucun abonnement à gérer pour l\'instant.');
        }

        return Inertia::location(
            $request->user()->billingPortalUrl(route('boutique')),
        );
    }
}
