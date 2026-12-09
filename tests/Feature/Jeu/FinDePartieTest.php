<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\CharacterStatus;
use App\Enums\ChronicleFate;
use App\Enums\SceneStatus;
use App\Enums\TurnStatus;
use App\Jobs\ConclurePartieJob;
use App\Mail\HistoireClose;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\ChronicleEntry;
use App\Models\Message;
use App\Models\Ruleset;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Gm\ConclusionPromptBuilder;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\CostGuard;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\CampaignService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;

/**
 * Une partie a une fin, et cette fin s'ecrit.
 *
 * Le statut `terminee` existait depuis le debut et n'etait jamais pose par
 * personne : une partie n'avait aucun moyen de s'achever, donc la Chronique
 * n'avait aucun moment pour se remplir.
 *
 * Deux chemins mènent ici, et c'est le meme job : l'hote clot la table, ou
 * la table se clot d'elle-meme, quand un personnage meurt dans une partie a
 * deux et qu'il ne reste plus d'histoire a jouer.
 */
beforeEach(function (): void {
    $this->mj = new FakeNarrationProvider;
    app()->instance(NarrationProvider::class, $this->mj);

    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->hote = User::factory()->create(['name' => 'Cedric']);
    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::EnCours,
        'session_started_at' => now(),
    ]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => SceneStatus::EnCours,
    ]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'status' => TurnStatus::Ouvert,
    ]);

    $this->pjHote = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        'name' => 'Baldor',
    ]);

    $this->pjJoueur = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);
});

/*
|--------------------------------------------------------------------------
| Qui peut clore
|--------------------------------------------------------------------------
*/

it('laisse l hote mettre un terme a la partie', function (): void {
    Bus::fake([ConclurePartieJob::class]);

    $this->actingAs($this->hote)
        ->post(route('parties.terminer', $this->partie), ['motif' => 'La campagne est finie.'])
        ->assertRedirect();

    Bus::assertDispatched(
        ConclurePartieJob::class,
        fn (ConclurePartieJob $job) => str_contains($job->motif, 'La campagne est finie.'),
    );
});

/**
 * Clore la table met fin a l'histoire de TOUT LE MONDE, et declenche un
 * appel facture. Ce n'est pas une decision de joueur.
 */
it('refuse a un joueur de mettre un terme a la partie', function (): void {
    Bus::fake([ConclurePartieJob::class]);

    $this->actingAs($this->joueur)
        ->post(route('parties.terminer', $this->partie))
        ->assertForbidden();

    Bus::assertNotDispatched(ConclurePartieJob::class);
});

/**
 * Rien ne s'est passe : il n'y a pas d'histoire a conclure, et payer un
 * epilogue sur une table vide n'aurait aucun sens.
 */
it('clot une partie en brouillon sans payer d epilogue', function (): void {
    Bus::fake([ConclurePartieJob::class]);

    $this->partie->update(['status' => CampaignStatus::Brouillon]);

    app(CampaignService::class)->terminer($this->partie, 'Abandon.');

    expect($this->partie->fresh()->status)->toBe(CampaignStatus::Terminee);

    Bus::assertNotDispatched(ConclurePartieJob::class);
});

it('dit a la salle que l epilogue s ecrit, puis que c est fini', function (): void {
    Bus::fake([ConclurePartieJob::class]);

    // Le clic pose le marqueur : entre lui et l'epilogue rendu, l'hote
    // doit VOIR que son geste a pris, comme pour l'ouverture.
    $this->actingAs($this->hote)
        ->post(route('parties.terminer', $this->partie), ['motif' => 'Fin.']);

    expect($this->partie->fresh()->conclusion_requested_at)->not->toBeNull();

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('partie.conclusionEnCours', true));

    // Et le job, quel que soit son chemin, le releve en fermant.
    $this->mj->repondra(narration: 'Fin du voyage.');

    (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    $partie = $this->partie->fresh();

    expect($partie->conclusion_requested_at)->toBeNull()
        ->and($partie->status)->toBe(CampaignStatus::Terminee);
});

/*
|--------------------------------------------------------------------------
| L'epilogue
|--------------------------------------------------------------------------
*/

it('ecrit l epilogue, ferme le tour, la scene et la partie', function (): void {
    $this->mj->repondra(
        narration: '',
        cloture: [
            'narration' => 'La neige recouvrit le col, et nul ne reparla jamais de la compagnie.',
            'chronique' => [
                [
                    'personnage' => 'Elwen',
                    'faits' => 'Elle a brule le pont de Tharbad pour couvrir la retraite.',
                    'changements_du_monde' => 'Le pont de Tharbad n\'existe plus.',
                    'sort' => 'mort',
                ],
            ],
        ],
    );

    Mail::fake();

    (new ConclurePartieJob($this->partie->id, 'L\'hote met un terme a la partie.'))
        ->handle(
            app(ConclusionPromptBuilder::class),
            app(CostGuard::class),
            $this->mj,
        );

    $this->partie->refresh();

    // L'epilogue arrive apres un dernier appel, parfois une minute apres
    // que l'hote a ferme la table : sans courriel, les autres ne le
    // lisent jamais.
    Mail::assertQueued(HistoireClose::class, function ($courriel) {
        expect($courriel->lienLivre)->toContain('/livre');

        return true;
    });

    expect($this->partie->status)->toBe(CampaignStatus::Terminee)
        ->and($this->tour->fresh()->status)->toBe(TurnStatus::Resolu)
        ->and($this->scene->fresh()->status)->toBe(SceneStatus::Terminee)
        ->and(Message::where('campaign_id', $this->partie->id)->latest('id')->value('content'))
        ->toContain('La neige recouvrit le col');
});

it('mesure l epilogue comme n importe quel autre appel', function (): void {
    $this->mj->repondra(cloture: ['narration' => 'Fin.', 'chronique' => []]);

    (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    expect(AiCall::where('purpose', 'conclusion')->count())->toBe(1);
});

/**
 * Un second epilogue serait un second appel pour une fin qui existe deja.
 */
it('ne conclut jamais deux fois la meme partie', function (): void {
    $this->mj->repondra(cloture: ['narration' => 'Fin.', 'chronique' => []]);

    $conclure = fn () => (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    $conclure();
    $conclure();

    expect(AiCall::where('purpose', 'conclusion')->count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| La table joue tant qu'il reste un vivant
|--------------------------------------------------------------------------
*/

/**
 * La partie continue avec les survivants, quelle que soit la taille de la
 * table : le joueur dont le personnage meurt reste spectateur, il n'est
 * simplement plus attendu au tour. A deux comme a cinq.
 */
it('continue la partie quand il reste un survivant', function (): void {
    $rapport = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Elwen', 'pv' => 0, 'raison' => 'Une fleche.'],
        ],
    ]);

    expect($rapport['conclusion'])->toBeNull()
        ->and($this->pjJoueur->fresh()->status)->toBe(CharacterStatus::Mort);
});

/**
 * C'est quand plus personne n'est vivant que le MJ conclut tout de suite,
 * plutot que d'ouvrir un tour sur une table de disparus.
 */
it('acheve la partie quand plus aucun personnage n est vivant', function (): void {
    $rapport = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Elwen', 'pv' => 0, 'raison' => 'Une fleche.'],
            ['personnage' => 'Baldor', 'pv' => 0, 'raison' => 'L\'eboulement.'],
        ],
    ]);

    expect($rapport['conclusion'])->toContain('Elwen')
        ->and($rapport['conclusion'])->toContain('Baldor')
        ->and($this->pjJoueur->fresh()->status)->toBe(CharacterStatus::Mort)
        ->and($this->pjHote->fresh()->status)->toBe(CharacterStatus::Mort);
});

/**
 * Un personnage perdu dans l'Ombre (section 20) ne compte pas parmi les
 * vivants : un mort et un perdu, c'est une table sans histoire a jouer.
 */
it('acheve la partie quand le dernier vivant passe a l Ombre', function (): void {
    $this->pjHote->forceFill(['status' => CharacterStatus::Mort])->save();

    $fiche = $this->pjJoueur->sheet;
    $fiche['ombre_lumiere'] = -8;
    $this->pjJoueur->forceFill(['sheet' => $fiche])->save();

    $rapport = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Elwen', 'ombre_lumiere' => -3, 'raison' => 'Elle a livre le village aux Orques.'],
        ],
    ]);

    expect($this->pjJoueur->fresh()->status)->toBe(CharacterStatus::Perdu)
        ->and($rapport['conclusion'])->toContain('Elwen');
});

it('ne met fin a rien quand la table compte encore des vivants', function (): void {
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => User::factory()->create()->id,
        'name' => 'Thorne',
    ]);

    $rapport = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Elwen', 'pv' => 0],
        ],
    ]);

    expect($rapport['conclusion'])->toBeNull();
});

it('ne met fin a rien quand personne ne meurt', function (): void {
    $rapport = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Elwen', 'pv' => 3],
        ],
    ]);

    expect($rapport['conclusion'])->toBeNull();
});

/*
|--------------------------------------------------------------------------
| La Chronique
|--------------------------------------------------------------------------
*/

it('prepare une entree de Chronique par personnage, en brouillon', function (): void {
    $this->mj->repondra(cloture: [
        'narration' => 'Fin.',
        'chronique' => [[
            'personnage' => 'Elwen',
            'faits' => 'Elle a brule le pont de Tharbad.',
            'changements_du_monde' => 'Le pont de Tharbad n\'existe plus.',
            'sort' => 'mort',
        ]],
    ]);

    (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    $elwen = ChronicleEntry::where('character_id', $this->pjJoueur->id)->first();

    expect(ChronicleEntry::count())->toBe(2)
        ->and($elwen->acts)->toContain('pont de Tharbad')
        ->and($elwen->world_changes)->toContain('n\'existe plus')
        ->and($elwen->fate)->toBe(ChronicleFate::Mort)
        // Rien n'entre dans la Chronique sans l'accord du joueur.
        ->and($elwen->published)->toBeFalse();
});

/**
 * Le statut de la fiche l'emporte sur ce que le MJ a ecrit : un personnage
 * mort ne revient pas parce que l'epilogue l'a oublie.
 */
it('ne ressuscite personne dans la Chronique', function (): void {
    $this->pjJoueur->update(['status' => CharacterStatus::Mort]);

    // L'entree a ete creee au moment de la mort, en brouillon : c'est le
    // flux reel. Sans elle, l'absence vaudrait refus du joueur et la
    // conclusion ne recreerait rien.
    ChronicleEntry::factory()->create([
        'character_id' => $this->pjJoueur->id,
        'campaign_id' => $this->partie->id,
        'name' => 'Elwen',
        'fate' => ChronicleFate::Mort,
        'published' => false,
    ]);

    $this->mj->repondra(cloture: [
        'narration' => 'Fin.',
        'chronique' => [[
            'personnage' => 'Elwen',
            'faits' => 'Elle rentra chez elle.',
            'sort' => 'vivant',
        ]],
    ]);

    (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    expect(ChronicleEntry::where('character_id', $this->pjJoueur->id)->value('fate'))
        ->toBe(ChronicleFate::Mort);
});

it('laisse le joueur confirmer son entree', function (): void {
    ChronicleEntry::factory()->create([
        'character_id' => $this->pjJoueur->id,
        'campaign_id' => $this->partie->id,
        'name' => 'Elwen',
        'published' => false,
    ]);

    $this->actingAs($this->joueur)
        ->post(route('parties.chronique', $this->partie), ['confirme' => true])
        ->assertRedirect();

    expect(ChronicleEntry::where('character_id', $this->pjJoueur->id)->value('published'))
        ->toBeTrue();
});

/**
 * La reponse du joueur etait non : laisser le texte en base ferait peser la
 * decision sur le prochain qui ouvrirait l'administration.
 */
it('efface l entree qu un joueur refuse', function (): void {
    ChronicleEntry::factory()->create([
        'character_id' => $this->pjJoueur->id,
        'campaign_id' => $this->partie->id,
        'published' => false,
    ]);

    $this->actingAs($this->joueur)
        ->post(route('parties.chronique', $this->partie), ['confirme' => false])
        ->assertRedirect();

    expect(ChronicleEntry::count())->toBe(0);
});

/**
 * Il n'existe aucun chemin vers l'entree d'un autre, pas meme pour l'hote.
 */
it('ne laisse personne confirmer l entree d un autre', function (): void {
    ChronicleEntry::factory()->create([
        'character_id' => $this->pjJoueur->id,
        'campaign_id' => $this->partie->id,
        'published' => false,
    ]);

    $this->actingAs($this->hote)
        ->post(route('parties.chronique', $this->partie), ['confirme' => true]);

    expect(ChronicleEntry::where('character_id', $this->pjJoueur->id)->value('published'))
        ->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Ce que la partie suivante en garde
|--------------------------------------------------------------------------
*/

it('recopie la Chronique publiee dans l univers d une nouvelle partie', function (): void {
    ChronicleEntry::factory()->create([
        'name' => 'Elwen',
        'acts' => 'Elle a brule le pont de Tharbad.',
        'world_changes' => 'Le pont de Tharbad n\'existe plus.',
        'published' => true,
    ]);

    ChronicleEntry::factory()->create([
        'name' => 'Baldor',
        'acts' => 'Il a trahi le roi.',
        'published' => false,
    ]);

    $nouvelle = app(CampaignService::class)->creer($this->hote, [
        'title' => 'Une autre histoire',
        'world_prompt' => 'Ton sombre.',
    ]);

    expect($nouvelle->world_prompt)
        ->toContain('Ton sombre.')
        ->toContain('pont de Tharbad')
        // Un brouillon n'a pas ete confirme : il n'existe pour personne.
        ->not->toContain('trahi le roi');
});

/**
 * La Chronique vit dans le `world_prompt`, donc dans le bloc systeme, donc
 * dans le prefixe mis en cache : payee une fois a l'ecriture du cache, et
 * zero token par tour. C'est toute la raison de la recopier a la creation
 * plutot que de l'assembler a chaque tour.
 */
it('place la Chronique dans le bloc mis en cache, pas dans le tour', function (): void {
    ChronicleEntry::factory()->create([
        'name' => 'Elwen',
        'acts' => 'Elle a brule le pont de Tharbad.',
        'published' => true,
    ]);

    $nouvelle = app(CampaignService::class)->creer($this->hote, [
        'title' => 'Une autre histoire',
    ]);

    $systeme = app(ContextBuilder::class)
        ->blocSystemePublic($nouvelle);

    expect($systeme)->toContain('pont de Tharbad');
});

/**
 * Deux conclusions concurrentes (l'hote qui clot pendant qu'une mort
 * collective conclut d'elle-meme) paieraient deux epilogues : la
 * reclamation atomique ne laisse passer que la premiere.
 */
it('ne paie pas un second epilogue pendant qu un premier s ecrit', function (): void {
    $this->partie->forceFill(['conclusion_claimed_at' => now()])->save();

    $this->mj->repondra(cloture: ['narration' => 'Fin.', 'chronique' => []]);

    (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    expect(AiCall::where('purpose', 'conclusion')->count())->toBe(0)
        ->and($this->partie->fresh()->status)->toBe(CampaignStatus::EnCours);
});

it('ferme aussi un tour reste en resolution', function (): void {
    // Sans cela, la conclusion laissait derriere elle un tour verrouille
    // que plus rien ne pouvait rendre.
    $this->tour->forceFill([
        'status' => TurnStatus::EnResolution,
        'lock_token' => 'abc',
    ])->save();

    $this->mj->repondra(cloture: ['narration' => 'Fin.', 'chronique' => []]);

    (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    $tour = $this->tour->fresh();

    expect($tour->status)->toBe(TurnStatus::Resolu)
        ->and($tour->lock_token)->toBeNull();
});

/**
 * La decision du joueur l'emporte sur l'epilogue : une entree confirmee ne
 * se reecrit pas et ne se depublie pas, une entree refusee (donc effacee)
 * ne se recree pas.
 */
it('ne touche pas une entree de Chronique deja confirmee', function (): void {
    ChronicleEntry::factory()->create([
        'character_id' => $this->pjJoueur->id,
        'campaign_id' => $this->partie->id,
        'name' => 'Elwen',
        'acts' => 'Le texte que le joueur a confirme.',
        'published' => true,
    ]);

    $this->mj->repondra(cloture: [
        'narration' => 'Fin.',
        'chronique' => [[
            'personnage' => 'Elwen',
            'faits' => 'Une autre version.',
        ]],
    ]);

    (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    $entree = ChronicleEntry::where('character_id', $this->pjJoueur->id)->sole();

    expect($entree->acts)->toBe('Le texte que le joueur a confirme.')
        ->and($entree->published)->toBeTrue();
});

it('ne recree pas l entree d un mort qui l avait refusee', function (): void {
    // Refuser EFFACE l'entree : la reponse du joueur etait non. L'entree
    // creee a la mort a disparu, la conclusion ne repose pas la question.
    $this->pjJoueur->update(['status' => CharacterStatus::Mort]);

    $this->mj->repondra(cloture: ['narration' => 'Fin.', 'chronique' => []]);

    (new ConclurePartieJob($this->partie->id, 'Fin.'))->handle(
        app(ConclusionPromptBuilder::class),
        app(CostGuard::class),
        $this->mj,
    );

    expect(ChronicleEntry::where('character_id', $this->pjJoueur->id)->exists())->toBeFalse()
        // Le survivant, lui, a bien la sienne.
        ->and(ChronicleEntry::where('character_id', $this->pjHote->id)->exists())->toBeTrue();
});
