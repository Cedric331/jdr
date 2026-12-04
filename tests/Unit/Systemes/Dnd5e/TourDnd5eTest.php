<?php

declare(strict_types=1);

use App\Enums\CharacterStatus;
use App\Systemes\Dnd5e\FicheDnd5e;
use App\Systemes\Dnd5e\TourDnd5e;

/**
 * Ce que D&D ajoute a un tour de table, et ce que le serveur en fait.
 *
 * Le MJ declare, le serveur compte. Lui laisser les totaux l'obligerait a
 * les retenir d'un tour sur l'autre et a les renvoyer, ce qui se paie en
 * tokens de SORTIE, les plus chers, pour une arithmetique qu'il fait mal.
 */
beforeEach(function (): void {
    $this->tour = new TourDnd5e;
});

function ficheEnJeu(array $champs = []): array
{
    return [
        'niveau' => 3,
        'caracteristiques' => [
            'force' => 16, 'dexterite' => 12, 'constitution' => 14,
            'intelligence' => 10, 'sagesse' => 12, 'charisme' => 8,
        ],
        'pv' => ['actuels' => 20, 'max' => 28, 'temporaires' => 0],
        'ca' => 16,
        'des_de_vie' => ['face' => 10, 'total' => 3, 'restants' => 3],
        'etats' => [],
        'epuisement' => 0,
        'sorts' => [
            'caracteristique' => 'intelligence',
            'emplacements' => [
                1 => ['max' => 4, 'restants' => 4],
                2 => ['max' => 2, 'restants' => 2],
            ],
        ],
        ...$champs,
    ];
}

/*
|--------------------------------------------------------------------------
| La difference qui compte : 0 PV ne tue pas
|--------------------------------------------------------------------------
*/

/**
 * En Terre du Milieu, 0 PV TUE. En D&D, 0 PV rend INCONSCIENT. Transposer
 * la regle de Tolkien ici tuerait un personnage sur deux a son premier
 * combat.
 */
it('ne tue personne a zero point de vie', function (): void {
    $fiche = ficheEnJeu(['pv' => ['actuels' => 0, 'max' => 28, 'temporaires' => 0]]);

    expect($this->tour->destinImpose($fiche, CharacterStatus::Vivant))->toBeNull();
});

it('tue a trois sauvegardes contre la mort ratees', function (): void {
    $fiche = ficheEnJeu(['jets_de_mort' => ['succes' => 1, 'echecs' => 3]]);

    expect($this->tour->destinImpose($fiche, CharacterStatus::Vivant))
        ->toBe(CharacterStatus::Mort);
});

it('tue au sixieme niveau d epuisement', function (): void {
    expect($this->tour->destinImpose(ficheEnJeu(['epuisement' => 6]), CharacterStatus::Vivant))
        ->toBe(CharacterStatus::Mort)
        ->and($this->tour->destinImpose(ficheEnJeu(['epuisement' => 5]), CharacterStatus::Vivant))
        ->toBeNull();
});

/**
 * On ne meurt pas d'un echec date d'avant la potion de soins : des PV
 * retrouves effacent le compte.
 */
it('efface le compte des sauvegardes des que les PV remontent', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu([
            'pv' => ['actuels' => 0, 'max' => 28, 'temporaires' => 0],
            'jets_de_mort' => ['succes' => 0, 'echecs' => 2],
        ]),
        ['pv' => 6],
    );

    // `pv` est applique par le moteur ; ce qui compte ici, c'est que le
    // compte reparte a zero des que la fiche n'est plus a zero PV.
    expect($correctif['jets_de_mort'])->toBe(['succes' => 0, 'echecs' => 0]);
});

/*
|--------------------------------------------------------------------------
| Le repos
|--------------------------------------------------------------------------
*/

it('rend tout a un repos long', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu([
            'pv' => ['actuels' => 3, 'max' => 28, 'temporaires' => 5],
            'des_de_vie' => ['face' => 10, 'total' => 3, 'restants' => 0],
            'epuisement' => 2,
            'sorts' => ['emplacements' => [
                1 => ['max' => 4, 'restants' => 0],
                2 => ['max' => 2, 'restants' => 1],
            ]],
        ]),
        ['repos' => 'long'],
    );

    expect($correctif['pv']['actuels'])->toBe(28)
        // Les PV temporaires ne survivent pas a un repos long.
        ->and($correctif['pv']['temporaires'])->toBe(0)
        // La moitie des des de vie, au moins un.
        ->and($correctif['des_de_vie']['restants'])->toBe(1)
        ->and($correctif['sorts.emplacements'][1]['restants'])->toBe(4)
        ->and($correctif['sorts.emplacements'][2]['restants'])->toBe(2)
        ->and($correctif['epuisement'])->toBe(1)
        ->and($correctif['jets_de_mort'])->toBe(['succes' => 0, 'echecs' => 0]);
});

/**
 * Un repos COURT ne rend rien tout seul : il permet de depenser des des de
 * vie. Les PV regagnes sont declares a part, parce qu'ils viennent d'un jet.
 */
it('ne rend rien a un repos court, sauf a depenser des des de vie', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu(['pv' => ['actuels' => 10, 'max' => 28, 'temporaires' => 0]]),
        ['repos' => 'court', 'des_de_vie_depenses' => 2],
    );

    expect($correctif['des_de_vie']['restants'])->toBe(1)
        ->and($correctif)->not->toHaveKey('sorts.emplacements')
        // Les PV ne bougent pas d'eux-memes : c'est le jet qui les decide.
        ->and($correctif)->not->toHaveKey('pv');
});

it('refuse de depenser plus de des de vie qu il n en reste', function (): void {
    [$correctif, $refus] = $this->tour->appliquer(
        ficheEnJeu(['des_de_vie' => ['face' => 10, 'total' => 3, 'restants' => 1]]),
        ['repos' => 'court', 'des_de_vie_depenses' => 3],
    );

    expect($correctif['des_de_vie']['restants'])->toBe(0)
        ->and($refus[0])->toContain('il en reste 1');
});

/*
|--------------------------------------------------------------------------
| Les emplacements de sorts
|--------------------------------------------------------------------------
*/

it('decompte les emplacements depenses', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu(),
        ['emplacements_depenses' => [1 => 2, 2 => 1]],
    );

    expect($correctif['sorts.emplacements'][1]['restants'])->toBe(2)
        ->and($correctif['sorts.emplacements'][2]['restants'])->toBe(1);
});

it('refuse de depenser un emplacement qui n existe plus', function (): void {
    [$correctif, $refus] = $this->tour->appliquer(
        ficheEnJeu(['sorts' => ['emplacements' => [1 => ['max' => 2, 'restants' => 0]]]]),
        ['emplacements_depenses' => [1 => 1, 5 => 1]],
    );

    expect($correctif)->not->toHaveKey('sorts.emplacements')
        ->and($refus)->toHaveCount(2);
});

/**
 * Un repos long suivi d'un sort dans le meme tour : c'est l'etat REPOSE
 * qu'il faut decrementer, sinon on depenserait sur l'ancien compte et le
 * personnage finirait avec plus d'emplacements qu'il n'en a.
 */
it('depense sur les emplacements rendus par le repos du meme tour', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu(['sorts' => ['emplacements' => [1 => ['max' => 4, 'restants' => 0]]]]),
        ['repos' => 'long', 'emplacements_depenses' => [1 => 1]],
    );

    expect($correctif['sorts.emplacements'][1]['restants'])->toBe(3);
});

/*
|--------------------------------------------------------------------------
| La montee de niveau, aux paliers
|--------------------------------------------------------------------------
*/

it('monte d un niveau et recalcule ce qui en decoule', function (): void {
    [$correctif] = $this->tour->appliquer(ficheEnJeu(), ['niveau' => 4]);

    // d10, Constitution 14 (+2) : 6 + 2 points de vie gagnes.
    expect($correctif['niveau'])->toBe(4)
        ->and($correctif['pv']['max'])->toBe(28 + 8)
        ->and($correctif['pv']['actuels'])->toBe(20 + 8)
        ->and($correctif['des_de_vie']['total'])->toBe(4);
});

/**
 * Un saut de trois niveaux est presque toujours une erreur de frappe, et le
 * laisser passer doublerait les points de vie d'une table sans que personne
 * l'ait voulu.
 */
it('refuse un saut de plusieurs niveaux et toute redescente', function (): void {
    [$correctif, $refus] = $this->tour->appliquer(ficheEnJeu(), ['niveau' => 7]);

    expect($correctif)->toBe([])->and($refus[0])->toContain('plus d\'un niveau');

    [$correctif, $refus] = $this->tour->appliquer(ficheEnJeu(), ['niveau' => 1]);

    expect($correctif)->toBe([])->and($refus[0])->toContain('ne redescend pas');
});

/*
|--------------------------------------------------------------------------
| Etats, concentration, aptitudes
|--------------------------------------------------------------------------
*/

it('remplace la liste des etats et refuse ceux qui n existent pas', function (): void {
    [$correctif, $refus] = $this->tour->appliquer(
        ficheEnJeu(['etats' => ['aveugle']]),
        ['etats' => ['a-terre', 'empoisonne', 'maudit']],
    );

    expect($correctif['etats'])->toBe(['a-terre', 'empoisonne'])
        ->and($refus[0])->toContain('maudit');
});

it('ne garde qu une concentration a la fois, et la rompt sur une chaine vide', function (): void {
    [$pose] = $this->tour->appliquer(ficheEnJeu(), ['concentration' => 'Toile d\'araignée']);
    [$rompu] = $this->tour->appliquer(
        ficheEnJeu(['concentration' => ['sort' => 'Toile d\'araignée']]),
        ['concentration' => ''],
    );

    expect($pose['concentration'])->toBe(['sort' => 'Toile d\'araignée'])
        ->and($rompu['concentration'])->toBeNull();
});

/**
 * Une aptitude s'AJOUTE : le MJ n'a pas a relister celles que le personnage
 * avait deja, et un oubli les effacerait.
 */
it('ajoute une aptitude sans effacer les precedentes', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu(['aptitudes' => [['nom' => 'Second souffle', 'source' => '']]]),
        ['aptitudes_ajoutees' => [
            ['nom' => 'Sursaut d\'activité', 'source' => 'Aptitude de classe/fighter-action-surge-1-use'],
            ['nom' => 'Second souffle'],
        ]],
    );

    expect($correctif['aptitudes'])->toHaveCount(2)
        ->and($correctif['aptitudes'][1]['nom'])->toBe('Sursaut d\'activité');
});

it('borne l epuisement declare et le dit', function (): void {
    [$correctif, $refus] = $this->tour->appliquer(ficheEnJeu(), ['epuisement' => 9]);

    expect($correctif['epuisement'])->toBe(6)
        ->and($refus[0])->toContain('hors bornes');
});

it('ne touche a rien quand le MJ ne declare rien', function (): void {
    [$correctif, $refus] = $this->tour->appliquer(ficheEnJeu(), []);

    expect($correctif)->toBe([])->and($refus)->toBe([]);
});

/*
|--------------------------------------------------------------------------
| La ligne d'etat
|--------------------------------------------------------------------------
*/

/**
 * Elle est injectee a CHAQUE tour, jamais mise en cache, et multipliee par
 * le nombre de personnages : elle ne porte que ce qui est en jeu.
 */
it('ne met dans la ligne d etat que ce qui est en jeu', function (): void {
    $ligne = $this->tour->ligneDEtat('Thalin', ficheEnJeu());

    expect($ligne)->toBe('Thalin : PV 20/28 · CA 16 · empl. 1:4/4 2:2/2')
        ->and($ligne)->not->toContain('epuisement')
        ->and($ligne)->not->toContain('des de vie')
        ->and($ligne)->not->toContain('mourant');
});

it('met le compte des sauvegardes en tete quand le personnage est a terre', function (): void {
    $ligne = $this->tour->ligneDEtat('Thalin', ficheEnJeu([
        'pv' => ['actuels' => 0, 'max' => 28, 'temporaires' => 0],
        'jets_de_mort' => ['succes' => 1, 'echecs' => 2],
        'etats' => ['inconscient'],
    ]));

    expect($ligne)->toContain('mourant 1✓/2✗')->toContain('inconscient');
});

it('declare dans cloturer_tour tout ce que le serveur sait appliquer', function (): void {
    $champs = array_keys($this->tour->champsDeCloture());

    expect($champs)->toContain(
        'pv_temporaires', 'etats', 'epuisement', 'jets_de_mort', 'concentration',
        'emplacements_depenses', 'repos', 'des_de_vie_depenses', 'niveau',
        'aptitudes_ajoutees', 'sorts_prepares',
    );

    // Et la liste fermee des etats est DANS la description : le MJ doit
    // savoir ce qu'il peut poser sans avoir a le deviner ni a consulter.
    $description = $this->tour->champsDeCloture()['etats']['description'];

    foreach (FicheDnd5e::ETATS as $etat) {
        expect($description)->toContain($etat);
    }
});

/*
|--------------------------------------------------------------------------
| Les emplacements RENDUS hors repos long
|--------------------------------------------------------------------------
|
| La Restauration arcanique du magicien rend un emplacement au cours d'un
| repos court, des le niveau 1. Rien ne permettait de le faire : le MJ
| accordait l'emplacement dans sa narration, annoncait la fiche corrigee,
| et elle restait a zero. La table ne pouvait que le croire sur parole.
*/
it('rend un emplacement hors repos long', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu(['sorts' => ['emplacements' => [1 => ['max' => 2, 'restants' => 0]]]]),
        ['emplacements_rendus' => [1 => 1]],
    );

    expect($correctif['sorts.emplacements'][1]['restants'])->toBe(1);
});

/** Un rendu genereux ne donne pas plus d'emplacements qu'on n'en possede. */
it('borne les emplacements rendus au maximum de la fiche', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu(['sorts' => ['emplacements' => [1 => ['max' => 2, 'restants' => 1]]]]),
        ['emplacements_rendus' => [1 => 5]],
    );

    expect($correctif['sorts.emplacements'][1]['restants'])->toBe(2);
});

it('refuse de rendre un emplacement d un rang absent de la fiche', function (): void {
    [$correctif, $refus] = $this->tour->appliquer(
        ficheEnJeu(['sorts' => ['emplacements' => [1 => ['max' => 2, 'restants' => 0]]]]),
        ['emplacements_rendus' => [9 => 1]],
    );

    expect($correctif)->not->toHaveKey('sorts.emplacements')
        ->and($refus[0])->toContain('rang 9');
});

/** Depense et rendu dans le meme tour : les deux comptent, dans l'ordre. */
it('cumule une depense et un rendu sur le meme tour', function (): void {
    [$correctif] = $this->tour->appliquer(
        ficheEnJeu(['sorts' => ['emplacements' => [
            1 => ['max' => 2, 'restants' => 2],
            2 => ['max' => 1, 'restants' => 1],
        ]]]),
        ['emplacements_depenses' => [2 => 1], 'emplacements_rendus' => [1 => 1]],
    );

    expect($correctif['sorts.emplacements'][2]['restants'])->toBe(0)
        // Deja au maximum : le rendu ne le depasse pas.
        ->and($correctif['sorts.emplacements'][1]['restants'])->toBe(2);
});
