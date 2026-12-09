<?php

declare(strict_types=1);

use App\Services\Rules\PackImporter;
use App\Systemes\Registre;

/**
 * Rien de MUET sur une fiche : chaque aptitude et chaque objet repond au
 * survol, par l'entree du pack ou par la note du MJ.
 *
 * Constate en partie de test le 6 decembre 2026 : « Ennemi favori »,
 * « Explorateur ne » et « Piege de chasseur » ne resolvaient aucune entree,
 * et le joueur ne savait ni ce que faisait son aptitude ni a quoi servait
 * son piege. Le refus revient au MJ en resultat d'outil, comme les autres
 * gardes : il corrige le nom ou fournit la note dans la meme boucle.
 */
beforeEach(function (): void {
    $this->regles = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-fiche-muette',
        label: 'Pack du test',
        systeme: 'dnd5e',
    );

    $this->dnd = app(Registre::class)->pour('dnd5e');
});

it('refuse l aptitude et l objet qui ne resolvent rien et n ont pas de note', function (): void {
    $refus = $this->dnd->refusDeFiche(
        fiche: [
            'aptitudes' => [['nom' => 'Ennemi favori']],
            'inventaire' => [['nom' => 'Piege de chasseur']],
        ],
        tirage: [],
        reponses: ['repartition' => ['force' => 10]],
        rulesetId: $this->regles->id,
    );

    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('Ennemi favori')
        ->and($refus[0])->toContain('Piege de chasseur')
        ->and($refus[0])->toContain('note');
});

it('accepte ce que le pack connait et ce que la note explique', function (): void {
    $refus = $this->dnd->refusDeFiche(
        fiche: [
            'aptitudes' => [
                // Entree du pack, nom exact.
                ['nom' => 'Second souffle'],
                // Hors pack, mais la note parle a sa place.
                ['nom' => 'Instinct du forgeron', 'note' => 'Avantage pour jauger un ouvrage de metal.'],
            ],
            'inventaire' => [
                ['nom' => 'Arc long'],
                ['nom' => 'Fiole de terre natale', 'note' => 'Un souvenir sans valeur marchande.'],
            ],
        ],
        tirage: [],
        reponses: ['repartition' => ['force' => 10]],
        rulesetId: $this->regles->id,
    );

    expect($refus)->toBe([]);
});

/*
 * Le pack qualifie entre parentheses ce que la fiche nomme nu : « Style de
 * combat » doit retrouver son entree meme si le pack la decline. Et la
 * meme tolerance vaut pour l'ecart trait d'union / espace.
 */
it('tolere la parenthese du pack et le trait d union', function (): void {
    $notices = $this->dnd->noticesDeFiche(
        ['aptitudes' => [['nom' => 'Second souffle'], ['nom' => 'Style de combat']]],
        $this->regles->id,
    );

    expect($notices)->toHaveKey('Second souffle')
        ->and($notices)->toHaveKey('Style de combat');
});

it('refuse un sort qui ne resout aucune entree du pack', function (): void {
    // Constate en vraie partie le 9 decembre 2026 : « Murmure dissonant »
    // (hors SRD) et « Feu feerique » (le pack dit « Lueurs feeriques »)
    // restaient muets au survol. Un sort n'a pas l'echappatoire de la
    // note : le nom du pack, ou un sort du pack a l'effet proche.
    $refus = $this->dnd->refusDeFiche(
        fiche: [
            'sorts' => [
                'mineurs' => ['Lumière', 'Morsure du givre'],
                'prepares' => ['Boule de feu', 'Murmure dissonant'],
            ],
        ],
        tirage: [],
        reponses: ['repartition' => ['force' => 10]],
        rulesetId: $this->regles->id,
    );

    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('Morsure du givre')
        ->and($refus[0])->toContain('Murmure dissonant')
        ->and($refus[0])->not->toContain('Boule de feu');
});

it('accepte les sorts que le pack connait, nom francais ou anglais', function (): void {
    $refus = $this->dnd->refusDeFiche(
        fiche: [
            'sorts' => [
                'mineurs' => ['Main du mage'],
                'prepares' => ['Fireball'],
            ],
        ],
        tirage: [],
        reponses: ['repartition' => ['force' => 10]],
        rulesetId: $this->regles->id,
    );

    expect($refus)->toBe([]);
});

it('mesure le silence d un objet selon le jeu', function (): void {
    expect($this->dnd->objetEstMuet(['nom' => 'Arc long'], $this->regles->id))->toBeFalse()
        ->and($this->dnd->objetEstMuet(['nom' => 'Breloque etrange'], $this->regles->id))->toBeTrue()
        // Une note rend l'objet parlant, quel que soit son nom.
        ->and($this->dnd->objetEstMuet(['nom' => 'Breloque etrange', 'note' => 'Un porte-bonheur.'], $this->regles->id))->toBeFalse();

    $tdm = app(Registre::class)->pour('terre-du-milieu');

    expect($tdm->objetEstMuet(['nom' => 'Corde'], 1))->toBeTrue()
        ->and($tdm->objetEstMuet(['nom' => 'Corde', 'note' => 'Dix metres de chanvre.'], 1))->toBeFalse()
        ->and($tdm->objetEstMuet(['nom' => 'Hache', 'degats' => '1d8', 'solidite' => 12], 1))->toBeFalse();
});
