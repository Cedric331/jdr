<?php

declare(strict_types=1);

use App\Systemes\Registre;

/**
 * Les deux talents de depart (regles, section 18).
 *
 * Quand le joueur les a repondus au formulaire, le serveur les impose a la
 * fiche et rien n'est a verifier. Mais une fiche creee hors formulaire
 * guide n'en repond aucun, et le banc du 6 decembre 2026 a montre qu'Opus
 * comme Sonnet 5.5 rendaient alors des fiches SANS talents : le +3 de la
 * section 18 n'existait pour aucun jet, et personne ne le voyait avant la
 * premiere seance. Le refus revient au MJ en resultat d'outil, comme la
 * garde des acquisitions : il corrige dans la meme boucle.
 */
beforeEach(function (): void {
    $this->tdm = app(Registre::class)->pour('terre-du-milieu');
});

it('refuse une fiche sans talents quand le joueur n en a pas choisi', function (): void {
    $refus = $this->tdm->refusDeFiche(
        fiche: ['nom' => 'Aldric', 'talents' => []],
        reponses: ['peuple' => 'Homme', 'role' => 'Chasseur'],
    );

    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('section 18')
        ->and($refus[0])->toContain('talents');
});

it('accepte une fiche ou le MJ a choisi les deux talents', function (): void {
    $refus = $this->tdm->refusDeFiche(
        fiche: ['nom' => 'Aldric', 'talents' => ['Pistage', 'Tir a l\'arc']],
        reponses: ['peuple' => 'Homme', 'role' => 'Chasseur'],
    );

    expect($refus)->toBe([]);
});

it('ne refuse rien quand le joueur a repondu ses talents : le serveur les impose', function (): void {
    // La fiche rendue peut bien les oublier, CreerFicheJob ecrase le champ
    // avec la reponse du joueur avant la normalisation.
    $refus = $this->tdm->refusDeFiche(
        fiche: ['nom' => 'Aldric'],
        reponses: ['talents' => ['Discretion', 'Herboristerie']],
    );

    expect($refus)->toBe([]);
});

it('ignore les talents vides ou blancs dans le compte', function (): void {
    $refus = $this->tdm->refusDeFiche(
        fiche: ['talents' => ['Pistage', '   ']],
        reponses: [],
    );

    expect($refus)->toHaveCount(1);
});

it('ne refuse jamais une fiche de D&D pour ses talents', function (): void {
    // La section 18 est une regle de la Terre du Milieu : D&D n'a rien a
    // refuser, tout ce qu'il exige d'une fiche se corrige en normalisation.
    expect(app(Registre::class)->pour('dnd5e')->refusDeFiche([], []))->toBe([]);
});
