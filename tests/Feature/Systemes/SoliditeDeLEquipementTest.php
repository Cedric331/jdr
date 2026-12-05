<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\TurnOutcomeApplier;
use App\Systemes\TerreDuMilieu\SheetSchema;

/**
 * La section 7 ne donne pas un catalogue d'objets : elle donne des
 * CLASSES. Le MJ compose librement le nom (« hache d'armes a fer large »),
 * mais le de de degats et la solidite viennent du tableau.
 *
 * Il les inventait, et toujours vers le bas. Sur les deux premieres fiches
 * reelles, SIX objets sur six portaient une solidite fausse : une hache
 * 1d8 a 8 au lieu de 12, un gilet de cuir a 5 au lieu de 10.
 *
 * Ce n'est pas un detail d'affichage. La solidite perd 1 point par echec
 * critique, par coup critique recu et par coup de 10 degats ; a 0 l'objet
 * est BRISE. Une armure a 5 au lieu de 10 se brise deux fois plus vite, et
 * personne a la table n'avait de quoi s'en apercevoir.
 */
it('reprend la solidite du tableau des regles, et non celle du MJ', function (
    array $objet,
    int $attendue,
): void {
    $corrections = [];

    $redresse = SheetSchema::solidiserLEquipement([$objet], $corrections);

    expect($redresse[0]['solidite'])->toBe($attendue)
        // La correction se dit : elle est tracee comme les autres, et
        // l'administration peut constater combien le MJ en demande.
        ->and($corrections)->toHaveCount(1);
})->with([
    'couteau 1d4' => [['nom' => 'Couteau de cuisine', 'degats' => '1d4', 'solidite' => 6], 8],
    'marteau 1d6' => [['nom' => 'Marteau de forge', 'degats' => '1d6', 'solidite' => 9], 10],
    'hache 1d8' => [['nom' => 'Hache d\'armes', 'degats' => '1d8', 'solidite' => 8], 12],
    'cuir' => [['nom' => 'Gilet de cuir', 'protection' => 1, 'solidite' => 5], 10],
    'mailles' => [['nom' => 'Cotte de mailles', 'protection' => 2, 'solidite' => 3], 15],
    'bouclier' => [['nom' => 'Bouclier de bois cercle de fer', 'solidite' => 2], 10],
]);

/**
 * Les deux dernieres lignes du tableau depassent leur classe : le baton de
 * mage est a 20 pour un de de 1d6, les objets legendaires a 30 ou plus.
 * Ecraser la valeur du MJ rendrait un objet exceptionnel ordinaire, ce qui
 * serait une faute symetrique.
 */
it('ne rabaisse jamais un objet plus solide que sa classe', function (): void {
    $corrections = [];

    $redresse = SheetSchema::solidiserLEquipement([
        ['nom' => 'Bâton de mage', 'degats' => '1d6 + pouvoirs', 'solidite' => 20],
        ['nom' => 'Anneau de mithril', 'protection' => 1, 'solidite' => 30],
    ], $corrections);

    expect($redresse[0]['solidite'])->toBe(20)
        ->and($redresse[1]['solidite'])->toBe(30)
        ->and($corrections)->toBeEmpty();
});

/** Ce qui n'est ni arme ni armure n'a pas de solidite a recevoir. */
it('laisse tranquille ce qui n est ni arme ni armure', function (): void {
    $corrections = [];

    $redresse = SheetSchema::solidiserLEquipement([
        ['nom' => 'Rations de voyage', 'quantite' => 3],
        ['nom' => 'Briquet et amadou'],
    ], $corrections);

    expect($redresse[0])->not->toHaveKey('solidite')
        ->and($redresse[1])->not->toHaveKey('solidite')
        ->and($corrections)->toBeEmpty();
});

/**
 * Le tableau des regles est la SOURCE : si quelqu'un change une ligne du
 * document, ce test le dit, au lieu de laisser le code et les regles
 * diverger en silence.
 */
it('garde la table en accord avec le document', function (): void {
    $document = file_get_contents(base_path('docs/regles.md'));

    if ($document === false) {
        test()->markTestSkipped('Document absent.');
    }

    foreach (SheetSchema::SOLIDITE_PAR_DE as $de => $solidite) {
        expect($document)->toMatch('/\|\s*1d'.$de.'\s*\|\s*'.$solidite.'\s*\|/');
    }

    // Les armures : « Cuir | −1 aux dégâts reçus | 10 ».
    foreach (SheetSchema::SOLIDITE_PAR_PROTECTION as $protection => $solidite) {
        expect($document)->toMatch(
            '/−'.$protection.' aux dégâts reçus[^|]*\|\s*'.$solidite.'\s*\|/u',
        );
    }

    expect($document)->toMatch('/Bouclier\s*\|\s*\+2 en Défense\s*\|\s*'.SheetSchema::SOLIDITE_BOUCLIER.'\s*\|/u');
});

/**
 * Une epee trouvee dans un coffre obeit aux memes tables que celle du
 * depart. La creation corrigeait les chiffres et le jeu les laissait
 * inventer : un butin de trois heures de seance echappait a la regle que
 * la fiche initiale respectait.
 */
it('redresse aussi ce qui est ramasse en pleine partie', function (): void {
    $joueur = User::factory()->create();
    $partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create([
            'slug' => 'tdm', 'systeme' => 'terre-du-milieu',
        ])->id,
    ]);
    $partie->members()->attach($joueur->id);

    $scene = Scene::factory()->create(['campaign_id' => $partie->id]);
    $tour = Turn::factory()->create([
        'campaign_id' => $partie->id,
        'scene_id' => $scene->id,
    ]);

    $personnage = Character::factory()->create([
        'campaign_id' => $partie->id,
        'user_id' => $joueur->id,
        'name' => 'Hrólin',
        'sheet' => ['inventaire' => []],
    ]);

    app(TurnOutcomeApplier::class)->appliquer($tour, [
        'modifications_personnages' => [[
            'personnage' => 'Hrólin',
            'inventaire_ajoute' => [[
                'nom' => 'Épée trouvée dans le coffre',
                'degats' => '1d8',
                'solidite' => 4,
            ]],
        ]],
        // La garde des acquisitions exige une source : la trouvaille
        // s'inscrit au journal dans la meme cloture.
        'journal' => [[
            'type' => 'objet', 'cle' => 'epee-coffre',
            'titre' => 'Épée trouvée dans le coffre', 'contenu' => 'Au fond du coffre du moulin.',
        ]],
    ]);

    expect($personnage->fresh()->sheet['inventaire'][0]['solidite'])->toBe(12);
});
