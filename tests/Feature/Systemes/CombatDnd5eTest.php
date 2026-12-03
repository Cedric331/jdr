<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Enums\CharacterStatus;
use App\Enums\SheetStatus;
use App\Jobs\ResoudreTourJob;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\DiceRoll;
use App\Models\User;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\CostGuard;
use App\Services\Gm\MemoryCompactor;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\MessageService;
use App\Services\Jeu\TurnService;
use App\Services\Rules\PackImporter;
use App\Systemes\Registre;

/**
 * LE critere de la phase C : un combat complet se resout sans que le MJ
 * calcule un seul modificateur.
 *
 * Ce test parcourt le vrai moteur, du job de resolution a la fiche ecrite
 * en base, sans jamais toucher l'API. Le faux MJ ne declare que des FAITS :
 * « il lance ce de », « il tombe a zero », « il depense un emplacement »,
 * « ils se reposent ». Tout le reste est verifie comme etant le travail du
 * serveur.
 *
 * Ce que ce test ne peut pas prouver : que le vrai modele se comporte comme
 * le faux. Cela demande une cle, et c'est la seule chose qui reste.
 */
beforeEach(function (): void {
    $this->mj = new FakeNarrationProvider;
    app()->instance(NarrationProvider::class, $this->mj);

    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $regles = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-combat',
        label: 'Pack combat',
        systeme: 'dnd5e',
    );

    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => $regles->id,
        'session_started_at' => now(),
    ]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);

    $fiche = [
        'race' => 'Haut-elfe',
        'classe' => 'Magicien',
        'niveau' => 3,
        'de_de_vie' => 6,
        'caracteristiques' => [
            'force' => 8, 'dexterite' => 14, 'constitution' => 14,
            'intelligence' => 16, 'sagesse' => 12, 'charisme' => 10,
        ],
        'pv' => ['actuels' => 17, 'max' => 17, 'temporaires' => 0],
        'ca' => 12,
        'des_de_vie' => ['face' => 6, 'total' => 3, 'restants' => 3],
        'etats' => [],
        'epuisement' => 0,
        'maitrises' => [
            'sauvegardes' => ['intelligence', 'sagesse'],
            'competences' => ['arcanes', 'histoire'],
        ],
        'sorts' => [
            'caracteristique' => 'intelligence',
            'mineurs' => ['Lumière'],
            'prepares' => ['Boule de feu'],
            'emplacements' => [
                1 => ['max' => 4, 'restants' => 4],
                2 => ['max' => 2, 'restants' => 2],
            ],
        ],
    ];

    // La ligne d'etat est ecrite par le JEU, comme en production : c'est
    // elle que le MJ relit a chaque tour, et la fabriquer a la main ici
    // ferait verifier autre chose que ce qui se passe vraiment.
    $this->magicienne = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
        'status' => CharacterStatus::Vivant,
        'sheet_status' => SheetStatus::Prete,
        'sheet' => $fiche,
        'compact_line' => app(Registre::class)
            ->pourLaPartie($this->partie)
            ->ligneDEtat('Elwen', $fiche),
    ]);
});

function resoudreLeTourDnd(Campaign $partie, FakeNarrationProvider $mj): void
{
    $tour = app(TurnService::class)->ouvrir($partie);

    app(MessageService::class)->poster(
        $partie, $partie->members()->first(), 'Je lance une boule de feu.',
    );

    (new ResoudreTourJob($tour->id))->handle(
        app(TurnService::class),
        app(ContextBuilder::class),
        app(CostGuard::class),
        app(ToolRegistry::class),
        app(TurnOutcomeApplier::class),
        $mj,
        app(MemoryCompactor::class),
    );
}

/**
 * Le MJ demande un jet avec AVANTAGE. Il ne choisit pas lui-meme quel de
 * garder, il n'additionne rien : il passe l'expression, et le serveur rend
 * les deux des, celui qu'il garde et celui qu'il ecarte.
 */
it('resout un jet avec avantage sans que le MJ garde un de lui-meme', function (): void {
    $this->mj
        ->demanderaLOutil('lancer_des', [
            'expression' => '2d20kh1+5',
            'difficulte' => 15,
            'personnage' => 'Elwen',
            'raison' => 'Jet d attaque du gobelin, avec avantage',
        ])
        ->repondra(cloture: ['narration' => 'Le trait part.']);

    resoudreLeTourDnd($this->partie, $this->mj);

    $jet = DiceRoll::latest('id')->first();

    expect($jet)->not->toBeNull()
        ->and($jet->expression)->toBe('2d20kh1+5')
        // Un seul de GARDE, un ECARTE, et le total vient du garde.
        ->and($jet->results[0]['resultats'])->toHaveCount(1)
        ->and($jet->results[0]['retires'])->toHaveCount(1)
        ->and($jet->results[0]['resultats'][0])
        ->toBeGreaterThanOrEqual($jet->results[0]['retires'][0])
        ->and($jet->total)->toBe($jet->results[0]['resultats'][0] + 5);
});

/**
 * Le MJ declare CE QUI ARRIVE : des degats, un emplacement depense, un
 * etat. Le serveur borne, decompte et verifie.
 */
it('applique degats, emplacement et etat sans aucun total renvoye par le MJ', function (): void {
    $this->mj->repondra(cloture: [
        'narration' => 'La boule de feu embrase la salle.',
        'modifications_personnages' => [[
            'personnage' => 'Elwen',
            // Le MJ dit les PV restants, pas une soustraction qu'il aurait
            // faite de tete sur un total d'un tour precedent.
            'pv' => 9,
            'emplacements_depenses' => [3 => 1, 2 => 1],
            'etats' => ['a-terre'],
            'raison' => 'Le souffle la projette au sol.',
        ]],
    ]);

    resoudreLeTourDnd($this->partie, $this->mj);

    $fiche = $this->magicienne->fresh()->sheet;

    expect($fiche['pv']['actuels'])->toBe(9)
        ->and($fiche['etats'])->toBe(['a-terre'])
        // Le rang 2 est decompte...
        ->and($fiche['sorts']['emplacements'][2]['restants'])->toBe(1)
        // ... et le rang 3, qu'elle n'a pas, est refuse sans rien casser.
        ->and($fiche['sorts']['emplacements'])->not->toHaveKey(3)
        ->and($fiche['sorts']['emplacements'][1]['restants'])->toBe(4);
});

/**
 * LA regle de ce jeu qu'il ne fallait pas transposer : a zero point de vie
 * un personnage de D&D tombe, il ne meurt pas.
 */
it('laisse vivante une magicienne tombee a zero', function (): void {
    $this->mj->repondra(cloture: [
        'narration' => 'Elle s effondre.',
        'modifications_personnages' => [[
            'personnage' => 'Elwen',
            'pv' => 0,
            'etats' => ['inconscient'],
            'jets_de_mort' => ['succes' => 0, 'echecs' => 1],
            'raison' => 'La masse du hobgobelin la cueille.',
        ]],
    ]);

    resoudreLeTourDnd($this->partie, $this->mj);

    $personnage = $this->magicienne->fresh();

    expect($personnage->status)->toBe(CharacterStatus::Vivant)
        ->and($personnage->sheet['pv']['actuels'])->toBe(0)
        // `toMatchArray` et non `toBe` : MySQL REORDONNE les cles d'une
        // colonne JSON, et comparer a l'identique ferait echouer ce test
        // sur l'ordre et non sur le contenu.
        ->and($personnage->sheet['jets_de_mort'])->toMatchArray(['succes' => 0, 'echecs' => 1])
        // Et la ligne d'etat rendue au MJ au tour suivant porte le compte :
        // sans elle, il ne saurait pas ou en est le mourant.
        ->and($personnage->compact_line)->toContain('mourant 0✓/1✗');
});

it('tue a la troisieme sauvegarde ratee, et pas avant', function (): void {
    $this->mj->repondra(cloture: [
        'narration' => 'Le souffle lui manque.',
        'modifications_personnages' => [[
            'personnage' => 'Elwen',
            'pv' => 0,
            'jets_de_mort' => ['succes' => 1, 'echecs' => 3],
            'raison' => 'Trois fois le dé la trahit.',
        ]],
    ]);

    resoudreLeTourDnd($this->partie, $this->mj);

    expect($this->magicienne->fresh()->status)->toBe(CharacterStatus::Mort);
});

/**
 * Le repos long est le calcul le plus mecanique du jeu, et celui que le MJ
 * oublie le plus volontiers. Il dit « ils dorment » ; le serveur rend tout.
 */
it('rend tout a un repos long sur la seule declaration du MJ', function (): void {
    $this->magicienne->forceFill(['sheet' => [
        ...$this->magicienne->sheet,
        'pv' => ['actuels' => 2, 'max' => 17, 'temporaires' => 4],
        'epuisement' => 2,
        'des_de_vie' => ['face' => 6, 'total' => 3, 'restants' => 0],
        'sorts' => [
            ...$this->magicienne->sheet['sorts'],
            'emplacements' => [
                1 => ['max' => 4, 'restants' => 0],
                2 => ['max' => 2, 'restants' => 0],
            ],
        ],
    ]])->save();

    $this->mj->repondra(cloture: [
        'narration' => 'La nuit passe sans alarme.',
        'modifications_personnages' => [[
            'personnage' => 'Elwen',
            'repos' => 'long',
            'raison' => 'Une nuit entiere a l abri.',
        ]],
    ]);

    resoudreLeTourDnd($this->partie, $this->mj);

    $fiche = $this->magicienne->fresh()->sheet;

    expect($fiche['pv']['actuels'])->toBe(17)
        ->and($fiche['pv']['temporaires'])->toBe(0)
        ->and($fiche['sorts']['emplacements'][1]['restants'])->toBe(4)
        ->and($fiche['sorts']['emplacements'][2]['restants'])->toBe(2)
        ->and($fiche['des_de_vie']['restants'])->toBe(1)
        ->and($fiche['epuisement'])->toBe(1);
});

/**
 * Et la preuve que le MJ n'a RIEN a calculer : ce qu'il a sous les yeux au
 * moment de decider contient deja ses sorts, en entier, et les chiffres
 * derives de la fiche.
 */
it('donne au MJ tout ce dont il a besoin avant qu il decide', function (): void {
    $this->mj->repondra(cloture: ['narration' => 'Le combat s engage.']);

    resoudreLeTourDnd($this->partie, $this->mj);

    $contexte = $this->mj->dernierContexte();
    $prompt = collect($contexte->blocs)->map(fn ($b) => $b->contenu)->implode("\n");

    expect($prompt)
        // Son sort prepare, en entier, sans aucune consultation.
        ->toContain('8d6 dégâts de feu')
        // Son sort mineur aussi.
        ->toContain('lumière vive dans un rayon de 6 mètres')
        // Et sa ligne d'etat, avec ses emplacements.
        ->toContain('empl. 1:4/4 2:2/2');

    // Aucun outil de lecture n'a ete appele : tout etait deja la.
    expect($this->mj->outilsDemandes ?? [])->toBe([]);
});
