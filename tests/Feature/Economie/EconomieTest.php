<?php

declare(strict_types=1);

use App\Enums\AiCallStatus;
use App\Enums\AiUsage;
use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Jobs\ResoudreTourJob;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\AppSetting;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\JetonMouvement;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Economie\Bourse;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\CostGuard;
use App\Services\Gm\MemoryCompactor;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\TurnService;

/**
 * L'economie des abonnes (9 decembre 2026, docs/offres.md) : une bourse a
 * deux poches debitee a chaque geste abouti, le modele des abonnes impose
 * aux tables facturees, le refus a bourse vide, et l'exemption des tables
 * dont l'hote est administrateur.
 */
beforeEach(function (): void {
    $this->mj = new FakeNarrationProvider;
    app()->instance(NarrationProvider::class, $this->mj);

    // Le registre : un modele cher par defaut (celui de l'admin), et le
    // modele des abonnes, que la configuration designe.
    $this->modeleAdmin = AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(15, 75)
        ->create(['model_id' => 'opus-test', 'cout_jetons' => 25, 'min_cacheable_tokens' => 10]);

    $this->modeleAbonnes = AiModel::factory()
        ->pour(AiUsage::Narration)
        ->avecPrix(1, 5)
        ->create(['model_id' => 'haiku-abonnes', 'cout_jetons' => 1, 'min_cacheable_tokens' => 10]);

    config(['jdr.economie.modele_abonnes' => 'haiku-abonnes']);

    $this->bourse = app(Bourse::class);
});

/** Allume l'interrupteur global, comme le ferait la bascule Filament. */
function allumerLEconomie(): void
{
    AppSetting::query()->firstWhere('cle', 'economie_active')->update(['actif' => true]);
}

/** Une table prete a jouer un tour, avec son hote proprietaire. */
function tableFacturee(User $hote): array
{
    $joueur = User::factory()->create(['name' => 'Elwen']);

    $partie = Campaign::factory()->create([
        'owner_id' => $hote->id,
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
        'session_started_at' => now(),
    ]);
    $partie->members()->attach($hote->id, ['role' => CampaignRole::Hote->value]);
    $partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);

    Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $joueur->id,
        'name' => 'Elwen',
    ]);

    $tour = app(TurnService::class)->ouvrir($partie);

    app(MessageService::class)->poster($partie, $joueur, 'Je pousse la porte.');

    return [$partie, $tour, $joueur];
}

function resoudreLeTourFacture(int $turnId, FakeNarrationProvider $mj): void
{
    (new ResoudreTourJob($turnId))->handle(
        app(TurnService::class),
        app(ContextBuilder::class),
        app(CostGuard::class),
        app(ToolRegistry::class),
        app(TurnOutcomeApplier::class),
        $mj,
        app(MemoryCompactor::class),
    );
}

/*
|--------------------------------------------------------------------------
| La bourse elle-meme
|--------------------------------------------------------------------------
*/

it('debite le mois d abord, la recharge ensuite, et consigne chaque mouvement', function (): void {
    $joueur = User::factory()->create();
    $joueur->forceFill(['jetons_mois' => 2, 'jetons_recharge' => 5])->save();

    $this->bourse->debiter($joueur, 4);

    expect($joueur->jetons_mois)->toBe(0)
        ->and($joueur->jetons_recharge)->toBe(3)
        ->and((int) JetonMouvement::where('user_id', $joueur->id)->where('poche', 'mois')->sum('delta'))->toBe(-2)
        ->and((int) JetonMouvement::where('user_id', $joueur->id)->where('poche', 'recharge')->sum('delta'))->toBe(-2);
});

it('ne descend jamais sous zero, meme si une course laisse passer un geste de trop', function (): void {
    $joueur = User::factory()->create();
    $joueur->forceFill(['jetons_mois' => 1])->save();

    $this->bourse->debiter($joueur, 5);

    expect($this->bourse->solde($joueur))->toBe(0);
});

it('remplace l enveloppe du mois au renouvellement, et garde la recharge', function (): void {
    // Regle n° 1 de la bourse : les jetons du mois ne se reportent pas.
    $joueur = User::factory()->create();
    $joueur->forceFill(['jetons_mois' => 40, 'jetons_recharge' => 100])->save();

    $this->bourse->crediterMensualite($joueur, 350);

    expect($joueur->jetons_mois)->toBe(350)
        ->and($joueur->jetons_recharge)->toBe(100)
        ->and($joueur->jetons_dotation)->toBe(350)
        // L'expiration des 40 restants est au grand livre : le solde
        // s'explique ligne a ligne.
        ->and((int) JetonMouvement::where('user_id', $joueur->id)->where('motif', 'expiration')->sum('delta'))->toBe(-40);
});

it('credite l essai a l inscription, par les deux portes', function (): void {
    $this->post(route('inscription.ouverte.store'), [
        'name' => 'Baldric',
        'email' => 'baldric@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
        'cgu' => true,
        'age_minimum' => true,
    ]);

    $compte = User::firstWhere('email', 'baldric@exemple.fr');

    expect($compte->jetons_mois)->toBe(30)
        ->and($compte->jetons_dotation)->toBe(30)
        ->and(JetonMouvement::where('user_id', $compte->id)->where('motif', 'essai')->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| La table facturee
|--------------------------------------------------------------------------
*/

it('ne facture personne tant que l interrupteur est coupe', function (): void {
    $hote = User::factory()->create();
    $partie = Campaign::factory()->create(['owner_id' => $hote->id]);

    expect($partie->facturee())->toBeFalse()
        ->and($partie->modeleNarration()->model_id)->toBe('opus-test');
});

it('impose le modele des abonnes a une table facturee, meme si le reglage dit autre chose', function (): void {
    allumerLEconomie();

    $hote = User::factory()->create();
    $partie = Campaign::factory()->create([
        'owner_id' => $hote->id,
        'settings' => ['modele_narration' => 'opus-test'],
    ]);

    expect($partie->facturee())->toBeTrue()
        ->and($partie->modeleNarration()->model_id)->toBe('haiku-abonnes');
});

it('laisse le registre aux tables d un hote administrateur', function (): void {
    allumerLEconomie();

    $admin = User::factory()->create(['is_admin' => true]);
    $partie = Campaign::factory()->create(['owner_id' => $admin->id]);

    expect($partie->facturee())->toBeFalse()
        ->and($partie->modeleNarration()->model_id)->toBe('opus-test');
});

it('retombe sur le defaut du registre si le modele des abonnes est introuvable', function (): void {
    allumerLEconomie();
    config(['jdr.economie.modele_abonnes' => 'modele-fantome']);

    $hote = User::factory()->create();
    $partie = Campaign::factory()->create(['owner_id' => $hote->id]);

    // Le jeu ne se bloque jamais pour un identifiant mal recopie.
    expect($partie->modeleNarration()->model_id)->toBe('opus-test');
});

/*
|--------------------------------------------------------------------------
| Un tour de bout en bout
|--------------------------------------------------------------------------
*/

it('resout un tour facture : modele des abonnes, un jeton debite, grand livre renseigne', function (): void {
    allumerLEconomie();

    $hote = User::factory()->create();
    $this->bourse->crediterMensualite($hote, 30, motif: 'essai');

    [$partie, $tour] = tableFacturee($hote);

    $this->mj->repondra(narration: 'La porte cede.');

    resoudreLeTourFacture($tour->id, $this->mj);

    $appel = AiCall::where('status', AiCallStatus::Ok)->first();

    expect($appel->model)->toBe('haiku-abonnes')
        ->and($this->bourse->solde($hote->fresh()))->toBe(29);

    $debit = JetonMouvement::where('user_id', $hote->id)->where('motif', 'debit')->first();

    expect($debit)->not->toBeNull()
        ->and($debit->delta)->toBe(-1)
        ->and($debit->campaign_id)->toBe($partie->id)
        ->and($debit->ai_call_id)->toBe($appel->id);
});

it('ne debite rien sur la table d un administrateur', function (): void {
    allumerLEconomie();

    $admin = User::factory()->create(['is_admin' => true]);

    [, $tour] = tableFacturee($admin);

    $this->mj->repondra(narration: 'La porte cede.');

    resoudreLeTourFacture($tour->id, $this->mj);

    expect(JetonMouvement::count())->toBe(0)
        ->and(AiCall::where('status', AiCallStatus::Ok)->first()->model)->toBe('opus-test');
});

it('refuse le tour quand la bourse est vide, et le dit a la table', function (): void {
    allumerLEconomie();

    $hote = User::factory()->create();

    [$partie, $tour] = tableFacturee($hote);

    resoudreLeTourFacture($tour->id, $this->mj);

    $tour = $tour->fresh();

    // Au tour de role (le defaut), le refus parle de LA TABLE : dire
    // « la bourse de l'hote » ferait chercher au mauvais endroit.
    expect($tour->budget_refused_at)->not->toBeNull()
        ->and(AiCall::where('status', AiCallStatus::Refuse)->first()->error_payload['motif'])
        ->toContain('Plus personne à la table');

    // Le message systeme previent la table, et aucun appel n'est parti.
    expect($partie->messages()->where('author_type', AuthorType::Systeme)
        ->where('content', 'like', '%payer%')->exists())->toBeTrue()
        ->and(AiCall::where('status', AiCallStatus::Ok)->count())->toBe(0);
});

it('fait payer le tour par le joueur dont c est le tour, pas par l hote', function (): void {
    allumerLEconomie();

    $hote = User::factory()->create();

    [$partie, $tour, $joueur] = tableFacturee($hote);

    // L'hote est a sec, le joueur a de quoi : au tour de role, la table
    // joue quand meme, et c'est lui qui paie.
    $this->bourse->crediterMensualite($joueur, 10);

    $this->mj->repondra(narration: 'La porte cede.');

    resoudreLeTourFacture($tour->id, $this->mj);

    expect(AiCall::where('status', AiCallStatus::Ok)->count())->toBe(1)
        ->and($this->bourse->solde($joueur->fresh()))->toBe(9)
        ->and($this->bourse->solde($hote->fresh()))->toBe(0)
        ->and(JetonMouvement::where('motif', 'debit')->value('user_id'))->toBe($joueur->id);
});

it('avertit la table une seule fois quand il reste moins du cinquieme de la dotation', function (): void {
    allumerLEconomie();

    $hote = User::factory()->create();
    $this->bourse->crediterMensualite($hote, 30, motif: 'essai');
    // Descend le solde a 7 : le seuil de 20 % de 30 est a 6.
    $this->bourse->debiter($hote, 23);

    [$partie, $tour] = tableFacturee($hote);

    $this->mj->repondra(narration: 'La porte cede.');

    resoudreLeTourFacture($tour->id, $this->mj);

    // 7 - 1 = 6 : le seuil est franchi, l'avertissement part.
    $avertissements = $partie->messages()
        ->where('author_type', AuthorType::Systeme)
        ->where('content', 'like', '%il reste%');

    expect($avertissements->count())->toBe(1);

    // Un deuxieme tour ne le repete pas.
    $this->mj->repondra(narration: 'Le vent tombe.');
    resoudreLeTourFacture($partie->fresh()->tourCourant()->id, $this->mj);

    expect($avertissements->count())->toBe(1);
});
