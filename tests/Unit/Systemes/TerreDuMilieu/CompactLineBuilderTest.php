<?php

declare(strict_types=1);

use App\Systemes\TerreDuMilieu\CompactLineBuilder;

/**
 * La ligne d'etat part a CHAQUE tour, dans le seul bloc jamais mis en
 * cache, et multipliee par le nombre de personnages. Chaque mot s'y paie
 * plein tarif : ces tests disent ce qui merite d'y figurer.
 */
beforeEach(function (): void {
    $this->ligne = new CompactLineBuilder;
});

function fiche(array $remplacements = []): array
{
    return array_replace_recursive([
        'caracteristiques' => ['force' => 12],
        'pv' => ['actuels' => 24, 'max' => 24],
        'xp' => 40,
        'argent_pa' => 32,
        'inventaire' => [],
    ], $remplacements);
}

it('tient en PV, XP et argent quand tout va bien', function (): void {
    expect($this->ligne->construire('Elwen', fiche()))
        ->toBe('Elwen : PV 24/24 · XP 40 · 32 pa');
});

it('annonce la blessure grave, qui vaut -3 a tous les jets', function (): void {
    expect($this->ligne->construire('Elwen', fiche(['pv' => ['actuels' => 5]])))
        ->toContain('blessé');
});

it('annonce la surcharge, qui vaut le meme -3', function (): void {
    // Force 12 : onze emplacements, douze armes portees.
    $ligne = $this->ligne->construire('Thrain', fiche([
        'inventaire' => array_fill(0, 12, ['nom' => 'Hache', 'degats' => '1d8']),
    ]));

    expect($ligne)->toContain('surchargé');
});

it('se tait sur la charge tant que le sac n est pas plein', function (): void {
    // Le compte exact n'a aucun interet pour le MJ avant le depassement :
    // l'ecrire a chaque tour serait payer pour rien.
    $ligne = $this->ligne->construire('Thrain', fiche([
        'inventaire' => [['nom' => 'Épée', 'degats' => '1d8']],
    ]));

    expect($ligne)->not->toContain('surchargé')
        ->and($ligne)->not->toContain('empl');
});
