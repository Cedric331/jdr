<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Services\Rules\PackImporter;
use App\Systemes\Registre;

/**
 * Ce que disent les entrees du pack pour UNE fiche.
 *
 * Un nom seul ne dit rien : « Rage », « Boule de feu », « Baton dansant »
 * sont des mots que seul un joueur deja rode reconnait. Le pack porte leur
 * texte, et il n'arrivait jusqu'a personne.
 *
 * Ce qui est teste ici, ce n'est pas la redaction, il n'y en a pas : c'est
 * que le texte vient bien du pack, qu'il est rendu sous la chaine EXACTE
 * que l'ecran affiche, et qu'une entree absente ne produit rien plutot
 * qu'une phrase inventee.
 */
beforeEach(function (): void {
    $this->regles = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-notices',
        label: 'Pack des notices',
        systeme: 'dnd5e',
    );

    $this->partie = Campaign::factory()->create(['ruleset_id' => $this->regles->id]);
    $this->systeme = app(Registre::class)->pourLaPartie($this->partie);
});

it('rend le texte du pack sous le nom que l ecran affiche', function (): void {
    $notices = $this->systeme->noticesDeFiche(
        ['sorts' => ['mineurs' => ['Lumière'], 'prepares' => ['Boule de feu']]],
        $this->regles->id,
    );

    expect($notices)->toHaveKey('Boule de feu');

    $boule = $notices['Boule de feu'];

    // Le texte est CELUI du pack : on le confronte a l'entree en base,
    // pas a une phrase ecrite ici. L'extrait joint les lignes et retire
    // les marques de mise en forme, donc la comparaison se fait sur un
    // contenu mis a plat de la meme facon : ce qu'on verifie, c'est qu'il
    // n'a rien ajoute, pas qu'il a garde les retours a la ligne.
    $entree = $this->regles->sections()->where('nom_fr', 'Boule de feu')->first();

    $aPlat = trim((string) preg_replace(
        '/\s+/u', ' ', (string) preg_replace('/[*_`#]+/u', '', $entree->content),
    ));

    // Jusqu'a la premiere puce : au-dela, l'extrait a remplace les tirets
    // de liste, et la comparaison porterait sur sa mise en forme a lui.
    $debut = trim(explode('•', rtrim($boule['texte'], '…'))[0]);

    expect($boule['section'])->toBe('Sort')
        ->and($boule['titre'])->toBe('Boule de feu')
        ->and($debut)->not->toBe('')
        ->and($aPlat)->toContain($debut);
});

/**
 * L'infobulle affiche son texte tel quel : un `**gras**` s'y lirait comme
 * deux etoiles au milieu d'une phrase, et un titre repeterait le nom que
 * l'infobulle porte deja.
 */
it('rend un texte lisible, sans titre ni marque de mise en forme', function (): void {
    $notices = $this->systeme->noticesDeFiche(
        ['sorts' => ['prepares' => ['Boule de feu']]],
        $this->regles->id,
    );

    expect($notices['Boule de feu']['texte'])
        ->not->toContain('#')
        ->not->toContain('**')
        ->not->toContain('<!--');
});

/** Mieux vaut rien qu'une phrase inventee : c'est la regle partout ici. */
it('ne rend rien pour ce qui n a pas d entree', function (): void {
    $notices = $this->systeme->noticesDeFiche(
        ['inventaire' => [['nom' => 'Babiole sans nom connu']]],
        $this->regles->id,
    );

    expect($notices)->not->toHaveKey('Babiole sans nom connu');
});

/**
 * La fiche ecrit « baton dansant », le pack « Baton dansant » : sans
 * tolerance a la casse et aux accents, l'objet le plus interessant du sac
 * serait justement celui qui n'a pas d'infobulle.
 */
it('retrouve une entree malgre la casse et les accents', function (): void {
    $nom = $this->regles->sections()->where('categorie', 'Sort')->value('nom_fr');

    $notices = $this->systeme->noticesDeFiche(
        ['inventaire' => [['nom' => mb_strtoupper($nom)]]],
        $this->regles->id,
    );

    expect($notices)->toHaveKey(mb_strtoupper($nom));
});

/**
 * Les regles de la Terre du Milieu tiennent dans un seul document : ses
 * termes sont au glossaire, et ses objets portent la note du MJ.
 */
it('ne promet aucune notice au jeu qui n en a pas', function (): void {
    $partie = Campaign::factory()->create();

    expect(app(Registre::class)->pourLaPartie($partie)->noticesDeFiche(
        ['inventaire' => [['nom' => 'Epee']]],
        (int) $partie->ruleset_id,
    ))->toBe([]);
});
