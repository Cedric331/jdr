<?php

declare(strict_types=1);

namespace App\Services\Economie;

use App\Models\AiCall;
use App\Models\AppSetting;
use App\Models\Campaign;
use App\Models\JetonMouvement;
use App\Models\User;
use App\Services\Jeu\MessageService;
use Illuminate\Support\Facades\DB;

/**
 * La bourse de jetons d'un compte (decisions du 9 decembre 2026).
 *
 * Deux poches, et l'ordre de consommation n'est pas un detail : l'enveloppe
 * du MOIS se vide d'abord, parce qu'elle expire au renouvellement ; les
 * jetons de RECHARGE, payes en plus, restent et passent en dernier. Sinon
 * on acheterait une recharge pour bruler des jetons qui allaient expirer.
 *
 * Chaque mouvement est consigne au grand livre (`jeton_mouvements`) : un
 * solde qu'on ne peut pas expliquer ligne a ligne est un litige client
 * qu'on ne peut pas trancher.
 *
 * Toutes les ecritures verrouillent la ligne du compte : les debits
 * partent des jobs de la file, et deux tours resolus dans la meme seconde
 * ne doivent pas se marcher dessus.
 */
class Bourse
{
    public function __construct(
        private readonly MessageService $messages,
    ) {}

    /** L'interrupteur global : coupe, rien n'est facture a personne. */
    public static function active(): bool
    {
        return AppSetting::actif('economie_active', false);
    }

    public function solde(User $joueur): int
    {
        return (int) $joueur->jetons_mois + (int) $joueur->jetons_recharge;
    }

    public function peutPayer(User $joueur, int $prix): bool
    {
        return $this->solde($joueur) >= $prix;
    }

    /** L'essai gratuit, credite une seule fois, a la creation du compte. */
    public function crediterEssai(User $joueur): void
    {
        $jetons = (int) config('jdr.economie.jetons_offerts_inscription', 30);

        if ($jetons <= 0) {
            return;
        }

        DB::transaction(function () use ($joueur, $jetons): void {
            $compte = User::query()->lockForUpdate()->findOrFail($joueur->id);

            $compte->forceFill([
                'jetons_mois' => (int) $compte->jetons_mois + $jetons,
                'jetons_dotation' => $jetons,
            ])->save();

            JetonMouvement::create([
                'user_id' => $compte->id,
                'delta' => $jetons,
                'poche' => 'mois',
                'motif' => 'essai',
            ]);
        });

        $joueur->refresh();
    }

    /**
     * Le renouvellement mensuel REMPLACE l'enveloppe, il ne s'y ajoute pas :
     * les jetons du mois ne se reportent pas (regle n° 1 de la bourse, une
     * enveloppe qui s'accumule devient une dette). L'expiration de ce qui
     * restait est consignee au grand livre, pour que le solde s'explique.
     */
    public function crediterMensualite(
        User $joueur,
        int $jetons,
        string $motif = 'abonnement',
        ?string $reference = null,
    ): void {
        if ($this->dejaCredite($reference)) {
            return;
        }

        DB::transaction(function () use ($joueur, $jetons, $motif, $reference): void {
            $compte = User::query()->lockForUpdate()->findOrFail($joueur->id);

            $restant = (int) $compte->jetons_mois;

            if ($restant > 0) {
                JetonMouvement::create([
                    'user_id' => $compte->id,
                    'delta' => -$restant,
                    'poche' => 'mois',
                    'motif' => 'expiration',
                ]);
            }

            JetonMouvement::create([
                'user_id' => $compte->id,
                'delta' => $jetons,
                'poche' => 'mois',
                'motif' => $motif,
                'reference' => $reference,
            ]);

            $compte->forceFill([
                'jetons_mois' => $jetons,
                'jetons_dotation' => $jetons,
                'jetons_alerte_envoyee_at' => null,
            ])->save();
        });

        $joueur->refresh();
    }

    /** Les jetons payes en plus : ils restent, et se consomment en dernier. */
    public function crediterRecharge(
        User $joueur,
        int $jetons,
        string $motif = 'recharge',
        ?string $reference = null,
    ): void {
        if ($this->dejaCredite($reference)) {
            return;
        }

        DB::transaction(function () use ($joueur, $jetons, $motif, $reference): void {
            $compte = User::query()->lockForUpdate()->findOrFail($joueur->id);

            $compte->forceFill([
                'jetons_recharge' => (int) $compte->jetons_recharge + $jetons,
                // Le solde remonte : un prochain passage sous le seuil
                // merite un nouvel avertissement.
                'jetons_alerte_envoyee_at' => null,
            ])->save();

            JetonMouvement::create([
                'user_id' => $compte->id,
                'delta' => $jetons,
                'poche' => 'recharge',
                'motif' => $motif,
                'reference' => $reference,
            ]);
        });

        $joueur->refresh();
    }

    /**
     * Stripe rejoue ses webhooks tant qu'on ne repond pas 200 : la
     * reference (facture ou session de paiement) rend le credit
     * idempotent. Un credit sans reference (essai, geste d'administration)
     * ne passe pas par ici.
     */
    private function dejaCredite(?string $reference): bool
    {
        return $reference !== null
            && JetonMouvement::query()->where('reference', $reference)->exists();
    }

    /**
     * Debite un geste abouti : le mois d'abord, la recharge ensuite.
     *
     * Le solde ne descend jamais sous zero : l'autorisation se joue AVANT
     * l'appel (CostGuard), et si une course entre deux jobs fait passer un
     * geste de trop, on encaisse l'ecart plutot que d'inventer une dette.
     */
    public function debiter(User $joueur, int $prix, ?Campaign $campagne = null, ?AiCall $appel = null): void
    {
        if ($prix <= 0) {
            return;
        }

        DB::transaction(function () use ($joueur, $prix, $campagne, $appel): void {
            $compte = User::query()->lockForUpdate()->findOrFail($joueur->id);

            $surLeMois = min($prix, (int) $compte->jetons_mois);
            $surLaRecharge = min($prix - $surLeMois, (int) $compte->jetons_recharge);

            $compte->forceFill([
                'jetons_mois' => (int) $compte->jetons_mois - $surLeMois,
                'jetons_recharge' => (int) $compte->jetons_recharge - $surLaRecharge,
            ])->save();

            foreach ([['mois', $surLeMois], ['recharge', $surLaRecharge]] as [$poche, $montant]) {
                if ($montant > 0) {
                    JetonMouvement::create([
                        'user_id' => $compte->id,
                        'delta' => -$montant,
                        'poche' => $poche,
                        'motif' => 'debit',
                        'campaign_id' => $campagne?->id,
                        'ai_call_id' => $appel?->id,
                    ]);
                }
            }
        });

        $joueur->refresh();

        if ($campagne !== null) {
            $this->avertirSiBasse($joueur, $campagne);
        }
    }

    /**
     * L'avertissement des 80 % : une fois par cycle, dans la salle, quand
     * il reste moins du cinquieme de la derniere dotation. Il repart apres
     * un renouvellement ou une recharge, jamais deux fois de suite.
     */
    private function avertirSiBasse(User $joueur, Campaign $campagne): void
    {
        if ($joueur->jetons_alerte_envoyee_at !== null) {
            return;
        }

        $dotation = (int) $joueur->jetons_dotation;

        if ($dotation <= 0) {
            return;
        }

        $pourcent = (int) config('jdr.economie.alerte_restant_pourcent', 20);
        $seuil = (int) ceil($dotation * $pourcent / 100);
        $solde = $this->solde($joueur);

        if ($solde > $seuil) {
            return;
        }

        $joueur->forceFill(['jetons_alerte_envoyee_at' => now()])->save();

        $this->messages->systeme(
            $campagne,
            "La bourse de la table descend : il reste {$solde} tours. "
            .'La boutique permet de recharger, et l\'abonnement se renouvelle à sa date anniversaire.',
        );
    }
}
