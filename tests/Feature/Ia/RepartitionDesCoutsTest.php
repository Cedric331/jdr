<?php

declare(strict_types=1);

use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\CampaignRole;
use App\Models\AiCall;
use App\Models\Campaign;
use App\Models\CostAllocation;
use App\Models\User;
use App\Services\Gm\RepartitionDesCouts;

/**
 * Qui doit quoi, appel par appel.
 *
 * Le projet se destine a devenir commercial : l'hote paie, ou la table
 * partage. La rotation des cles API a ete chiffree et ecartee (78 % de
 * l'entree d'un tour vient du cache, qui est PAR CLE) : une seule cle
 * appelle, ce registre repartit.
 */
beforeEach(function (): void {
    $this->hote = User::factory()->create();
    $this->partie = Campaign::factory()->create(['owner_id' => $this->hote->id]);

    $this->partie->members()->attach($this->hote->id, [
        'role' => CampaignRole::Hote->value, 'active' => true,
    ]);

    $this->joueurs = User::factory()->count(2)->create();

    foreach ($this->joueurs as $joueur) {
        $this->partie->members()->attach($joueur->id, [
            'role' => CampaignRole::Joueur->value, 'active' => true,
        ]);
    }

    $this->service = app(RepartitionDesCouts::class);
});

function appelFacture(Campaign $partie, float $cout): AiCall
{
    return AiCall::create([
        'campaign_id' => $partie->id,
        'provider' => 'anthropic',
        'model' => 'claude-opus-5-5',
        'purpose' => AiPurpose::Narration,
        'cost_usd' => $cout,
        'status' => AiCallStatus::Ok,
    ]);
}

it('impute tout a l hote par defaut', function (): void {
    $this->service->repartir(appelFacture($this->partie, 0.18));

    $parts = CostAllocation::all();

    expect($parts)->toHaveCount(1)
        ->and($parts[0]->user_id)->toBe($this->hote->id)
        ->and((float) $parts[0]->amount_usd)->toBe(0.18)
        ->and($parts[0]->mode)->toBe('hote');
});

it('partage a parts egales entre les joueurs actifs', function (): void {
    $this->partie->update(['settings' => [
        ...Campaign::REGLAGES_PAR_DEFAUT, 'paiement' => 'partage',
    ]]);

    $this->service->repartir(appelFacture($this->partie, 0.18));

    $parts = CostAllocation::all();

    expect($parts)->toHaveCount(3)
        ->and($parts->pluck('user_id')->sort()->values()->all())
        ->toBe(collect([$this->hote->id, ...$this->joueurs->pluck('id')])->sort()->values()->all());
});

/**
 * LA SOMME DES PARTS VAUT EXACTEMENT LA FACTURE. 0,10 $ en trois ne fait
 * pas trois tiers exacts a six decimales : le reste va a l'hote, et
 * sur-arrondir chaque part ferait payer a la table plus que la facture.
 */
it('fait tomber les parts juste, le reste a l hote', function (): void {
    $this->partie->update(['settings' => [
        ...Campaign::REGLAGES_PAR_DEFAUT, 'paiement' => 'partage',
    ]]);

    $this->service->repartir(appelFacture($this->partie, 0.10));

    $parts = CostAllocation::all();
    $total = $parts->sum(fn ($p) => (float) $p->amount_usd);

    expect(round($total, 6))->toBe(0.10)
        ->and((float) $parts->firstWhere('user_id', $this->hote->id)->amount_usd)
        ->toBeGreaterThanOrEqual((float) $parts->firstWhere('user_id', $this->joueurs[0]->id)->amount_usd);
});

/** Un joueur parti ne doit rien sur les tours joues apres son depart. */
it('ne fait pas payer un joueur inactif', function (): void {
    $this->partie->update(['settings' => [
        ...Campaign::REGLAGES_PAR_DEFAUT, 'paiement' => 'partage',
    ]]);
    $this->partie->members()->updateExistingPivot($this->joueurs[0]->id, ['active' => false]);

    $this->service->repartir(appelFacture($this->partie, 0.20));

    expect(CostAllocation::pluck('user_id')->all())
        ->not->toContain($this->joueurs[0]->id)
        ->and(CostAllocation::count())->toBe(2);
});

/**
 * Idempotent : un re-solde (echec facture puis relance) REMPLACE les parts
 * au lieu de les additionner. Une double ecriture ferait payer deux fois.
 */
it('remplace les parts au lieu de les additionner', function (): void {
    $appel = appelFacture($this->partie, 0.18);

    $this->service->repartir($appel);
    $this->service->repartir($appel);

    expect(CostAllocation::count())->toBe(1)
        ->and((float) CostAllocation::sum('amount_usd'))->toBe(0.18);
});

it('n ecrit rien pour un appel gratuit ou hors partie', function (): void {
    $this->service->repartir(appelFacture($this->partie, 0.0));

    $horsPartie = AiCall::create([
        'provider' => 'anthropic', 'model' => 'claude-haiku-4-5',
        'purpose' => AiPurpose::Compactage, 'cost_usd' => 0.01,
        'status' => AiCallStatus::Ok,
    ]);
    $this->service->repartir($horsPartie);

    expect(CostAllocation::count())->toBe(0);
});

/**
 * Le reglage peut changer en cours de partie : la part deja ecrite garde
 * le mode de SON appel, l'ecriture comptable ne se reinterprete pas.
 */
it('fige le mode au moment de l appel', function (): void {
    $this->service->repartir(appelFacture($this->partie, 0.05));

    $this->partie->update(['settings' => [
        ...Campaign::REGLAGES_PAR_DEFAUT, 'paiement' => 'partage',
    ]]);
    $this->service->repartir(appelFacture($this->partie->fresh(), 0.06));

    expect(CostAllocation::where('mode', 'hote')->count())->toBe(1)
        ->and(CostAllocation::where('mode', 'partage')->count())->toBe(3);
});
