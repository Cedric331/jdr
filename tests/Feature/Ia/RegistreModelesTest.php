<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Models\AiModel;
use App\Models\AiPrice;
use App\Models\Campaign;
use Database\Seeders\AiModelSeeder;
use Database\Seeders\AiPriceSeeder;

/**
 * Les modeles se pilotent depuis la base, pas depuis le code.
 *
 * C'est ce qui permet de changer de modele ou d'en activer un moins cher
 * sans deploiement, et a CostGuard de le faire tout seul quand le budget
 * approche de sa limite.
 */
it('ne propose que les modeles actifs d un usage', function (): void {
    AiModel::factory()->pour(AiUsage::Narration)->create(['label' => 'Actif']);
    AiModel::factory()->pour(AiUsage::Narration)->inactif()->create(['label' => 'Eteint']);
    AiModel::factory()->pour(AiUsage::Resume)->create(['label' => 'Resumes']);

    $disponibles = AiModel::disponiblesPour(AiUsage::Narration)->pluck('label');

    expect($disponibles)->toContain('Actif')
        ->not->toContain('Eteint')
        ->not->toContain('Resumes');
});

/**
 * Le modele de narration et celui des resumes n'ont aucune raison d'etre le
 * premier de la meme liste : le defaut est explicite, pas positionnel.
 */
it('distingue le defaut de chaque usage', function (): void {
    $narration = AiModel::factory()
        ->pour(AiUsage::Narration, AiUsage::Resume)
        ->defautPour(AiUsage::Narration)
        ->create(['ordre' => 1]);

    $resume = AiModel::factory()
        ->pour(AiUsage::Resume, AiUsage::Narration)
        ->defautPour(AiUsage::Resume)
        ->create(['ordre' => 2]);

    expect(AiModel::defautPour(AiUsage::Narration)->id)->toBe($narration->id)
        ->and(AiModel::defautPour(AiUsage::Resume)->id)->toBe($resume->id);
});

it('retombe sur le premier modele quand aucun defaut n est designe', function (): void {
    // Les modeles sedimentes par les migrations portent desormais de vrais
    // defauts (Sonnet 5.5 en narration) : ce test parle du REPLI, il les
    // ecarte pour n'observer que les siens.
    AiModel::query()->update(['actif' => false]);

    $premier = AiModel::factory()->pour(AiUsage::Narration)->create(['ordre' => 1]);
    AiModel::factory()->pour(AiUsage::Narration)->create(['ordre' => 2]);

    expect(AiModel::defautPour(AiUsage::Narration)->id)->toBe($premier->id);
});

it('designe le modele actif le moins cher d un usage', function (): void {
    // Les modeles sedimentes par les migrations (Haiku 5.5 en tete, le
    // moins cher du vrai registre) fausseraient le classement : ce test ne
    // juge que ses propres gabarits.
    AiModel::query()->update(['actif' => false]);

    AiModel::factory()->pour(AiUsage::Narration)->avecPrix(3, 15)->create(['label' => 'Cher']);
    AiModel::factory()->pour(AiUsage::Narration)->avecPrix(1, 5)->create(['label' => 'Economique']);
    AiModel::factory()->pour(AiUsage::Narration)->avecPrix(0.1, 0.5)->inactif()->create(['label' => 'Eteint']);

    expect(AiModel::moinsCherPour(AiUsage::Narration)->label)->toBe('Economique');
});

/**
 * Un modele sans tarif connu ne doit jamais etre retenu comme « le moins
 * cher » : on ne sait pas ce qu'il coute.
 */
it('relegue un modele sans tarif connu', function (): void {
    // Les modeles sedimentes par les migrations (Haiku 5.5 en tete, le
    // moins cher du vrai registre) fausseraient le classement : ce test ne
    // juge que ses propres gabarits.
    AiModel::query()->update(['actif' => false]);

    AiModel::factory()->pour(AiUsage::Narration)->avecPrix(3, 15)->create(['label' => 'Tarife']);
    AiModel::factory()->pour(AiUsage::Narration)->create(['label' => 'Sans tarif']);

    expect(AiModel::moinsCherPour(AiUsage::Narration)->label)->toBe('Tarife');
});

it('laisse une partie imposer son modele', function (): void {
    AiModel::factory()->pour(AiUsage::Narration)->defautPour(AiUsage::Narration)
        ->create(['model_id' => 'par-defaut']);
    AiModel::factory()->pour(AiUsage::Narration)->create(['model_id' => 'choisi']);

    $partie = Campaign::factory()->create([
        'settings' => [...Campaign::REGLAGES_PAR_DEFAUT, 'modele_narration' => 'choisi'],
    ]);

    expect($partie->modeleNarration()->model_id)->toBe('choisi');
});

/**
 * Desactiver un modele dans Filament ne doit pas bloquer les parties qui
 * l'avaient choisi : elles retombent sur le defaut.
 */
it('retombe sur le defaut quand le modele choisi a ete desactive', function (): void {
    AiModel::factory()->pour(AiUsage::Narration)->defautPour(AiUsage::Narration)
        ->create(['model_id' => 'par-defaut']);
    AiModel::factory()->pour(AiUsage::Narration)->inactif()->create(['model_id' => 'retire']);

    $partie = Campaign::factory()->create([
        'settings' => [...Campaign::REGLAGES_PAR_DEFAUT, 'modele_narration' => 'retire'],
    ]);

    expect($partie->modeleNarration()->model_id)->toBe('par-defaut');
});

it('ignore un modele choisi pour un usage qu il ne sert pas', function (): void {
    AiModel::factory()->pour(AiUsage::Narration)->defautPour(AiUsage::Narration)
        ->create(['model_id' => 'narrateur']);
    AiModel::factory()->pour(AiUsage::Resume)->create(['model_id' => 'resumeur']);

    $partie = Campaign::factory()->create([
        'settings' => [...Campaign::REGLAGES_PAR_DEFAUT, 'modele_narration' => 'resumeur'],
    ]);

    expect($partie->modeleNarration()->model_id)->toBe('narrateur');
});

/**
 * Le piege du projet, inscrit en base plutot qu'en commentaire : si la
 * reflexion est active par defaut sur un modele, le fournisseur doit
 * l'eteindre explicitement, sinon chaque tour paie des tokens de reflexion
 * au prix de sortie.
 */
it('signale les modeles dont la reflexion doit etre eteinte explicitement', function (): void {
    $this->seed([AiPriceSeeder::class, AiModelSeeder::class]);

    $sonnet = AiModel::parIdentifiant('claude-sonnet-5');
    $haiku = AiModel::parIdentifiant('claude-haiku-4-5');

    expect($sonnet->reflexion_active_par_defaut)->toBeTrue()
        ->and($haiku->reflexion_active_par_defaut)->toBeFalse()
        ->and($sonnet->supporte_temperature)->toBeFalse();
});

it('porte le minimum cacheable propre a chaque modele', function (): void {
    $this->seed([AiPriceSeeder::class, AiModelSeeder::class]);

    // Le compactage Haiku ne beneficiera pas du cache : c'est normal et sans
    // consequence, ces jobs sont ponctuels.
    expect(AiModel::parIdentifiant('claude-sonnet-5')->min_cacheable_tokens)->toBe(1024)
        ->and(AiModel::parIdentifiant('claude-haiku-4-5')->min_cacheable_tokens)->toBe(4096);
});

/**
 * Le registre designait un gabarit nomme `image`, pose du temps ou le
 * module etait eteint, pendant que le `.env` faisait appeler le vrai
 * modele : le tarif etait cherche sous un identifiant qui n'avait jamais
 * servi, et douze images de production se sont comptees a 0,00 $. Un
 * modele sans tarif correspondant rend MUET le garde-fou du budget images,
 * qui additionne ce meme chiffre.
 *
 * Ce que ce test protege, ce n'est donc pas un modele precis : c'est que le
 * registre et la grille parlent du meme.
 */
it('chiffre le modele d images sous l identifiant qui sert vraiment', function (): void {
    $this->seed([AiPriceSeeder::class, AiModelSeeder::class]);

    $modele = AiModel::defautPour(AiUsage::Image);

    expect($modele)->not->toBeNull()
        ->and($modele->model_id)->toBe((string) config('jdr.images.modele'))
        ->and($modele->model_id)->not->toBe('image');

    $tarif = AiPrice::envigueur($modele->provider, $modele->model_id);

    expect($tarif)->not->toBeNull()
        ->and((float) $tarif->output_usd_per_mtok)->toBeGreaterThan(0.0);

    // Les deux interrupteurs restent la seule chose qui allume le module :
    // un modele present au registre n'a jamais suffi a generer une image.
    expect(config('jdr.images.enabled'))->toBeFalse();
});
