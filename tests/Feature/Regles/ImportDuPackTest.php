<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\RuleSection;
use App\Models\Ruleset;
use App\Services\Rules\PackImporter;
use Illuminate\Support\Facades\File;

/**
 * L'import d'un pack de regles.
 *
 * Deux choses sont en jeu, et aucune n'est un detail de confort.
 *
 * UNE ENTREE N'EST PAS UN CHAPITRE. Rendre dix mille tokens pour une
 * question sur Boule de feu serait un gachis pur, paye a chaque
 * consultation et relu a chaque aller-retour.
 *
 * TOUT ENTRE EN UNE FOIS. Si chaque fichier s'importait pour son compte,
 * une partie epinglee verrait les races d'une version et les sorts d'une
 * autre, sans que rien ne le signale.
 */
function packDEssai(): string
{
    return base_path('tests/Fixtures/pack');
}

function importerLePack(bool $publier = true, ?string $dossier = null): Ruleset
{
    return app(PackImporter::class)->importer(
        dossier: $dossier ?? packDEssai(),
        slug: 'pack-essai',
        label: 'Pack d\'essai',
        systeme: 'dnd5e',
        publier: $publier,
    );
}

/*
|--------------------------------------------------------------------------
| B1 : une entree, une chose, une adresse
|--------------------------------------------------------------------------
*/

it('importe une entree par chose, pas une par fichier', function (): void {
    $regles = importerLePack();

    $entrees = RuleSection::where('ruleset_id', $regles->id)->get();

    expect($entrees)->toHaveCount(12)
        ->and($entrees->pluck('categorie')->unique()->sort()->values()->all())
        ->toBe(['Aptitude de classe', 'Arme', 'Race', 'Règle', 'Sort', 'État']);
});

it('adresse chaque entree par sa categorie et sa cle', function (): void {
    $regles = importerLePack();

    $sort = RuleSection::where('ruleset_id', $regles->id)
        ->where('categorie', 'Sort')->where('cle', 'fireball')->first();

    expect($sort)->not->toBeNull()
        ->and($sort->nom_fr)->toBe('Boule de feu')
        ->and($sort->nom_en)->toBe('Fireball')
        ->and($sort->adresse())->toBe('Sort/fireball');
});

/**
 * La cle doit etre DEVINABLE : le MJ la cherchera de tete, et une recherche
 * ratee coute le meme prefixe en cache qu'une reussie.
 */
it('donne aux entrees des cles devinables, sans numero de fichier', function (): void {
    $regles = importerLePack();

    $etats = RuleSection::where('ruleset_id', $regles->id)
        ->where('categorie', 'État')->orderBy('cle')->pluck('cle')->all();

    expect($etats)->toBe(['blinded', 'prone']);
});

/**
 * Trente-sept armes vivent dans un seul tableau. Rendre le tableau entier
 * pour une dague ferait payer trente-six armes de trop.
 */
it('extrait la ligne de tableau d une entree, avec son en-tete', function (): void {
    $regles = importerLePack();

    $arc = RuleSection::where('ruleset_id', $regles->id)
        ->where('categorie', 'Arme')->where('cle', 'longbow')->first();

    expect($arc->content)
        ->toContain('| Arc long |')
        ->toContain('| Arme | EN | Catégorie')
        // L'en-tete seul ne suffit pas : sans separateur, ce n'est plus un
        // tableau et le MJ lit une suite de barres verticales.
        ->toContain('|---|')
        // Et surtout, pas la voisine.
        ->not->toContain('| Dague |');
});

/**
 * Une entree s'arrete la ou commence sa voisine : ce qui appartient a une
 * autre entree n'appartient pas a celle-ci, et le redire la ferait payer
 * deux fois.
 */
it('arrete une entree au titre de la suivante', function (): void {
    $regles = importerLePack();

    $aveugle = RuleSection::where('ruleset_id', $regles->id)
        ->where('categorie', 'État')->where('cle', 'blinded')->first();

    expect($aveugle->content)
        ->toContain('ne voit pas')
        ->not->toContain('en rampant');
});

/**
 * Le Markdown est ce que le MJ LIT, le JSON ce que le serveur COMPTE. Les
 * deux entrent, et sur la meme ligne : deux tables feraient deux identites
 * pour une seule chose, et rien ne garantirait qu'elles sont du meme import.
 */
it('garde la forme calculable a cote de la forme lisible', function (): void {
    $regles = importerLePack();

    $sort = RuleSection::where('ruleset_id', $regles->id)
        ->where('categorie', 'Sort')->where('cle', 'fireball')->first();

    expect($sort->donnees)->toBeArray()
        ->and($sort->donnees['level'])->toBe(3);

    // Y compris pour une entree qui partage son fichier : ce sont
    // precisement les armes et l'equipement que le serveur aura a calculer.
    $arc = RuleSection::where('ruleset_id', $regles->id)
        ->where('categorie', 'Arme')->where('cle', 'longbow')->first();

    expect($arc->donnees['weight'])->toBe(1);
});

it('mesure chaque entree, et aucune ne pese un chapitre', function (): void {
    $regles = importerLePack();

    expect(RuleSection::where('ruleset_id', $regles->id)->where('token_count', '<=', 0)->count())
        ->toBe(0)
        ->and(RuleSection::where('ruleset_id', $regles->id)->max('token_count'))
        ->toBeLessThan(500);
});

/*
|--------------------------------------------------------------------------
| B2 : un lot, une version, une transaction
|--------------------------------------------------------------------------
*/

it('cree une nouvelle version a chaque import, sans toucher la precedente', function (): void {
    $v1 = importerLePack();
    $v2 = importerLePack();

    expect($v2->version)->toBe($v1->version + 1)
        ->and($v2->parent_id)->toBe($v1->id)
        ->and(RuleSection::where('ruleset_id', $v1->id)->count())->toBe(12)
        ->and(RuleSection::where('ruleset_id', $v2->id)->count())->toBe(12);
});

/**
 * Le critere du lot : une partie epinglee sur la premiere version ne voit
 * rien changer quand une seconde arrive.
 */
it('ne change rien pour une partie epinglee sur la version precedente', function (): void {
    $v1 = importerLePack();
    $partie = Campaign::factory()->create(['ruleset_id' => $v1->id]);

    $avant = RuleSection::where('ruleset_id', $v1->id)
        ->orderBy('cle')->pluck('content_hash')->all();

    importerLePack();

    expect($partie->fresh()->ruleset_id)->toBe($v1->id)
        ->and(RuleSection::where('ruleset_id', $v1->id)->orderBy('cle')->pluck('content_hash')->all())
        ->toBe($avant);
});

/**
 * Une version a moitie importee serait pire qu'aucune : la table jouerait
 * avec des sorts et sans etats, et rien ne le dirait.
 */
it('n ecrit aucune version quand le pack est invalide', function (): void {
    $avant = Ruleset::count();

    expect(fn () => importerLePack(dossier: base_path('tests/Fixtures')))
        ->toThrow(RuntimeException::class, 'index.json');

    expect(Ruleset::count())->toBe($avant)
        ->and(Ruleset::where('slug', 'pack-essai')->exists())->toBeFalse();
});

it('refuse un pack destine a un systeme inconnu', function (): void {
    expect(fn () => app(PackImporter::class)->importer(
        dossier: packDEssai(),
        slug: 'pack-essai',
        label: 'Pack d\'essai',
        systeme: 'pathfinder',
    ))->toThrow(RuntimeException::class, 'Systeme de jeu inconnu');

    expect(Ruleset::where('slug', 'pack-essai')->exists())->toBeFalse();
});

it('prend le prompt condense du pack', function (): void {
    $regles = importerLePack();

    expect($regles->core_prompt)->toContain('Tu arbitres une partie')
        ->and($regles->core_prompt_tokens)->toBeGreaterThan(0);
});

it('laisse un import en brouillon hors de portee des nouvelles parties', function (): void {
    $regles = importerLePack(publier: false);

    expect($regles->published_at)->toBeNull()
        ->and(Ruleset::derniereVersionDuSysteme('dnd5e'))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| B2 : le pack arrive en archive
|--------------------------------------------------------------------------
*/

function archiverLePack(string $prefixe = ''): string
{
    $archive = sys_get_temp_dir().'/pack-'.bin2hex(random_bytes(6)).'.zip';
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::CREATE);

    $racine = packDEssai();

    foreach (File::allFiles($racine) as $fichier) {
        $zip->addFile(
            $fichier->getPathname(),
            $prefixe.str_replace($racine.'/', '', $fichier->getPathname()),
        );
    }

    $zip->close();

    return $archive;
}

it('importe un pack livre en archive', function (): void {
    $regles = app(PackImporter::class)->importerArchive(
        archive: archiverLePack(),
        slug: 'pack-zip',
        label: 'Pack zippé',
        systeme: 'dnd5e',
    );

    expect(RuleSection::where('ruleset_id', $regles->id)->count())->toBe(12);
});

/**
 * Une archive fabriquee depuis le bureau enveloppe presque toujours son
 * contenu dans un dossier a son nom. Refuser pour cela seul obligerait a
 * expliquer comment zipper, et la correction est immediate.
 */
it('retrouve la racine d un pack enveloppe dans un dossier', function (): void {
    $regles = app(PackImporter::class)->importerArchive(
        archive: archiverLePack('regles-dnd5e/'),
        slug: 'pack-enveloppe',
        label: 'Pack enveloppé',
        systeme: 'dnd5e',
    );

    expect(RuleSection::where('ruleset_id', $regles->id)->count())->toBe(12);
});

/**
 * Une archive peut porter des chemins qui remontent : les deballer tels
 * quels ecrirait n'importe ou sur le disque du serveur.
 */
it('refuse une archive dont un chemin remonte', function (): void {
    $archive = sys_get_temp_dir().'/pack-mechant-'.bin2hex(random_bytes(6)).'.zip';
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::CREATE);
    $zip->addFromString('../../evade.txt', 'coucou');
    $zip->close();

    expect(fn () => app(PackImporter::class)->importerArchive(
        archive: $archive,
        slug: 'pack-mechant',
        label: 'Pack méchant',
        systeme: 'dnd5e',
    ))->toThrow(RuntimeException::class, 'chemin suspect');
});

it('ne laisse derriere lui aucun dossier temporaire', function (): void {
    $packs = storage_path('app/packs');

    app(PackImporter::class)->importerArchive(
        archive: archiverLePack(),
        slug: 'pack-propre',
        label: 'Pack propre',
        systeme: 'dnd5e',
    );

    expect(is_dir($packs) ? File::directories($packs) : [])
        ->toBe([]);
});

/*
|--------------------------------------------------------------------------
| B4 : le prompt resident
|--------------------------------------------------------------------------
*/

/**
 * Le prompt condense de D&D, mesure.
 *
 * L'aide-memoire du pack pesait 13 817 tokens. Ce qui en a ete retire n'est
 * PAS de la regle : c'est le sommaire des sept cents fichiers du pack
 * (5 250 tokens), et le mode d'emploi qui expliquait au MJ comment ouvrir
 * ces fichiers, alors qu'ici les regles sont en base et s'adressent. La
 * table d'XP par facteur de puissance est partie derriere l'outil : on la
 * consulte une fois par rencontre, pas a chaque tour.
 *
 * Tout le reste est reste, et c'est voulu. Sortir une regle du prompt pour
 * la laisser derriere un outil ajoute un ALLER-RETOUR, et un aller-retour
 * relit TOUT le prefixe en cache : l'economie est un contresens. Le vrai
 * risque n'est pas le prix, c'est que le MJ n'y pense pas.
 *
 * Mesure au tarif d'Opus 5.5 (0,20 $ le million de tokens lus en cache) :
 * 7 020 tokens relus quatre fois par tour font 0,56 centime, quand la
 * sortie d'un seul tour en coute cinq a dix. Un garde-fou, pas un budget.
 */
it('garde le prompt resident de D&D sous son plafond', function (): void {
    $regles = app(PackImporter::class)->importer(
        dossier: packDEssai(),
        slug: 'pack-prompt',
        label: 'Pack prompt',
        systeme: 'dnd5e',
        corePrompt: file_get_contents(base_path('database/data/core-prompt-dnd5e-srd.md')) ?: '',
    );

    expect($regles->core_prompt_tokens)
        ->toBeLessThan(8000)
        // Et pas trop MAIGRE non plus : un aide-memoire ampute enverrait le
        // MJ chercher a chaque tour ce qu'il devrait avoir sous les yeux.
        ->toBeGreaterThan(5500);
});

/**
 * Le prompt doit porter la grammaire d'adressage, sinon le MJ cherche a
 * l'aveugle, et une recherche ratee coute le meme prefixe qu'une reussie.
 */
it('apprend au MJ comment adresser une entree', function (): void {
    $prompt = (string) file_get_contents(base_path('database/data/core-prompt-dnd5e-srd.md'));

    expect($prompt)
        ->toContain('consulter_entree')
        ->toContain('lister')
        ->toContain('Sort/fireball')
        ->toContain('EN UN SEUL APPEL')
        // Et plus un seul chemin de fichier : ce pack-la n'est pas lu
        // depuis le disque, il est en base.
        ->not->toMatch('/`0\d_[a-z_]+\//');
});
