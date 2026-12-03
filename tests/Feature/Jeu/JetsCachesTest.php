<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Enums\SceneStatus;
use App\Events\DiceRolled;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\DiceRoll;
use App\Models\Ruleset;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Dice\DiceRoller;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\Tools\LancerDes;
use App\Services\Gm\TurnOutcomeApplier;
use App\Systemes\Registre;
use Illuminate\Support\Facades\Event;

/**
 * Le jet cache de la section 16.
 *
 * Pour tout ce que le personnage ne peut pas savoir, le MJ lance en secret.
 * Sans cela, demander un jet revenait a annoncer qu'il se passait quelque
 * chose, et un echec prouvait qu'il n'y avait rien : l'information fuyait
 * par les regles elles-memes.
 *
 * Ce qui separe ce secret d'une triche, c'est que la table finit TOUJOURS
 * par voir le de et la difficulte. C'est ce que ces tests verifient.
 */
beforeEach(function (): void {
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
    ]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => SceneStatus::EnCours,
    ]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
    ]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
    ]);

    $this->outil = new LancerDes(new DiceRoller, app(Registre::class));
});

it('ne diffuse pas un jet cache a la table', function (): void {
    Event::fake([DiceRolled::class]);

    $resultat = $this->outil->executer(
        ['expression' => '1d20+5', 'difficulte' => 25, 'cache' => true],
        $this->partie,
    );

    // Diffuser puis masquer a l'ecran ne servirait a rien : le jet serait
    // deja lisible dans la console du navigateur.
    Event::assertNotDispatched(DiceRolled::class);

    expect($resultat['cache'])->toBeTrue()
        ->and(DiceRoll::find($resultat['id'])->secret)->toBeTrue();
});

it('diffuse un jet ordinaire, comme avant', function (): void {
    Event::fake([DiceRolled::class]);

    $this->outil->executer(['expression' => '1d20+5'], $this->partie);

    Event::assertDispatched(DiceRolled::class);
});

it('tient un jet cache hors de la salle tant qu il n est pas revele', function (): void {
    $cache = DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'secret' => true,
    ]);

    $visible = DiceRoll::factory()->create(['campaign_id' => $this->partie->id]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->has('jets', 1));

    $cache->reveler();

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->has('jets', 2));

    expect($visible->fresh()->revealed_at)->toBeNull();
});

it('rappelle au MJ les jets qu il n a pas encore montres', function (): void {
    DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'secret' => true,
        'expression' => '1d20+3',
        'total' => 18,
        'difficulty' => 25,
        'reason' => 'Le garde remarque-t-il la bourse coupee',
    ]);

    $contexte = app(ContextBuilder::class)->construire($this->tour->fresh());
    $assemble = collect($contexte->blocs)->map->contenu->implode("\n");

    // Sans ce rappel, le MJ ne reverrait jamais ses propres secrets : le
    // resultat d'un jet n'existe que dans le tour ou il a ete demande.
    expect($assemble)->toContain('Jets caches non reveles')
        ->and($assemble)->toContain('Le garde remarque-t-il la bourse coupee');
});

it('ne rappelle rien quand aucun jet n est en attente', function (): void {
    DiceRoll::factory()->create(['campaign_id' => $this->partie->id]);

    $contexte = app(ContextBuilder::class)->construire($this->tour->fresh());
    $assemble = collect($contexte->blocs)->map->contenu->implode("\n");

    // Vide, le bloc ne coute pas un token : c'est le cas le plus frequent.
    expect($assemble)->not->toContain('Jets caches non reveles');
});

/*
|--------------------------------------------------------------------------
| La revelation
|--------------------------------------------------------------------------
|
| C'est elle qui separe un jet cache d'un jet truque : la table finit
| TOUJOURS par voir le de et la difficulte, et peut verifier que rien n'a
| ete arrange. Sans cela, la section 1 serait violee, qui exige que tous les
| jets soient affiches.
*/

it('montre un jet quand le MJ le revele', function (): void {
    Event::fake([DiceRolled::class]);

    $jet = DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'secret' => true,
    ]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'jets_reveles' => [$jet->id],
    ]);

    expect($jet->fresh()->revealed_at)->not->toBeNull();

    // Le jet entre dans le fil MAINTENANT : la table doit le voir arriver.
    Event::assertDispatched(DiceRolled::class);
});

/**
 * La fin de scene ne solde plus rien (section 16, amendee).
 *
 * Un jet se revele quand il PRODUIT un effet, « meme si cela arrive des
 * scenes ou des jours plus tard », et « un jet qui ne produit aucun effet
 * visible peut rester secret ». Un suiveur repere au tour trois n'avait
 * aucune raison d'etre devoile parce que la scene s'achevait, alors qu'il
 * frappera la semaine prochaine : la revelation forcee desamorcait la
 * menace qu'elle devait servir.
 */
it('laisse un jet cache traverser la fin de scene', function (): void {
    $enAttente = DiceRoll::factory()->count(3)->create([
        'campaign_id' => $this->partie->id,
        'secret' => true,
    ]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'fin_de_scene' => true,
    ]);

    foreach ($enAttente as $jet) {
        expect($jet->fresh()->revealed_at)->toBeNull();
    }
});

it('rappelle au MJ les plus recents, et compte les autres', function (): void {
    // Sans solde de fin de scene, ils s'accumulent : le rappel est borne,
    // sinon une vieille campagne trainerait cent lignes a chaque tour.
    DiceRoll::factory()->count(45)->create([
        'campaign_id' => $this->partie->id,
        'secret' => true,
    ]);

    $contexte = app(ContextBuilder::class)->construire($this->tour->fresh());
    $assemble = collect($contexte->blocs)->map->contenu->implode("\n");

    expect($assemble)->toContain('plus 5 plus anciens')
        // Les 40 derniers sont rendus : le plus ancien du lot, pas les cinq
        // qui dorment derriere.
        ->and(substr_count($assemble, "\n- #"))->toBe(40);
});

it('ne revele pas deux fois le meme jet', function (): void {
    Event::fake([DiceRolled::class]);

    $jet = DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'secret' => true,
    ]);

    $jet->reveler();
    Event::fake([DiceRolled::class]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'jets_reveles' => [$jet->id],
    ]);

    // Rediffuser un jet deja visible le ferait apparaitre deux fois.
    Event::assertNotDispatched(DiceRolled::class);
});
