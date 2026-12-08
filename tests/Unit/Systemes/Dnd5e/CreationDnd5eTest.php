<?php

declare(strict_types=1);

use App\Services\Dice\DiceRoller;
use App\Systemes\Dnd5e\CreationDnd5e;

/**
 * La creation d'un personnage de D&D.
 *
 * Meme discipline qu'en Terre du Milieu : le SERVEUR tire, l'IA repartit et
 * habille. Une fiche regenerable jusqu'a satisfaction serait une relance
 * deguisee.
 */
beforeEach(function (): void {
    $this->creation = new CreationDnd5e(new DiceRoller);
});

it('lance six fois 4d6 dont on retire le moindre', function (): void {
    $tirage = $this->creation->tirer(['race' => 'Nain', 'classe' => 'Guerrier']);

    expect($tirage['valeurs'])->toHaveCount(6)
        ->and($tirage['jets'])->toHaveCount(6);

    foreach ($tirage['valeurs'] as $valeur) {
        // Trois des a six faces : de 3 a 18.
        expect($valeur)->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(18);
    }

    // Rangees de la plus haute a la plus basse : c'est ainsi qu'un joueur
    // les lit, et que l'IA les repartira.
    expect($tirage['valeurs'])->toBe(collect($tirage['valeurs'])->sortDesc()->values()->all());
});

/**
 * Les vingt-quatre des sont montres, ecartes compris : un « 14 » sorti de
 * 4d6 ne se verifie pas sans voir les quatre des.
 */
it('montre les quatre des de chaque jet', function (): void {
    $tirage = $this->creation->tirer(['race' => 'Elfe', 'classe' => 'Magicien']);

    foreach ($tirage['jets'] as $jet) {
        expect($jet['gardes'])->toHaveCount(3)
            ->and($jet['ecarte'])->not->toBeNull()
            ->and($jet['ecarte'])->toBeLessThanOrEqual(min($jet['gardes']))
            ->and($jet['total'])->toBe(array_sum($jet['gardes']));
    }
});

it('fige le bonus de race et la classe avec les des', function (): void {
    $tirage = $this->creation->tirer([
        'race' => 'Nain',
        'sous_race' => 'Nain des collines',
        'classe' => 'Guerrier',
    ]);

    expect($tirage['bonus_race'])->toBe(['constitution' => 2, 'sagesse' => 1])
        ->and($tirage['classe'])->toBe([
            'de' => 10,
            'sauvegardes' => ['force', 'constitution'],
        ]);
});

/**
 * Une retouche rejoue l'interpretation sur les MEMES des. Ce qui peut
 * bouger, c'est ce que la reponse du joueur commande : il a pu corriger sa
 * race entre-temps.
 */
it('garde les des a la retouche, mais suit la race corrigee', function (): void {
    $premier = $this->creation->tirer(['race' => 'Nain', 'classe' => 'Guerrier']);

    $rejoue = $this->creation->rejouer($premier, [
        'race' => 'Elfe',
        'classe' => 'Roublard',
    ]);

    expect($rejoue['valeurs'])->toBe($premier['valeurs'])
        ->and($rejoue['jets'])->toBe($premier['jets'])
        ->and($rejoue['bonus_race'])->toBe(['dexterite' => 2])
        ->and($rejoue['classe']['de'])->toBe(8);
});

/*
|--------------------------------------------------------------------------
| Ce qui est refuse, et pourquoi on le dit
|--------------------------------------------------------------------------
*/

it('accepte une race et une classe du document', function (): void {
    expect($this->creation->refus(['race' => 'nain', 'classe' => 'GUERRIER',
        'competences' => ['athletisme', 'perception'], 'style_de_combat' => 'Duel']))->toBeNull()
        ->and($this->creation->refus(['race' => 'Drakéide', 'classe' => 'Rôdeur',
            'competences' => ['Discrétion', 'survie', 'perception'],
            'ennemi_jure' => 'morts-vivants', 'terrain' => 'forêt']))->toBeNull();
});

/**
 * Le refus dit LAQUELLE et ce qui existe : un refus muet laisserait le
 * joueur devant un formulaire qui ne veut pas de lui sans lui dire
 * pourquoi.
 */
it('refuse une race hors du document en disant lesquelles existent', function (): void {
    $refus = $this->creation->refus(['race' => 'Tortue-ninja', 'classe' => 'Guerrier']);

    // Le champ accompagne la phrase : sans lui, le message n'a nulle part
    // ou s'afficher et le formulaire refuse de partir sans rien dire.
    expect($refus['champ'])->toBe('race')
        ->and($refus['message'])->toContain('neuf races')
        ->and($refus['message'])->toContain('Nain')
        ->and($refus['message'])->toContain('Tieffelin');
});

it('refuse une classe hors du document', function (): void {
    $refus = $this->creation->refus(['race' => 'Nain', 'classe' => 'Chaman']);

    expect($refus['champ'])->toBe('classe')
        ->and($refus['message'])->toContain('douze classes');
});

/** Un haut-elfe nain n'existe pas, et aurait les bonus de deux peuples. */
it('refuse une sous-race qui n appartient pas a la race', function (): void {
    $refus = $this->creation->refus([
        'race' => 'Nain',
        'sous_race' => 'Haut-elfe',
        'classe' => 'Guerrier',
    ]);

    expect($refus['champ'])->toBe('sous_race')
        ->and($refus['message'])->toContain('appartient aux Elfes');
});

it('accepte une sous-race de la bonne race', function (): void {
    expect($this->creation->refus([
        'race' => 'Elfe',
        'sous_race' => 'Haut-elfe',
        'classe' => 'Magicien',
        'competences' => ['arcanes', 'histoire'],
    ]))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Les reponses du joueur
|--------------------------------------------------------------------------
*/

it('ne garde des reponses que ce que le jeu attend, et coupe le reste', function (): void {
    $propres = $this->creation->nettoyer([
        'race' => '  Nain  ',
        'classe' => 'Guerrier',
        'description' => str_repeat('a', 2000),
        'inconnu' => 'ne doit pas passer',
        'motivation' => '',
    ]);

    expect($propres)->toHaveKeys(['race', 'classe', 'description'])
        ->and($propres)->not->toHaveKey('inconnu')
        // Un champ vide n'entre pas : il irait dans le prompt pour rien.
        ->and($propres)->not->toHaveKey('motivation')
        ->and($propres['race'])->toBe('Nain')
        ->and(mb_strlen($propres['description']))->toBe(1500);
});

it('propose les races, les classes et leurs effets chiffres', function (): void {
    $questions = $this->creation->questions();

    expect($questions['races'])->toHaveCount(9)
        ->and($questions['classes'])->toHaveCount(12)
        ->and($questions['alignements'])->toHaveCount(9);

    $nain = collect($questions['races'])->firstWhere('nom', 'Nain');

    // La sous-race porte son bonus : il s'AJOUTE a celui de la race, et le
    // joueur doit voir ce que son choix pese avant de s'engager.
    expect($nain['bonus'])->toBe('+2 CON')
        ->and($nain['sous_races'])->toBe([
            ['nom' => 'Nain des collines', 'bonus' => '+1 SAG'],
        ]);

    $guerrier = collect($questions['classes'])->firstWhere('nom', 'Guerrier');

    expect($guerrier['de_de_vie'])->toBe('d10')
        ->and($guerrier['sauvegardes'])->toBe(['FOR', 'CON']);
});

/**
 * Un nom seul ne dit ni ce qu'on y fait ni la place qu'on tient dans le
 * groupe : chaque classe et chaque alignement portent leur aide au choix,
 * et l'ambiance se choisit dans une liste fermee, puisqu'elle part au MJ.
 */
it('decrit chaque classe et chaque alignement avant le choix', function (): void {
    $questions = $this->creation->questions();

    foreach ($questions['races'] as $race) {
        expect($race['description'])->toBeString()->not->toBe('');
    }

    foreach ($questions['classes'] as $classe) {
        expect($classe['description'])->toBeString()->not->toBe('');
    }

    foreach ($questions['alignements'] as $alignement) {
        expect($alignement['nom'])->toBeString()
            ->and($alignement['description'])->toBeString()->not->toBe('');
    }

    expect($questions['ambiances'])->not->toBeEmpty();
});

/** Le tirage est annonce AVANT : le joueur doit savoir qu'il n'y a pas de relance. */
it('annonce la methode de tirage avant de lancer', function (): void {
    expect($this->creation->questions()['tirage'])
        ->toHaveKey('expression', '4d6dl1')
        ->and($this->creation->questions()['tirage']['explication'])
        ->toContain('une seule fois');
});

/*
|--------------------------------------------------------------------------
| Les choix que les regles donnent au joueur
|--------------------------------------------------------------------------
|
| « Choisissez deux competences parmi... », « Choisissez un type d'ennemi
| jure parmi... » : les regles parlent au JOUEUR, pas au MJ. L'ecran de
| creation demande donc, et le serveur refuse ce qui manque ou ce qui sort
| de la liste, AVANT de payer l'appel.
*/

it('laisse un choix incomplet au MJ, mais refuse ce qui sort de la liste', function (): void {
    // Un choix partiel ou vide part au MJ, qui complete : le formulaire a
    // demande confirmation avant l'envoi.
    $partiel = $this->creation->refus([
        'race' => 'Nain', 'classe' => 'Guerrier', 'competences' => ['athletisme'],
    ]);

    $trop = $this->creation->refus([
        'race' => 'Nain', 'classe' => 'Guerrier',
        'competences' => ['athletisme', 'perception', 'survie'],
    ]);

    $horsListe = $this->creation->refus([
        'race' => 'Nain', 'classe' => 'Guerrier',
        'competences' => ['athletisme', 'arcanes'],
    ]);

    expect($partiel)->toBeNull()
        ->and($trop['champ'])->toBe('competences')
        ->and($trop['message'])->toContain('2 compétences')
        ->and($horsListe['champ'])->toBe('competences')
        ->and($horsListe['message'])->toContain('arcanes');
});

it('laisse le barde choisir librement ses trois competences', function (): void {
    expect($this->creation->refus([
        'race' => 'Humain', 'classe' => 'Barde',
        'competences' => ['arcanes', 'survie', 'representation'],
    ]))->toBeNull();
});

it('laisse un choix d aptitude vide au MJ et refuse ce qui sort du document', function (): void {
    $manquant = $this->creation->refus([
        'race' => 'Humain', 'classe' => 'Rôdeur',
        'competences' => ['survie', 'perception', 'discretion'],
        'terrain' => 'forêt',
    ]);

    $horsListe = $this->creation->refus([
        'race' => 'Humain', 'classe' => 'Rôdeur',
        'competences' => ['survie', 'perception', 'discretion'],
        'ennemi_jure' => 'paladins', 'terrain' => 'forêt',
    ]);

    expect($manquant)->toBeNull()
        ->and($horsListe['champ'])->toBe('ennemi_jure')
        ->and($horsListe['message'])->toContain('paladins');
});

/*
 * « Une langue supplementaire de votre choix » : le trait du haut-elfe et
 * la ligne des races humaine et demi-elfe parlent au joueur, et le MJ la
 * posait d'office (« Nain » sur un haut-elfe, constate le 8 decembre 2026).
 */
it('accepte la langue du peuple qui l accorde, et la laisse deleguable', function (): void {
    expect($this->creation->refus([
        'race' => 'Elfe', 'sous_race' => 'Haut-elfe', 'classe' => 'Magicien',
        'langue_supplementaire' => 'Nain',
    ]))->toBeNull()
        ->and($this->creation->refus([
            'race' => 'Humain', 'classe' => 'Guerrier',
            'langue_supplementaire' => 'Elfe',
        ]))->toBeNull()
        // Vide : le choix est delegue au MJ, comme les autres.
        ->and($this->creation->refus([
            'race' => 'Elfe', 'sous_race' => 'Haut-elfe', 'classe' => 'Magicien',
        ]))->toBeNull();
});

it('refuse la langue hors liste, ou donnee a un peuple qui n en offre pas', function (): void {
    // Le haut-elfe parle deja l'elfique : il n'est pas dans sa liste.
    $dejaParlee = $this->creation->refus([
        'race' => 'Elfe', 'sous_race' => 'Haut-elfe', 'classe' => 'Magicien',
        'langue_supplementaire' => 'Elfe',
    ]);

    $sansDroit = $this->creation->refus([
        'race' => 'Nain', 'classe' => 'Guerrier',
        'langue_supplementaire' => 'Gnome',
    ]);

    $sansRace = $this->creation->refus([
        'classe' => 'Guerrier',
        'langue_supplementaire' => 'Gnome',
    ]);

    expect($dejaParlee['champ'])->toBe('langue_supplementaire')
        ->and($dejaParlee['message'])->toContain('Elfe')
        ->and($sansDroit['champ'])->toBe('langue_supplementaire')
        ->and($sansDroit['message'])->toContain('ne donne pas')
        ->and($sansRace['champ'])->toBe('langue_supplementaire')
        ->and($sansRace['message'])->toContain('race');
});

it('garde la liste des competences au nettoyage', function (): void {
    $propres = $this->creation->nettoyer([
        'race' => 'Humain', 'classe' => 'Guerrier',
        'competences' => ['Athlétisme', '  perception ', '', 'Athlétisme'],
    ]);

    expect($propres['competences'])->toBe(['athletisme', 'perception']);
});
