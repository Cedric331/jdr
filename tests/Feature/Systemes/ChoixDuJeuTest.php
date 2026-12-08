<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\ChronicleEntry;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Jeu\CampaignService;
use App\Systemes\Registre;
use Tests\Support\SystemeAutreMonde;

/**
 * Le choix du jeu a la creation, et le cloisonnement qu'il entraine.
 *
 * Une partie n'herite pas d'un jeu par hasard : son hote le choisit, et ce
 * choix fige une version de regles pour toute la duree de la campagne.
 *
 * Le second systeme de ces tests reutilise l'implementation de la Terre du
 * Milieu sous une autre cle. Ce qui est verifie n'est pas ce qu'il contient,
 * c'est que le moteur SEPARE deux jeux : la seule chose qui franchissait la
 * frontiere d'une partie ne doit pas franchir celle d'un monde.
 */
beforeEach(function (): void {
    $this->hote = User::factory()->create();

    app(Registre::class)->enregistrer('autre-monde', SystemeAutreMonde::class);

    $this->regles = Ruleset::factory()->create([
        'slug' => 'terre-du-milieu',
        'systeme' => 'terre-du-milieu',
    ]);

    $this->autresRegles = Ruleset::factory()->create([
        'slug' => 'autre-monde',
        'systeme' => 'autre-monde',
        'label' => 'Autre Monde',
    ]);
});

/*
|--------------------------------------------------------------------------
| A3 : choisir un jeu, epingler une version
|--------------------------------------------------------------------------
*/

it('epingle la derniere version publiee du jeu demande', function (): void {
    $recente = Ruleset::factory()->create([
        'slug' => 'terre-du-milieu',
        'systeme' => 'terre-du-milieu',
        'published_at' => now()->addMinute(),
    ]);

    $partie = app(CampaignService::class)->creer($this->hote, [
        'title' => 'Une partie',
        'systeme' => 'terre-du-milieu',
    ]);

    expect($partie->ruleset_id)->toBe($recente->id)
        ->and(app(Registre::class)->pourLaPartie($partie)->cle())->toBe('terre-du-milieu');
});

it('cree la partie sur le jeu choisi, et pas sur le jeu par defaut', function (): void {
    $partie = app(CampaignService::class)->creer($this->hote, [
        'title' => 'Ailleurs',
        'systeme' => 'autre-monde',
    ]);

    expect($partie->ruleset_id)->toBe($this->autresRegles->id)
        ->and($partie->ruleset->systeme)->toBe('autre-monde');
});

/**
 * Une version nommee l'emporte : c'est le seul moyen de rejouer une
 * ancienne edition.
 */
it('laisse une version nommee l emporter sur le jeu', function (): void {
    $partie = app(CampaignService::class)->creer($this->hote, [
        'title' => 'Edition ancienne',
        'systeme' => 'autre-monde',
        'ruleset_id' => $this->regles->id,
    ]);

    expect($partie->ruleset_id)->toBe($this->regles->id);
});

/**
 * Le dire plutot que de creer une partie injouable : sans version publiee,
 * la table s'assierait devant des regles qui n'existent pas.
 */
it('refuse clairement un jeu sans aucune version publiee', function (): void {
    Ruleset::query()->where('systeme', 'autre-monde')->update(['published_at' => null]);

    expect(fn () => app(CampaignService::class)->creer($this->hote, [
        'title' => 'Sans regles',
        'systeme' => 'autre-monde',
    ]))->toThrow(RuntimeException::class, 'autre-monde');
});

it('ne propose a la creation que les jeux qui ont une version publiee', function (): void {
    Ruleset::query()->where('systeme', 'autre-monde')->update(['published_at' => null]);

    $reponse = $this->actingAs($this->hote)->get(route('parties.create'));

    $jeux = collect($reponse->viewData('page')['props']['jeux'])->pluck('cle')->all();

    expect($jeux)->toBe(['terre-du-milieu']);
});

/*
|--------------------------------------------------------------------------
| Le troisieme etat : reservee a l'administration
|--------------------------------------------------------------------------
|
| Decision du 8 decembre 2026 : la Terre du Milieu reste jouable par
| l'administrateur seul, le temps d'etudier la question des droits. Une
| version RESERVEE n'est ni publiee ni un brouillon : elle n'existe que
| pour un compte `is_admin`.
*/

it('cache un jeu reserve a un hote ordinaire, a l ecran comme a la creation', function (): void {
    Ruleset::query()->where('systeme', 'autre-monde')->update([
        'published_at' => null,
        'reserved_at' => now(),
    ]);

    $reponse = $this->actingAs($this->hote)->get(route('parties.create'));
    $jeux = collect($reponse->viewData('page')['props']['jeux'])->pluck('cle')->all();

    expect($jeux)->toBe(['terre-du-milieu']);

    // Le message ne distingue pas une version reservee d'un brouillon :
    // annoncer ce qu'on cache reviendrait a ne plus le cacher.
    expect(fn () => app(CampaignService::class)->creer($this->hote, [
        'title' => 'Interdit',
        'systeme' => 'autre-monde',
    ]))->toThrow(RuntimeException::class, 'autre-monde');
});

it('refuse a un hote ordinaire une version reservee nommee par son identifiant', function (): void {
    $reservee = Ruleset::factory()->reservee()->create([
        'slug' => 'autre-monde',
        'systeme' => 'autre-monde',
        'version' => 99,
    ]);

    expect(fn () => app(CampaignService::class)->creer($this->hote, [
        'title' => 'Interdit',
        'ruleset_id' => $reservee->id,
    ]))->toThrow(RuntimeException::class);
});

it('propose un jeu reserve a un administrateur, marque comme tel', function (): void {
    Ruleset::query()->where('systeme', 'autre-monde')->update([
        'published_at' => null,
        'reserved_at' => now(),
    ]);

    $admin = User::factory()->create(['is_admin' => true]);

    $reponse = $this->actingAs($admin)->get(route('parties.create'));
    $jeux = collect($reponse->viewData('page')['props']['jeux']);

    expect($jeux->pluck('cle')->all())->toBe(['terre-du-milieu', 'autre-monde'])
        ->and($jeux->firstWhere('cle', 'autre-monde')['reservee'])->toBeTrue()
        ->and($jeux->firstWhere('cle', 'terre-du-milieu')['reservee'])->toBeFalse();
});

it('laisse un administrateur creer une partie sur une version reservee', function (): void {
    Ruleset::query()->where('systeme', 'autre-monde')->update([
        'published_at' => null,
        'reserved_at' => now(),
    ]);

    $admin = User::factory()->create(['is_admin' => true]);

    $partie = app(CampaignService::class)->creer($admin, [
        'title' => 'La table de l\'auteur',
        'systeme' => 'autre-monde',
    ]);

    expect($partie->ruleset->systeme)->toBe('autre-monde')
        ->and($partie->ruleset->estReservee())->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| A5 : la Chronique ne franchit pas la frontiere d'un monde
|--------------------------------------------------------------------------
*/

/**
 * Le bloc de Chronique dit au MJ que ces faits sont ETABLIS. Recopier la
 * chute d'un Dunadan dans une campagne d'un autre monde ne serait pas un
 * detail d'ambiance : ce serait lui donner pour acquis un passe qui n'existe
 * pas la-bas.
 *
 * Verifie sur le PROMPT ASSEMBLE, et pas sur la requete : c'est ce que le
 * MJ lit qui compte.
 */
it('ne porte jamais la Chronique d un jeu dans le prompt d un autre', function (): void {
    ChronicleEntry::factory()->publiee()->create([
        'systeme' => 'terre-du-milieu',
        'name' => 'Elwen',
        'acts' => 'Elle a brule le pont de Tharbad.',
    ]);

    ChronicleEntry::factory()->publiee()->create([
        'systeme' => 'autre-monde',
        'name' => 'Sarkol',
        'acts' => 'Il a scelle la faille de Vermeil.',
    ]);

    $ailleurs = app(CampaignService::class)->creer($this->hote, [
        'title' => 'Ailleurs',
        'systeme' => 'autre-monde',
    ]);

    $bloc = app(ContextBuilder::class)->blocSystemePublic($ailleurs);

    expect($bloc)->toContain('faille de Vermeil')
        ->and($bloc)->not->toContain('pont de Tharbad');
});

it('inscrit le jeu sur l entree de Chronique a l ecriture', function (): void {
    $partie = Campaign::factory()->create(['ruleset_id' => $this->autresRegles->id]);

    expect(app(Registre::class)->pourLaPartie($partie)->cle())->toBe('autre-monde');
});

/**
 * Fige a l'ECRITURE : une campagne terminee ne doit pas voir son passe
 * changer parce que sa version de regles a bouge apres coup.
 */
it('ne relit pas le jeu d une entree deja ecrite', function (): void {
    $partie = Campaign::factory()->create(['ruleset_id' => $this->regles->id]);

    $entree = ChronicleEntry::factory()->publiee()->create([
        'campaign_id' => $partie->id,
        'systeme' => 'terre-du-milieu',
        'acts' => 'Elle a brule le pont de Tharbad.',
    ]);

    $partie->forceFill(['ruleset_id' => $this->autresRegles->id])->save();

    expect($entree->fresh()->systeme)->toBe('terre-du-milieu');

    $nouvelle = app(CampaignService::class)->creer($this->hote, [
        'title' => 'Encore ailleurs',
        'systeme' => 'autre-monde',
    ]);

    expect((string) $nouvelle->world_prompt)->not->toContain('pont de Tharbad');
});
