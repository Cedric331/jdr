<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CharacterKind;
use App\Enums\SheetStatus;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Services\Gm\ConclusionPromptBuilder;
use App\Services\Gm\ScenePromptBuilder;
use App\Services\Gm\SheetPromptBuilder;
use App\Services\Gm\ToolRegistry;
use App\Services\Rules\PackImporter;
use App\Systemes\Registre;

/**
 * Le moteur ne doit plus parler la langue d'un seul jeu.
 *
 * Ces fuites ne faisaient rien echouer : elles produisaient des prompts
 * COHERENTS EN APPARENCE et faux au fond. Le MJ de D&D recevait la consigne
 * de batir un personnage de Tolkien, avec un schema de sortie qui reclamait
 * une race et une classe ; il repondait a la question qu'on lui posait.
 *
 * Rien dans une suite de tests ne le signalait, parce que rien ne cassait.
 * D'ou ce fichier : il compte les mots.
 */
beforeEach(function (): void {
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->reglesDnd = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-cloison',
        label: 'Pack cloison',
        systeme: 'dnd5e',
    );
});

function partieDe(string $systeme, ?Ruleset $regles = null): Campaign
{
    return Campaign::factory()->create([
        'ruleset_id' => ($regles ?? Ruleset::factory()->create())->id,
    ]);
}

function pjDe(Campaign $partie, array $fiche, string $nom = 'Thalin'): Character
{
    return Character::factory()->create([
        'campaign_id' => $partie->id,
        'name' => $nom,
        'kind' => CharacterKind::Pj,
        'sheet_status' => SheetStatus::Prete,
        'sheet' => $fiche,
    ]);
}

/*
|--------------------------------------------------------------------------
| La consigne de creation
|--------------------------------------------------------------------------
*/

/**
 * LE defaut que ce lot ferme : la consigne de creation etait ecrite dans le
 * moteur, et elle parlait de peuples, d'origines et de barre d'ame.
 */
it('ne dit pas un mot de Tolkien dans un prompt de creation D&D', function (): void {
    $partie = partieDe('dnd5e', $this->reglesDnd);

    $personnage = Character::factory()->enAttente()->create([
        'campaign_id' => $partie->id,
        'creation_answers' => ['race' => 'Nain', 'classe' => 'Guerrier'],
        'creation_roll' => ['valeurs' => [15, 14, 13, 12, 10, 8]],
    ]);

    $prompt = collect(app(SheetPromptBuilder::class)->construire($personnage)->blocs)
        ->map(fn ($b) => $b->contenu)
        ->implode("\n");

    expect($prompt)
        ->toContain('race')
        ->toContain('classe')
        ->toContain('de_de_vie')
        ->and(mb_strtolower($prompt))
        ->not->toContain('peuple')
        ->not->toContain('terre du milieu')
        ->not->toContain('statut social')
        ->not->toContain('barre');
});

/**
 * Une fiche reelle d'occultiste portait trois sorts inventes sur cinq :
 * aucun n'avait d'infobulle, et le joueur jouait des noms muets. La regle
 * des noms exacts couvrait les aptitudes et l'equipement, pas les sorts.
 */
it('exige des sorts du pack, nommes a la lettre', function (): void {
    $partie = partieDe('dnd5e', $this->reglesDnd);

    $personnage = Character::factory()->enAttente()->create([
        'campaign_id' => $partie->id,
        'creation_answers' => ['race' => 'Humain', 'classe' => 'Occultiste'],
        'creation_roll' => ['valeurs' => [15, 14, 13, 12, 10, 8]],
    ]);

    $contexte = app(SheetPromptBuilder::class)->construire($personnage);

    $prompt = collect($contexte->blocs)->map(fn ($b) => $b->contenu)->implode("\n");

    expect($prompt)->toContain('MEME REGLE POUR LES SORTS')
        ->and(json_encode($contexte->outils))->toContain('Noms EXACTS de sorts du pack');
});

it('garde a la Terre du Milieu toute sa consigne de creation', function (): void {
    $partie = partieDe('terre-du-milieu');

    $personnage = Character::factory()->enAttente()->create([
        'campaign_id' => $partie->id,
        'creation_answers' => ['peuple' => 'Nain', 'role' => 'forgeron'],
        'creation_roll' => ['valeurs' => [15, 14, 13, 12, 10, 8], 'fortune' => 42],
    ]);

    $prompt = collect(app(SheetPromptBuilder::class)->construire($personnage)->blocs)
        ->map(fn ($b) => $b->contenu)
        ->implode("\n");

    expect($prompt)
        ->toContain('bonus de peuple')
        ->toContain('Ombre et Lumiere')
        ->toContain('statut social')
        ->toContain('42 pieces d\'argent')
        ->toContain('15, 14, 13, 12, 10, 8')
        // Et ce qui ne depend d'aucun jeu est toujours la.
        ->toContain('rendre_fiche')
        ->toContain('tiret cadratin');
});

/*
|--------------------------------------------------------------------------
| L'argent
|--------------------------------------------------------------------------
*/

/**
 * `argent_pa` etait ecrit dans le schema GENERIQUE de `cloturer_tour` : un
 * jeu qui compte en pieces d'or n'avait aucun moyen de noter ce que la
 * table gagne.
 */
it('compte l argent dans la monnaie de chaque jeu', function (): void {
    $champs = fn (Campaign $p) => array_keys(
        app(ToolRegistry::class)->definitionCloture($p)['input_schema']['properties']['modifications_personnages']['items']['properties']
    );

    expect($champs(partieDe('terre-du-milieu')))
        ->toContain('argent_pa')->not->toContain('argent_po');

    expect($champs(partieDe('dnd5e', $this->reglesDnd)))
        ->toContain('argent_po')->not->toContain('argent_pa');
});

/*
|--------------------------------------------------------------------------
| Qui sont ces gens
|--------------------------------------------------------------------------
*/

/**
 * La presentation des PJ etait ecrite dans le moteur, en peuple et en
 * origine : le MJ de D&D ouvrait sa scene sur des inconnus.
 */
it('presente les personnages dans les mots de leur jeu', function (): void {
    $dnd = partieDe('dnd5e', $this->reglesDnd);
    pjDe($dnd, [
        'race' => 'Nain', 'sous_race' => 'Nain des collines',
        'classe' => 'Guerrier', 'niveau' => 3,
    ]);

    $ouverture = collect(app(ScenePromptBuilder::class)->construire($dnd)->blocs)
        ->map(fn ($b) => $b->contenu)->implode("\n");

    expect($ouverture)->toContain('Nain (Nain des collines) Guerrier niveau 3');

    $tolkien = partieDe('terre-du-milieu');
    pjDe($tolkien, ['peuple' => 'Homme', 'role' => 'Rôdeur', 'origine' => 'Bree'], 'Elwen');

    $ouvertureTolkien = collect(app(ScenePromptBuilder::class)->construire($tolkien)->blocs)
        ->map(fn ($b) => $b->contenu)->implode("\n");

    expect($ouvertureTolkien)->toContain('Homme Rôdeur de Bree');
});

it('presente les personnages de la meme facon dans l epilogue', function (): void {
    $dnd = partieDe('dnd5e', $this->reglesDnd);
    pjDe($dnd, ['race' => 'Elfe', 'classe' => 'Magicien', 'niveau' => 5]);

    $epilogue = collect(app(ConclusionPromptBuilder::class)->construire($dnd, 'fin')->blocs)
        ->map(fn ($b) => $b->contenu)->implode("\n");

    expect($epilogue)->toContain('Elfe Magicien niveau 5');
});

/*
|--------------------------------------------------------------------------
| La ligne d'etat de repli
|--------------------------------------------------------------------------
*/

/**
 * Elle etait ecrite en PV, XP et pieces d'argent : sur une fiche de D&D, le
 * MJ lisait « 0 pa » et aucune classe d'armure.
 */
it('ecrit la ligne de repli avec celle du jeu', function (): void {
    $dnd = partieDe('dnd5e', $this->reglesDnd);

    $pj = pjDe($dnd, [
        'pv' => ['actuels' => 12, 'max' => 12, 'temporaires' => 0],
        'ca' => 16,
    ]);

    // `compact_line` vide : c'est le cas de repli, celui d'une fiche qui
    // vient d'etre ecrite a la main ou importee.
    $pj->forceFill(['compact_line' => ''])->save();

    $ouverture = collect(app(ScenePromptBuilder::class)->construire($dnd)->blocs)
        ->map(fn ($b) => $b->contenu)->implode("\n");

    expect(app(Registre::class)->pourLaPartie($dnd)->ligneDEtat($pj->name, (array) $pj->sheet))
        ->toContain('CA 16')
        ->not->toContain('pa');
});
