<?php

declare(strict_types=1);

use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Services\Gm\ContextBuilder;
use App\Services\Rules\PackImporter;

/**
 * Ce que la table possede ne se consulte pas.
 *
 * C'est le levier principal du cout d'un jeu a mille cinq cents entrees.
 * Neuf consultations sur dix en pleine partie portent sur ce que les
 * personnages ont deja sous la main, et chacune coute un aller-retour qui
 * relit TOUT le prefixe en cache.
 *
 * Les porter en permanence revient donc moins cher que de les demander une
 * seule fois par seance. Et le vrai gain n'est meme pas la : c'est que le
 * MJ ne peut plus OUBLIER une aptitude qu'il aurait du aller chercher.
 */
beforeEach(function (): void {
    $this->regles = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-acquis',
        label: 'Pack des acquis',
        systeme: 'dnd5e',
    );

    $this->partie = Campaign::factory()->create(['ruleset_id' => $this->regles->id]);
});

function personnageAvec(Campaign $partie, array $fiche, string $nom = 'Thalin'): Character
{
    return Character::factory()->create([
        'campaign_id' => $partie->id,
        'name' => $nom,
        'sheet_status' => SheetStatus::Prete,
        'sheet' => $fiche,
    ]);
}

/**
 * LE critere du lot : le texte de l'aptitude est la, en entier, sans que le
 * MJ ait eu a demander quoi que ce soit.
 */
it('pose le texte des sorts du groupe dans le prompt, sans consultation', function (): void {
    personnageAvec($this->partie, [
        'sorts' => ['mineurs' => ['Lumière'], 'prepares' => ['Boule de feu']],
    ]);

    $systeme = app(ContextBuilder::class)->blocSystemePublic($this->partie);

    expect($systeme)
        ->toContain('Ce que les personnages ont deja sous la main')
        ->toContain('Boule de feu')
        ->toContain('8d6 dégâts de feu')
        ->toContain('Lumière')
        ->toContain('lumière vive dans un rayon de 6 mètres');
});

/**
 * Le MJ ecrit « Boule de feu » sur une fiche, pas « fireball » : l'adresse
 * se devine a partir du nom, et le moteur retombe sur le nom quand la cle
 * ne tombe pas juste.
 */
it('retrouve une entree par son nom quand la cle ne tombe pas juste', function (): void {
    personnageAvec($this->partie, ['sorts' => ['prepares' => ['Boule de feu']]]);

    expect(app(ContextBuilder::class)->blocSystemePublic($this->partie))
        ->toContain('8d6 dégâts de feu');
});

it('dit qui porte quoi, quand la table en compte plusieurs', function (): void {
    personnageAvec($this->partie, ['sorts' => ['prepares' => ['Boule de feu']]], 'Thalin');
    personnageAvec($this->partie, ['sorts' => ['prepares' => ['Boule de feu']]], 'Elwen');

    $systeme = app(ContextBuilder::class)->blocSystemePublic($this->partie);

    expect($systeme)->toContain('(Thalin, Elwen)')
        // Et une seule fois : deux personnages avec le meme sort ne le
        // paient pas deux fois.
        ->and(substr_count($systeme, '8d6 dégâts de feu'))->toBe(1);
});

/**
 * Ce bloc vit dans le bloc SYSTEME, le plus stable du prompt, et pas dans
 * la memoire : le ranger plus bas ferait sauter le cache a chaque
 * compactage de resume.
 */
it('vit dans le bloc systeme, jamais dans la memoire', function (): void {
    personnageAvec($this->partie, ['sorts' => ['prepares' => ['Boule de feu']]]);

    $constructeur = app(ContextBuilder::class);

    expect($constructeur->blocSystemePublic($this->partie))->toContain('8d6 dégâts de feu')
        ->and($constructeur->blocMemoirePublic($this->partie))->not->toContain('8d6');
});

/**
 * Le prefixe mis en cache ne doit pas bouger tant que rien ne bouge : un
 * ordre instable le ferait sauter entierement sans qu'un mot ait change.
 */
it('rend le meme bloc a l identique d un appel a l autre', function (): void {
    personnageAvec($this->partie, [
        'sorts' => ['prepares' => ['Boule de feu', 'Lumière']],
    ]);

    $constructeur = app(ContextBuilder::class);

    expect($constructeur->blocSystemePublic($this->partie))
        ->toBe($constructeur->blocSystemePublic($this->partie));
});

it('ne pose rien quand personne n a d acquis', function (): void {
    personnageAvec($this->partie, ['pv' => ['actuels' => 10, 'max' => 10]]);

    expect(app(ContextBuilder::class)->blocSystemePublic($this->partie))
        ->not->toContain('Ce que les personnages ont deja sous la main');
});

/**
 * La Terre du Milieu n'a rien a recopier : ses talents tiennent en un mot
 * et la fiche les porte deja. Ce qui serait recopie ne serait que du bruit
 * dans un prefixe deja paye.
 */
it('ne pose rien du tout pour la Terre du Milieu', function (): void {
    $partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create()->id,
    ]);

    personnageAvec($partie, ['talents' => ['Pistage', 'Forge']]);

    expect(app(ContextBuilder::class)->blocSystemePublic($partie))
        ->not->toContain('Ce que les personnages ont deja sous la main');
});
