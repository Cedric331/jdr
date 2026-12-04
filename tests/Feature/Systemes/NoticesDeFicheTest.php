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

/*
|--------------------------------------------------------------------------
| Retrouver l'entree, meme quand la fiche ne la nomme pas exactement
|--------------------------------------------------------------------------
|
| Une fiche est ecrite par le MJ, pas par le pack : il approche les noms,
| invente des adresses par symetrie, et nomme des choses plus precises que
| les entrees qui les portent. Chaque ecart laissait une ligne sans
| infobulle, et le joueur devait demander au MJ ce que faisait sa propre
| fiche : un tour de table et des tokens, pour une phrase deja ecrite.
*/

/**
 * Un trait racial n'a pas d'entree a lui : il vit SOUS sa race. Rendre
 * l'ouverture de l'entree repondrait a cote, en parlant de la taille et de
 * l'age des nains.
 */
it('va chercher le paragraphe exact sous une entree plus large', function (): void {
    $notices = $this->systeme->noticesDeFiche(
        ['aptitudes' => [['nom' => 'Vision dans le noir', 'source' => 'Race/dwarf']]],
        $this->regles->id,
    );

    expect($notices)->toHaveKey('Vision dans le noir');

    $notice = $notices['Vision dans le noir'];

    expect($notice['titre'])->toBe('Vision dans le noir')
        ->and($notice['texte'])->toContain('vision supérieure dans l’obscurité')
        // Et PAS le reste de l'entree : la coupe s'arrete au titre suivant.
        ->and($notice['texte'])->not->toContain('Résistance naine')
        ->and($notice['texte'])->not->toContain('Robustes et endurants')
        // La source reste l'entree qui porte le paragraphe, pour aller
        // relire a cote.
        ->and($notice['section'])->toContain('Nain');
});

/**
 * Le SRD n'est pas regulier : certaines adresses portent un nom de classe,
 * d'autres non. Le MJ en invente donc un par symetrie, et une adresse
 * presque juste ne designait rien.
 */
it('retrouve une entree malgre un prefixe de classe invente', function (): void {
    $notices = $this->systeme->noticesDeFiche(
        ['aptitudes' => [[
            'nom' => 'Second souffle',
            'source' => 'Aptitude de classe/fighter-second-wind',
        ]]],
        $this->regles->id,
    );

    expect($notices['Second souffle']['texte'])->toContain('réserve limitée d’endurance');
});

/**
 * « Style de combat : Defense » ne figure nulle part comme entree : le pack
 * a « Style de combat », qui decrit toutes ses variantes en sous-titres,
 * annotes du niveau. La fiche, elle, porte le nom seul.
 */
it('retrouve la variante choisie, pas le chapitre qui la contient', function (): void {
    $notices = $this->systeme->noticesDeFiche(
        ['aptitudes' => [['nom' => 'Style de combat : Défense']]],
        $this->regles->id,
    );

    expect($notices)->toHaveKey('Style de combat : Défense');

    $notice = $notices['Style de combat : Défense'];

    expect($notice['texte'])->toContain('bonus de +1 en CA')
        ->and($notice['texte'])->not->toContain('vous spécialiser');
});

/**
 * La tolerance a des bornes : ce que le pack ne porte pas ne recoit AUCUNE
 * infobulle, et surtout pas celle d'une entree voisine. Mieux vaut rien
 * qu'une regle qui n'est pas la bonne.
 */
it('ne rapproche pas une ligne d une entree qui n a rien a voir', function (): void {
    $notices = $this->systeme->noticesDeFiche(
        ['inventaire' => [['nom' => 'Insigne de grade de la garde des mines']]],
        $this->regles->id,
    );

    expect($notices)->not->toHaveKey('Insigne de grade de la garde des mines');
});
