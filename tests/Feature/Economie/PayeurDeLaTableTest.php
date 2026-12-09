<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Models\AppSetting;
use App\Models\Campaign;
use App\Models\JetonMouvement;
use App\Models\User;
use App\Services\Economie\Bourse;
use App\Services\Economie\PayeurDeLaTable;

/**
 * Qui paie les tours (9 decembre 2026).
 *
 * Au tour de role, le cout passe d'un joueur a l'autre et saute ceux qui
 * n'ont plus rien : la table joue tant qu'un seul peut payer. En mode
 * hote, il assume tout. La rotation ne garde aucun compteur, elle se
 * deduit du grand livre.
 */
beforeEach(function (): void {
    $this->payeur = app(PayeurDeLaTable::class);
    $this->bourse = app(Bourse::class);

    $this->hote = User::factory()->create(['name' => 'Aldric']);
    $this->joueur = User::factory()->create(['name' => 'Brenna']);
    $this->tiers = User::factory()->create(['name' => 'Cadoc']);

    $this->partie = Campaign::factory()->create(['owner_id' => $this->hote->id]);

    foreach ([$this->hote, $this->joueur, $this->tiers] as $membre) {
        $this->partie->members()->attach($membre->id, [
            'role' => $membre->is($this->hote)
                ? CampaignRole::Hote->value
                : CampaignRole::Joueur->value,
        ]);
    }
});

/** Note un debit au grand livre, comme le ferait un tour resolu. */
function aPaye(Campaign $partie, User $joueur): void
{
    app(Bourse::class)->debiter($joueur, 1, $partie);
}

it('fait tourner le cout d un joueur a l autre, dans l ordre', function (): void {
    foreach ([$this->hote, $this->joueur, $this->tiers] as $membre) {
        $this->bourse->crediterMensualite($membre, 10);
    }

    // Personne n'a encore paye : c'est le premier de la liste.
    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->hote->id);

    aPaye($this->partie, $this->hote);
    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->joueur->id);

    aPaye($this->partie, $this->joueur);
    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->tiers->id);

    // Et la boucle se referme sur le premier.
    aPaye($this->partie, $this->tiers);
    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->hote->id);
});

it('saute celui qui n a plus de quoi payer, sans arreter la table', function (): void {
    $this->bourse->crediterMensualite($this->hote, 10);
    // Brenna est a sec : son tour passe a Cadoc.
    $this->bourse->crediterMensualite($this->tiers, 10);

    aPaye($this->partie, $this->hote);

    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->tiers->id);
});

it('refuse quand plus personne ne peut payer', function (): void {
    expect($this->payeur->pour($this->partie, 1))->toBeNull();
});

it('ne fait payer que l hote en mode hote, meme si les autres ont des tours', function (): void {
    $this->partie->update([
        'settings' => [...$this->partie->settings, 'paiement' => 'hote'],
    ]);

    $this->bourse->crediterMensualite($this->joueur, 50);

    // L'hote n'a rien : la table s'arrete, les tours des autres ne sont
    // pas les siens.
    expect($this->payeur->pour($this->partie, 1))->toBeNull();

    $this->bourse->crediterMensualite($this->hote, 3);

    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->hote->id);

    // Et il paie encore au tour suivant : rien ne tourne.
    aPaye($this->partie, $this->hote);
    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->hote->id);
});

it('reprend la rotation au debut quand le dernier payeur a quitte la table', function (): void {
    foreach ([$this->hote, $this->joueur] as $membre) {
        $this->bourse->crediterMensualite($membre, 10);
    }

    aPaye($this->partie, $this->tiers);
    $this->partie->members()->detach($this->tiers->id);

    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->hote->id);
});

it('ne met jamais un administrateur dans la rotation', function (): void {
    $admin = User::factory()->admin()->create();
    $this->partie->members()->attach($admin->id, ['role' => CampaignRole::Joueur->value]);
    $this->bourse->crediterMensualite($admin, 100);
    $this->bourse->crediterMensualite($this->joueur, 10);

    // Le tour passe de l'hote a Brenna, jamais par l'administrateur.
    aPaye($this->partie, $this->hote);

    expect($this->payeur->pour($this->partie, 1)->id)->toBe($this->joueur->id);
});

it('dit a la table ce qu elle peut encore jouer, et qui paie', function (): void {
    $this->bourse->crediterMensualite($this->hote, 40);
    $this->bourse->crediterMensualite($this->joueur, 60);

    $etat = $this->payeur->etatDeLaTable($this->partie);

    expect($etat['mode'])->toBe('tour_de_role')
        ->and($etat['total'])->toBe(100)
        // Le prix vient du modele de la table, pas d'un chiffre en l'air.
        ->and($etat['prix'])->toBe($this->payeur->prixDuTour($this->partie))
        ->and($etat['prochain'])->toBe($this->hote->id);
});

it('ne designe personne quand un tour coute plus que la plus grosse bourse', function (): void {
    // Le prix est celui du MODELE de la table : une bourse de trois tours
    // ne paie pas un tour qui en coute dix.
    $this->bourse->crediterMensualite($this->hote, 3);
    $this->bourse->crediterMensualite($this->joueur, 3);

    $prix = $this->payeur->prixDuTour($this->partie);

    expect($prix)->toBeGreaterThan(3)
        ->and($this->payeur->pour($this->partie, $prix))->toBeNull()
        // Les bourses ne s'additionnent pas : un geste a UN payeur.
        ->and($this->payeur->etatDeLaTable($this->partie)['total'])->toBe(6);
});

it('montre a la table qui peut payer, et qui paie le prochain tour', function (): void {
    // Sans cette visibilite, le tour de role serait une mecanique
    // invisible : personne ne saurait quand recharger.
    AppSetting::query()->firstWhere('cle', 'economie_active')->update(['actif' => true]);

    $this->bourse->crediterMensualite($this->hote, 40);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('paiement.mode', 'tour_de_role')
            ->where('paiement.total', 40)
            ->where('paiement.prochain', $this->hote->id)
            // La bourse de chacun voyage avec la liste des joueurs.
            ->where('joueurs.0.tours', 40)
            ->where('joueurs.1.tours', 0));
});

it('ne montre aucune bourse quand la table n est pas facturee', function (): void {
    // Economie eteinte : pas une colonne de zeros a l'ecran.
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('paiement', null)
            ->where('joueurs.0.tours', null));
});

it('consigne au grand livre le joueur qui a paye, pas l hote', function (): void {
    $this->bourse->crediterMensualite($this->joueur, 5);

    $this->payeur->pour($this->partie, 1);
    aPaye($this->partie, $this->joueur);

    expect(JetonMouvement::where('campaign_id', $this->partie->id)
        ->where('motif', 'debit')->value('user_id'))->toBe($this->joueur->id)
        ->and($this->hote->fresh()->jetons_mois)->toBe(0);
});
