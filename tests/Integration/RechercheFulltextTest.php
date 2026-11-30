<?php

declare(strict_types=1);

use App\Models\JournalEntry;
use App\Models\RuleSection;
use App\Services\Rules\RulesImporter;

/**
 * La recherche FULLTEXT est le moteur de `consulter_regle` et de
 * `rechercher_journal`. Si elle ne marche pas, l'IA ne peut plus aller
 * chercher l'information : il faudrait tout injecter dans le prompt, et le
 * cout par tour exploserait.
 */
beforeEach(function (): void {
    $this->ruleset = app(RulesImporter::class)->importer(
        cheminRegles: 'docs/regles.md',
        cheminCorePrompt: 'database/data/core-prompt-terre-du-milieu.md',
    );
});

it('retrouve une regle par son sujet', function (string $terme, string $titreAttendu): void {
    $titres = RuleSection::query()
        ->where('ruleset_id', $this->ruleset->id)
        ->recherche($terme)
        ->pluck('title');

    expect($titres)->toContain($titreAttendu);
})->with([
    ['initiative', '4. Combat'],
    ['guérisseur', '5. Santé, survie et mort'],
    ['solidité', '7. Inventaire et équipement'],
    ['réputation', '9. Relations et réputation'],
]);

it('ne renvoie rien sur un terme absent', function (): void {
    $trouvees = RuleSection::query()
        ->where('ruleset_id', $this->ruleset->id)
        ->recherche('zzzzinexistant')
        ->get();

    expect($trouvees)->toBeEmpty();
});

it('ignore une recherche vide au lieu de tout renvoyer', function (): void {
    $total = RuleSection::query()->where('ruleset_id', $this->ruleset->id)->count();

    $trouvees = RuleSection::query()
        ->where('ruleset_id', $this->ruleset->id)
        ->recherche('   ')
        ->count();

    expect($trouvees)->toBe($total);
});

it('retrouve une entree de journal par son contenu', function (): void {
    JournalEntry::factory()->create([
        'type' => 'pnj',
        'key' => 'barliman',
        'title' => 'Prosper Poiredebeurré',
        'content' => 'Aubergiste du Poney Fringant, distrait mais honnête.',
    ]);

    $trouvees = JournalEntry::query()->recherche('aubergiste')->pluck('title');

    expect($trouvees)->toContain('Prosper Poiredebeurré');
});
