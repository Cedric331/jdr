<?php

declare(strict_types=1);

use App\Services\Gm\GardeDuSecret;

/**
 * Le quatrieme verrou sur le secret d'une reponse privee.
 *
 * Les trois autres sont du code et tiennent : filtre en base, canal
 * Reverb, tri cote navigateur. Celui-ci etait une CONSIGNE au MJ, et c'est
 * le seul qui ait deja cede en vraie partie. Une narration publique part a
 * toute la table en direct et ne se rattrape pas.
 */
beforeEach(fn () => $this->garde = new GardeDuSecret);

it('coupe de la narration la phrase qui redit un secret', function (): void {
    $prive = 'Tu sens la bourse du marchand sous tes doigts, et personne ne t’a vu la prendre.';

    [$narration, $coupees] = $this->garde->filtrer(
        'La taverne bruisse de conversations. '
        .'Tu sens la bourse du marchand sous tes doigts, et personne ne t’a vu la prendre. '
        .'Le feu crépite dans l’âtre.',
        [$prive],
    );

    expect($narration)->not->toContain('bourse du marchand')
        ->and($narration)->toContain('La taverne bruisse')
        ->and($narration)->toContain('Le feu crépite')
        ->and($coupees)->toHaveCount(1);
});

/**
 * Le MJ recopie rarement au signe pres : il change une virgule, une
 * majuscule, un accent. La comparaison se fait donc sur le texte reduit.
 */
it('voit la reprise malgre la ponctuation et la casse', function (): void {
    [$narration, $coupees] = $this->garde->filtrer(
        'Le garde murmure que la herse sera levée avant l’aube, personne ne le saura.',
        ['Le garde murmure que la herse sera levee avant l aube personne ne le saura'],
    );

    expect($coupees)->toHaveCount(1)
        ->and(trim($narration))->toBe('');
});

/**
 * Le seuil est HAUT, et c'est le point : en dessous, on couperait des
 * tournures ordinaires qu'un MJ emploie partout.
 */
it('ne coupe pas une tournure courte que les deux textes partagent', function (): void {
    $narration = 'Il se détourne sans répondre. La pluie redouble sur les toits de Bree.';

    [$resultat, $coupees] = $this->garde->filtrer(
        $narration,
        ['Il se détourne sans répondre.'],
    );

    expect($coupees)->toBeEmpty()
        ->and($resultat)->toBe($narration);
});

/** Sans secret dans le tour, la narration ressort intacte, au signe pres. */
it('ne touche a rien quand aucune reponse privee n existe', function (): void {
    $narration = "Le moulin dresse sa masse sombre.  Deux espaces, et un retour.\n\nUn alinéa.";

    [$resultat, $coupees] = $this->garde->filtrer($narration, []);

    expect($resultat)->toBe($narration)
        ->and($coupees)->toBeEmpty();
});

/**
 * Ce que le garde NE sait PAS faire, et il vaut mieux l'ecrire : la
 * paraphrase lui echappe. Aucune comparaison de texte ne la voit, et un
 * garde qui pretendrait le faire couperait des narrations innocentes.
 * Pour celle-la, la consigne du prompt reste le seul recours.
 */
it('laisse passer une paraphrase, et c est assume', function (): void {
    [$narration, $coupees] = $this->garde->filtrer(
        'Quelque chose a changé de main dans l’ombre, et le marchand ne le sait pas encore.',
        ['Tu prends la bourse du marchand sans qu’il s’en aperçoive.'],
    );

    expect($coupees)->toBeEmpty()
        ->and($narration)->toContain('changé de main');
});

/**
 * Couper une phrase ne reecrit pas le reste : les paragraphes restent des
 * paragraphes. Le recollage ajoutait une espace entre chaque phrase et
 * mangeait les sauts de ligne, precisement dans le seul cas ou le texte
 * passe a la table, celui ou on a du retirer quelque chose.
 */
it('garde les paragraphes quand il coupe', function (): void {
    $secret = 'Le forgeron cache une lame elfique sous son etabli depuis des annees.';

    $narration = "Il pleut sur Bree.\n\n"
        .$secret."\n\n"
        .'La porte grince et chacun se retourne.';

    [$filtree] = (new GardeDuSecret)->filtrer($narration, [$secret]);

    expect($filtree)->toBe("Il pleut sur Bree.\n\nLa porte grince et chacun se retourne.")
        ->and($filtree)->not->toContain('  ');
});
