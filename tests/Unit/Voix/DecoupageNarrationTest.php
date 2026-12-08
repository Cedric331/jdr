<?php

declare(strict_types=1);

use App\Services\Voix\DecoupageNarration;

/**
 * Le decoupage recit / replique.
 *
 * C'est le seul endroit qui decide de ce qu'on entendra : un moteur recent
 * JOUE ce qu'on lui dit de jouer, et recite tout du meme ton quand on ne lui
 * dit rien. Le travail est fait par le serveur, a partir des guillemets que
 * le MJ ecrit deja : le lui faire baliser couterait des tokens de sortie a
 * chaque tour, et la sortie est deja 60 a 80 % du cout.
 */
beforeEach(function (): void {
    $this->decoupage = new DecoupageNarration;
});

it('laisse un texte sans replique d un seul tenant', function (): void {
    $segments = $this->decoupage->decouper(
        'La pluie bat les volets de l’auberge. Personne ne lève les yeux.'
    );

    expect($segments)->toBe([[
        'texte' => 'La pluie bat les volets de l’auberge. Personne ne lève les yeux.',
        'dialogue' => false,
    ]]);
});

it('separe la replique du recit qui l entoure', function (): void {
    $segments = $this->decoupage->decouper(
        'L’aubergiste pose la chope. « Vous ne devriez pas monter ce soir. » '
        .'Il retourne à son comptoir.'
    );

    expect($segments)->toBe([
        ['texte' => 'L’aubergiste pose la chope.', 'dialogue' => false],
        ['texte' => 'Vous ne devriez pas monter ce soir.', 'dialogue' => true],
        ['texte' => 'Il retourne à son comptoir.', 'dialogue' => false],
    ]);
});

it('ne garde pas les guillemets dans la replique', function (): void {
    // Ils ont fait leur travail en designant la replique : c'est la
    // direction de jeu qui dit desormais qu'on parle.
    $segments = $this->decoupage->decouper('« Partez. »');

    expect($segments)->toBe([['texte' => 'Partez.', 'dialogue' => true]]);
});

it('rend l attribution au recit, pas au personnage', function (): void {
    $segments = $this->decoupage->decouper('« Bonjour », dit l’aubergiste.');

    expect($segments)->toBe([
        ['texte' => 'Bonjour', 'dialogue' => true],
        ['texte' => ', dit l’aubergiste.', 'dialogue' => false],
    ]);
});

it('reconnait le tiret de dialogue en debut de ligne', function (): void {
    $segments = $this->decoupage->decouper(
        "Le garde barre le passage.\n— Personne ne passe cette nuit.\nIl ne bouge plus."
    );

    expect($segments)->toBe([
        ['texte' => 'Le garde barre le passage.', 'dialogue' => false],
        ['texte' => 'Personne ne passe cette nuit.', 'dialogue' => true],
        ['texte' => 'Il ne bouge plus.', 'dialogue' => false],
    ]);
});

it('laisse une replique entre guillemets courir sur plusieurs lignes', function (): void {
    // La typographie francaise normale d'une replique longue : la couper
    // ferait respirer le personnage au mauvais endroit.
    $segments = $this->decoupage->decouper(
        "« J’ai vu ce qu’il y avait là-haut.\nEt je n’y retournerai pas. »"
    );

    expect($segments)->toBe([[
        'texte' => "J’ai vu ce qu’il y avait là-haut.\nEt je n’y retournerai pas.",
        'dialogue' => true,
    ]]);
});

it('ne laisse pas une guillemet droite isolee avaler le recit', function (): void {
    // Une guillemet droite sert souvent a souligner un mot, et le MJ n'en
    // ferme pas toujours la paire. Sans borne de ligne, cette ouverture
    // orpheline courrait jusqu'a la suivante, deux paragraphes plus loin,
    // et le conteur se mettrait a parler comme un personnage.
    $segments = $this->decoupage->decouper(
        "Il dit \"non et se tait.\n\nLe lendemain, elle dit \"oui\"."
    );

    expect($segments)->toBe([
        ['texte' => "Il dit \"non et se tait.\n\nLe lendemain, elle dit", 'dialogue' => false],
        ['texte' => 'oui', 'dialogue' => true],
    ]);
});

it('ecarte les fragments qui ne se prononcent pas', function (): void {
    // La virgule restee entre deux repliques n'ajouterait qu'un silence et
    // un segment de plus a diriger.
    $segments = $this->decoupage->decouper('« Oui », « non ».');

    expect($segments)->toBe([
        ['texte' => 'Oui', 'dialogue' => true],
        ['texte' => 'non', 'dialogue' => true],
    ]);
});

it('traite comme du recit une guillemet jamais refermee', function (): void {
    // Sans fermeture, rien ne dit ou la replique s'arrete : la lire comme
    // du dialogue jusqu'a la fin ferait parler un personnage a la place du
    // conteur.
    $segments = $this->decoupage->decouper('Il commence : « Écoutez-moi bien');

    expect($segments)->toBe([[
        'texte' => 'Il commence : « Écoutez-moi bien',
        'dialogue' => false,
    ]]);
});

it('ne rend rien d un texte vide', function (): void {
    expect($this->decoupage->decouper('   '))->toBe([]);
});

/*
|--------------------------------------------------------------------------
| Le meme decoupage, pour l'ecran
|--------------------------------------------------------------------------
|
| La voix et l'affichage repondent a la MEME question : qu'est-ce qui est
| une replique ? Ils n'y repondent pas de la meme facon, l'une prononce et
| l'autre italise, mais ils ne doivent jamais y repondre differemment.
|
*/

it('marque les repliques sans perdre un caractere', function (string $texte): void {
    $parties = $this->decoupage->marquer($texte);

    // L'invariant qui rend l'affichage sur : on met en italique, on ne
    // reecrit jamais ce que le MJ a ecrit.
    expect(collect($parties)->pluck('texte')->implode(''))->toBe($texte);
})->with([
    'L’aubergiste pose la chope. « Ne montez pas ce soir. » Il se détourne.',
    "Le garde barre le passage.\n\n— Personne ne passe cette nuit.\n\nIl ne bouge plus.",
    'Un récit sans la moindre réplique, avec des espaces   et des accents.',
    '« Partez. »',
    "Trois paragraphes.\n\nLe deuxième dit \"non\".\n\nEt le dernier rien.",
    '',
]);

it('garde les guillemets dans la partie affichee', function (): void {
    // L'ecran les montre, la voix ne les prononce pas : c'est toute la
    // difference entre les deux vues du meme decoupage.
    $parties = $this->decoupage->marquer('Il souffle. « Partez. » Puis se tait.');

    expect($parties)->toBe([
        ['texte' => 'Il souffle. ', 'dialogue' => false],
        ['texte' => '« Partez. »', 'dialogue' => true, 'seule' => false],
        ['texte' => ' Puis se tait.', 'dialogue' => false],
    ]);

    expect($this->decoupage->decouper('Il souffle. « Partez. » Puis se tait.'))
        ->toBe([
            ['texte' => 'Il souffle.', 'dialogue' => false],
            ['texte' => 'Partez.', 'dialogue' => true],
            ['texte' => 'Puis se tait.', 'dialogue' => false],
        ]);
});

it('laisse l attribution collee a la replique', function (): void {
    // En ligne, pas en blocs : couper ici laisserait une virgule orpheline
    // en tete de ligne, et se lirait plus mal, pas mieux.
    expect($this->decoupage->marquer('« Bonjour », dit l’aubergiste.'))->toBe([
        ['texte' => '« Bonjour »', 'dialogue' => true, 'seule' => false],
        ['texte' => ', dit l’aubergiste.', 'dialogue' => false],
    ]);
});

it('ne marque rien dans un recit sans replique', function (): void {
    $texte = 'La pluie bat les volets. Personne ne lève les yeux.';

    expect($this->decoupage->marquer($texte))
        ->toBe([['texte' => $texte, 'dialogue' => false]]);
});

/*
|--------------------------------------------------------------------------
| Seule sur sa ligne, ou enchassee dans la phrase
|--------------------------------------------------------------------------
|
| Bug du 8 decembre 2026 : « Je suis le seul survivant. », dit-il, et
| l'ecran detachait la replique en bloc, laissant « , dit-il » orphelin a
| la ligne, commencant par une virgule. La regle : une replique ne prend sa
| ligne que si elle est SEULE sur la sienne, et c'est la mise en page du MJ
| qui le dit, pas une liste de verbes d'incise.
|
*/

it('marque seule la replique qui occupe sa propre ligne', function (): void {
    $texte = "Le garde se fige.\n\n« Personne ne passe cette nuit. »\n\nIl ne bouge plus.";

    expect($this->decoupage->marquer($texte))->toBe([
        ['texte' => "Le garde se fige.\n\n", 'dialogue' => false],
        ['texte' => '« Personne ne passe cette nuit. »', 'dialogue' => true, 'seule' => true],
        ['texte' => "\n\nIl ne bouge plus.", 'dialogue' => false],
    ]);
});

it('marque seule une narration reduite a sa replique', function (): void {
    expect($this->decoupage->marquer('« Partez. »'))->toBe([
        ['texte' => '« Partez. »', 'dialogue' => true, 'seule' => true],
    ]);
});

it('garde en ligne la replique enchassee, avant comme apres l incise', function (): void {
    // L'incise suit (« ... », dit-il) ou precede (Il se pencha : « ... ») :
    // dans les deux cas la replique appartient a sa phrase.
    $avecIncise = $this->decoupage->marquer(
        "« Je suis le seul survivant, à ce qu'il paraît. », dit-il d'une voix basse.",
    );

    $apresDeuxPoints = $this->decoupage->marquer(
        'Il se pencha : « Ne montez pas ce soir. »',
    );

    expect($avecIncise[0])->toMatchArray(['dialogue' => true, 'seule' => false])
        ->and($apresDeuxPoints[1])->toMatchArray(['dialogue' => true, 'seule' => false]);
});

it('ne marque seule aucune de deux repliques partageant une ligne', function (): void {
    $parties = $this->decoupage->marquer('« Pars. » « Jamais. »');
    $dialogues = array_values(array_filter($parties, fn (array $p): bool => $p['dialogue']));

    expect($dialogues)->toHaveCount(2)
        ->and($dialogues[0]['seule'])->toBeFalse()
        ->and($dialogues[1]['seule'])->toBeFalse();
});

it('tolere le blanc residuel autour d une replique seule', function (): void {
    // Un espace oublie en fin de ligne ne doit pas faire basculer la mise
    // en page : seul un CARACTERE visible enchasse une replique.
    $parties = $this->decoupage->marquer("Il entre.\n  « Dehors. »  \nIl sort.");

    expect($parties[1])->toMatchArray(['dialogue' => true, 'seule' => true]);
});
