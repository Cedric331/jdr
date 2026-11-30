<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\RuleSection;
use App\Models\Ruleset;
use App\Services\Rules\RulesImporter;

beforeEach(function (): void {
    $this->importeur = app(RulesImporter::class);
});

it('decoupe le document par titres de niveau 2', function (): void {
    $sections = $this->importeur->decouper(<<<'MD'
        # Regles du jeu

        Un chapeau qui ne porte aucune regle.

        ## 1. Principes du maitre du jeu

        Le MJ arbitre un monde impitoyable.

        ## 3. Systeme de jeu

        1d20 + caracteristique contre une difficulte.
        MD);

    expect($sections)->toHaveCount(2)
        ->and($sections[0]['slug'])->toBe('principes-du-maitre-du-jeu')
        ->and($sections[0]['title'])->toBe('1. Principes du maitre du jeu')
        ->and($sections[1]['slug'])->toBe('systeme-de-jeu');
});

it('retire le numero du slug pour qu une renumerotation ne casse rien', function (): void {
    $sections = $this->importeur->decouper("## 7. Inventaire et equipement\n\nContenu.");

    // Le titre garde son numero, le slug non : c'est lui qui sert de
    // reference stable a l'outil consulter_regle.
    expect($sections[0]['slug'])->toBe('inventaire-et-equipement')
        ->and($sections[0]['title'])->toBe('7. Inventaire et equipement');
});

it('ignore les sections vides', function (): void {
    $sections = $this->importeur->decouper("## Vide\n\n## Pleine\n\nDu contenu.");

    expect($sections)->toHaveCount(1)
        ->and($sections[0]['title'])->toBe('Pleine');
});

it('importe les regles du jeu sans appeler l API', function (): void {
    $ruleset = $this->importeur->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );

    expect($ruleset->version)->toBe(1)
        ->and($ruleset->sections)->toHaveCount(15)
        ->and($ruleset->published_at)->not->toBeNull()
        ->and($ruleset->core_prompt)->toContain('lancer_des')
        ->and($ruleset->core_prompt)->toContain('cloturer_tour');
});

/**
 * Le core_prompt est paye a CHAQUE tour. S'il gonfle, tous les tours
 * coutent plus cher : ce test est un garde-fou de budget, pas de style.
 */
it('garde les regles condensees sous le plafond de tokens', function (): void {
    $ruleset = $this->importeur->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );

    // Ce plafond a ete releve de 2 000 a 3 500 le jour ou l'estimateur a
    // ete recale sur une mesure reelle. Le texte des regles condensees n'a
    // pas change : c'est notre facon de le compter qui etait fausse de
    // 37 %. Le bloc systeme pese donc plus que prevu, mais il est mis en
    // cache : il n'est paye plein tarif qu'a la premiere requete d'une
    // fenetre, pas a chaque tour.
    expect($ruleset->core_prompt_tokens)
        ->toBeGreaterThan(1500)   // en dessous, on a perdu des regles
        ->toBeLessThan(3500);     // au-dessus, l'ecriture en cache devient chere
});

/**
 * Le gros des regles ne doit JAMAIS etre injecte : il vit derriere
 * `consulter_regle`. Ce test verifie que le rapport reste franc.
 */
it('laisse l essentiel des regles derriere un outil plutot que dans le prompt', function (): void {
    $ruleset = $this->importeur->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );

    $detail = (int) $ruleset->sections()->sum('token_count');

    expect($detail)->toBeGreaterThan(2 * $ruleset->core_prompt_tokens);
});

it('cree une nouvelle version au lieu d ecraser l existante', function (): void {
    $v1 = $this->importeur->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );
    $v2 = $this->importeur->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );

    expect($v2->version)->toBe(2)
        ->and($v2->parent_id)->toBe($v1->id)
        ->and(Ruleset::query()->where('slug', 'terre-du-milieu')->count())->toBe(2)
        ->and(RuleSection::query()->where('ruleset_id', $v1->id)->count())->toBe(15);
});

/**
 * Le coeur de la decision : une partie en cours ne bouge pas quand les
 * regles evoluent.
 */
it('laisse une partie en cours accrochee a sa version de regles', function (): void {
    $v1 = $this->importeur->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );

    $partie = Campaign::factory()->create(['ruleset_id' => $v1->id]);

    $v2 = $this->importeur->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );

    expect($partie->fresh()->ruleset_id)->toBe($v1->id)
        ->and($partie->fresh()->ruleset->version)->toBe(1)
        ->and($v1->versionPlusRecente()?->id)->toBe($v2->id);
});

it('signale une version non publiee comme indisponible', function (): void {
    $this->importeur->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
        publier: false,
    );

    expect(Ruleset::derniereVersion('terre-du-milieu'))->toBeNull();
});

it('echoue clairement sur un fichier introuvable', function (): void {
    $this->importeur->importer(
        cheminRegles: 'docs/inexistant.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );
})->throws(RuntimeException::class, 'introuvable');
