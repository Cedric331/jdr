<?php

declare(strict_types=1);

use App\Filament\Resources\Rulesets\RulesetResource;
use App\Models\Campaign;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Rules\RulesImporter;
use App\Services\Rules\RulesLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Importer des regles sans toucher au depot.
 *
 * Faire evoluer les regles demandait jusqu'ici de deposer un fichier dans
 * le projet puis de lancer une commande. Pour quelqu'un qui tient une
 * table, c'etait hors de portee.
 */
beforeEach(function (): void {
    Storage::fake('local');

    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->bibliotheque = app(RulesLibrary::class);
});

function markdownDeRegles(string $marqueur = 'initial'): string
{
    return <<<MD
    # Regles du jeu

    Un chapeau qui ne porte aucune regle.

    ## 1. Principes

    Le maitre du jeu applique les regles, {$marqueur}.

    ## 2. Creation du personnage

    Six d20, lances une seule fois.
    MD;
}

/*
|--------------------------------------------------------------------------
| Le dossier d'archives
|--------------------------------------------------------------------------
*/

it('range un fichier sous son nom d origine', function (): void {
    $chemin = $this->bibliotheque->ranger(
        UploadedFile::fake()->createWithContent('regles.md', markdownDeRegles()),
    );

    expect($chemin)->toBe('regles/regles.md');
    Storage::disk('local')->assertExists('regles/regles.md');
});

it('renomme au lieu d ecraser quand le nom est deja pris', function (): void {
    // Garder les noms d'origine permet de faire le menage a la main ; un
    // nom aleatoire rendrait le dossier illisible.
    $premier = $this->bibliotheque->ranger(
        UploadedFile::fake()->createWithContent('regles.md', 'premier'),
    );
    $second = $this->bibliotheque->ranger(
        UploadedFile::fake()->createWithContent('regles.md', 'second'),
    );
    $troisieme = $this->bibliotheque->ranger(
        UploadedFile::fake()->createWithContent('regles.md', 'troisieme'),
    );

    expect($premier)->toBe('regles/regles.md')
        ->and($second)->toBe('regles/regles-2.md')
        ->and($troisieme)->toBe('regles/regles-3.md')
        // Le premier n'a pas bouge.
        ->and($this->bibliotheque->lire($premier))->toBe('premier');
});

it('assainit un nom de fichier hostile', function (): void {
    $chemin = $this->bibliotheque->ranger(
        UploadedFile::fake()->createWithContent('../../etc/passwd.md', 'x'),
    );

    // Rien ne doit pouvoir sortir du dossier.
    expect($chemin)->toStartWith('regles/')
        ->and($chemin)->not->toContain('..');
});

it('garde tous les fichiers dans un seul dossier', function (): void {
    $this->bibliotheque->ranger(UploadedFile::fake()->createWithContent('a.md', 'a'));
    $this->bibliotheque->ranger(UploadedFile::fake()->createWithContent('b.md', 'b'));

    $inventaire = $this->bibliotheque->inventaire();

    expect($inventaire)->toHaveCount(2)
        ->and(collect($inventaire)->pluck('chemin')->every(
            fn (string $c) => str_starts_with($c, 'regles/'),
        ))->toBeTrue();
});

/*
|--------------------------------------------------------------------------
| L'import lui-meme
|--------------------------------------------------------------------------
*/

it('cree une version a partir du contenu televerse', function (): void {
    $ruleset = app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles(),
        corePrompt: 'Regles condensees pour le MJ.',
        slug: 'test-import',
        label: 'Test',
    );

    expect($ruleset->version)->toBe(1)
        ->and($ruleset->sections()->count())->toBe(2)
        ->and($ruleset->core_prompt)->toBe('Regles condensees pour le MJ.')
        ->and($ruleset->published_at)->not->toBeNull();
});

it('herite du prompt condense de la version precedente', function (): void {
    // On fait souvent evoluer les regles detaillees sans toucher au resume :
    // le reclamer a chaque import obligerait a le garder sous le coude.
    app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles('v1'),
        corePrompt: 'Le resume d origine.',
        slug: 'test-heritage',
        label: 'Test',
    );

    $v2 = app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles('v2'),
        corePrompt: null,
        slug: 'test-heritage',
        label: 'Test',
    );

    expect($v2->version)->toBe(2)
        ->and($v2->core_prompt)->toBe('Le resume d origine.');
});

it('refuse un premier import sans prompt condense', function (): void {
    expect(fn () => app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles(),
        corePrompt: null,
        slug: 'test-sans-resume',
        label: 'Test',
    ))->toThrow(RuntimeException::class);
});

it('refuse un document sans titres de niveau deux', function (): void {
    expect(fn () => app(RulesImporter::class)->importerDepuisContenu(
        regles: "# Titre\n\nDu texte, mais aucune section.",
        corePrompt: 'Resume.',
        slug: 'test-plat',
        label: 'Test',
    ))->toThrow(RuntimeException::class);
});

it('ne touche jamais a la version precedente', function (): void {
    $v1 = app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles('v1'),
        corePrompt: 'Resume v1.',
        slug: 'test-intact',
        label: 'Test',
    );

    $avant = $v1->sections()->pluck('content')->all();

    app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles('v2'),
        corePrompt: 'Resume v2.',
        slug: 'test-intact',
        label: 'Test',
    );

    expect($v1->fresh()->core_prompt)->toBe('Resume v1.')
        ->and($v1->fresh()->sections()->pluck('content')->all())->toBe($avant);
});

it('laisse une partie en cours sur sa version', function (): void {
    $v1 = app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles('v1'),
        corePrompt: 'Resume v1.',
        slug: 'test-epingle',
        label: 'Test',
    );

    $partie = Campaign::factory()->create(['ruleset_id' => $v1->id]);

    app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles('v2'),
        corePrompt: 'Resume v2.',
        slug: 'test-epingle',
        label: 'Test',
    );

    expect($partie->fresh()->ruleset_id)->toBe($v1->id)
        ->and($partie->fresh()->ruleset->version)->toBe(1);
});

it('cree une version en brouillon quand on ne publie pas', function (): void {
    $ruleset = app(RulesImporter::class)->importerDepuisContenu(
        regles: markdownDeRegles(),
        corePrompt: 'Resume.',
        slug: 'test-brouillon',
        label: 'Test',
        publier: false,
    );

    expect($ruleset->published_at)->toBeNull()
        // Une version non publiee n'est proposee a aucune partie.
        ->and(Ruleset::derniereVersion('test-brouillon'))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| L'ecran
|--------------------------------------------------------------------------
*/

it('ouvre la liste des versions a un administrateur', function (): void {
    Ruleset::factory()->create();

    $this->actingAs($this->admin)
        ->get(RulesetResource::getUrl('index'))
        ->assertOk();
});

/**
 * Une version se relit, elle ne se reecrit pas.
 *
 * Tout le projet repose la-dessus : un import cree une version et n'en
 * modifie jamais une. L'administration etait pourtant restee sur
 * l'echafaudage par defaut, qui laissait reecrire le prompt condense d'une
 * version deja jouee. Les parties qui y sont epinglees auraient change de
 * regles en silence, et leur prefixe cache aurait saute au tour suivant.
 */
it('n offre aucun moyen de reecrire une version', function (): void {
    $ruleset = Ruleset::factory()->create();

    expect(RulesetResource::canCreate())->toBeFalse()
        ->and(RulesetResource::canEdit($ruleset))->toBeFalse()
        ->and(array_keys(RulesetResource::getPages()))->toBe(['index', 'view']);
});

it('laisse relire une version sans la modifier', function (): void {
    $ruleset = Ruleset::factory()->create();

    $this->actingAs($this->admin)
        ->get(RulesetResource::getUrl('view', ['record' => $ruleset]))
        ->assertOk();
});
