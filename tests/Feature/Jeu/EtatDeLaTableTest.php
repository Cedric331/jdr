<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Enums\SceneStatus;
use App\Enums\TurnParticipationStatus;
use App\Enums\TurnStatus;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Companion;
use App\Models\DiceRoll;
use App\Models\Ruleset;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\CarteDuMonde;
use App\Systemes\Registre;

/**
 * Ce que le SERVEUR tient a la place du MJ.
 *
 * L'etat d'un combat et la date du jour se perdaient dans la prose : le MJ
 * les reecrivait a chaque tour, parfois differemment, et la table n'avait
 * aucun moyen de trancher. Ici ils sont verifies, conserves, affiches, et
 * rendus au MJ au tour suivant.
 *
 * La discipline de cout tient en une phrase : ils ne coutent RIEN tant
 * qu'ils n'existent pas, et quand ils existent ils vivent dans le bloc du
 * tour courant, jamais dans le prefixe mis en cache.
 */
beforeEach(function (): void {
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
    ]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $this->scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => SceneStatus::EnCours,
    ]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
    ]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);
});

/*
|--------------------------------------------------------------------------
| Le combat
|--------------------------------------------------------------------------
*/

it('garde l etat du combat pose par le MJ', function (): void {
    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'combat' => [
            'ordre' => ['Elwen', 'Orque éclaireur'],
            'adversaires' => [
                ['nom' => 'Orque éclaireur', 'pv' => 6, 'pv_max' => 12, 'au_contact_de' => 'Elwen'],
            ],
        ],
    ]);

    $combat = $this->partie->fresh()->combatEnCours();

    expect($combat['ordre'])->toBe(['Elwen', 'Orque éclaireur'])
        ->and($combat['adversaires'][0]['pv'])->toBe(6);
});

/**
 * Ces valeurs finissent sur l'ecran des joueurs : une valeur negative
 * donnerait une barre a l'envers, et des PV au-dessus du maximum une barre
 * qui deborde.
 */
it('borne ce que le MJ renvoie avant de l afficher', function (): void {
    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'combat' => [
            'ordre' => ['Elwen', '  '],
            'adversaires' => [
                ['nom' => 'Troll', 'pv' => 40, 'pv_max' => 20],
                ['nom' => 'Ombre', 'pv' => -5, 'pv_max' => 10],
                ['nom' => '   '],
            ],
        ],
    ]);

    $combat = $this->partie->fresh()->combatEnCours();

    expect($combat['ordre'])->toBe(['Elwen'])
        ->and($combat['adversaires'])->toHaveCount(2)
        ->and($combat['adversaires'][0]['pv'])->toBe(20)
        ->and($combat['adversaires'][1]['pv'])->toBe(0);
});

it('efface l encart quand le combat se termine', function (): void {
    $this->partie->forceFill(['combat' => ['ordre' => ['Elwen']]])->save();

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'combat' => ['termine' => true],
    ]);

    expect($this->partie->fresh()->combatEnCours())->toBeNull();
});

/**
 * On ne se bat pas d'une scene a l'autre : laisser l'encart allume ferait
 * croire a un ennemi encore debout.
 */
it('efface le combat quand la scene s acheve', function (): void {
    $this->partie->forceFill(['combat' => ['ordre' => ['Elwen']]])->save();

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'fin_de_scene' => true,
    ]);

    expect($this->partie->fresh()->combatEnCours())->toBeNull();
});

/*
|--------------------------------------------------------------------------
| La date
|--------------------------------------------------------------------------
*/

/**
 * Le MJ n'envoie que ce qui change, souvent le seul moment de la journee.
 * Remplacer effacerait la date.
 */
it('complete la date au lieu de la remplacer', function (): void {
    $applier = app(TurnOutcomeApplier::class);

    $applier->appliquer($this->tour, [
        'temps' => ['date' => '14e jour depuis Bree', 'moment' => 'matin', 'jours_ecoules' => 14],
    ]);

    $applier->appliquer($this->tour, ['temps' => ['moment' => 'nuit']]);

    $temps = $this->partie->fresh()->tempsDeJeu();

    expect($temps['date'])->toBe('14e jour depuis Bree')
        ->and($temps['moment'])->toBe('nuit')
        ->and($temps['jours_ecoules'])->toBe(14);
});

/*
|--------------------------------------------------------------------------
| Ce que ca coute au prompt
|--------------------------------------------------------------------------
*/

/**
 * Hors combat et sans date posee, pas une ligne n'est ajoutee. C'est le cas
 * le plus frequent : la table se bat quelques tours par seance.
 */
it('n ajoute rien au prompt quand il n y a ni combat ni date', function (): void {
    $blocs = app(ContextBuilder::class)->construire($this->tour)->blocs;

    $tourCourant = collect($blocs)->firstWhere('nom', 'tour_courant');

    expect($tourCourant->contenu)->not->toContain('Ce que le serveur tient');
});

/**
 * Quand il existe, l'etat est rendu au MJ : c'est la contrepartie de le lui
 * avoir pris, il ne le retient plus.
 */
it('rend l etat au MJ dans le bloc du tour courant', function (): void {
    $this->partie->forceFill([
        'combat' => [
            'ordre' => ['Elwen', 'Troll'],
            'adversaires' => [['nom' => 'Troll', 'pv' => 8, 'pv_max' => 20, 'au_contact_de' => 'Elwen']],
        ],
        'temps' => ['date' => '14e jour depuis Bree', 'moment' => 'nuit'],
    ])->save();

    $blocs = app(ContextBuilder::class)->construire($this->tour->fresh())->blocs;

    $tourCourant = collect($blocs)->firstWhere('nom', 'tour_courant');
    $systeme = collect($blocs)->firstWhere('nom', 'systeme');

    expect($tourCourant->contenu)
        ->toContain('Initiative : Elwen > Troll')
        ->toContain('PV 8/20')
        ->toContain('14e jour depuis Bree')
        // Jamais dans le prefixe : un etat qui change a chaque tour ferait
        // sauter le cache de tout ce qui le suit.
        ->and($systeme->contenu)->not->toContain('Initiative')
        ->and($tourCourant->cachable)->toBeFalse();
});

/**
 * Les positions connues sont rappelees a CHAQUE tour, comme la date : le
 * serveur les tient, le MJ ne declare que les changements. Sans ce rappel,
 * il oubliait ou en etait chacun et les fanions de la carte ne bougeaient
 * plus, et sur une table dispersee il ne savait plus qui est ou. Jamais
 * dans le prefixe en cache, et pas une ligne quand personne n'est place.
 */
it('rappelle au MJ la position de chaque personnage, hors du cache', function (): void {
    $autre = User::factory()->create(['name' => 'Thrain']);
    $this->partie->members()->attach($autre->id, ['role' => CampaignRole::Joueur->value]);
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $autre->id,
        'name' => 'Thrain',
    ]);

    // La compagnie est DISPERSEE : chaque personnage a sa ligne.
    $carte = app(CarteDuMonde::class);
    $carte->positionner($this->partie, 'Elwen', 'Bree');
    $carte->positionner($this->partie, 'Thrain', 'Fondcombe');

    $blocs = app(ContextBuilder::class)->construire($this->tour->fresh())->blocs;
    $tourCourant = collect($blocs)->firstWhere('nom', 'tour_courant');
    $systeme = collect($blocs)->firstWhere('nom', 'systeme');

    expect($tourCourant->contenu)
        ->toContain('Positions connues : Elwen — Bree ; Thrain — Fondcombe')
        ->toContain('carte.positions')
        ->and($systeme->contenu)->not->toContain('Positions connues');
});

/**
 * Audit Haiku du 8 decembre 2026, deuxieme passe : le schema allege porte
 * desormais des versions PLATES de `menaces` et `compagnons`, leurs
 * instructions partent donc a tous. Seul le plan tactique lui reste
 * inaccessible : la consigne lui demande les PIONS, et dit que le serveur
 * posera la grille.
 */
it('adapte au modele allege la seule consigne qu il ne peut pas suivre, le plan', function (): void {
    AiModel::query()->where('model_id', 'modele-test')->sole()
        ->update(['cloture_allegee' => true]);

    $this->partie->forceFill([
        'combat' => [
            'ordre' => ['Elwen', 'Troll'],
            'adversaires' => [['nom' => 'Troll', 'pv' => 8, 'pv_max' => 20]],
        ],
        'threats' => [[
            'cle' => 'suiveur',
            'titre' => 'Le suiveur',
            'etapes' => 4,
            'avancement' => 1,
        ]],
    ])->save();

    Companion::factory()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Faelon',
    ]);

    $tourCourant = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')
        ->contenu;

    expect($tourCourant)
        // Les champs plats existent pour lui : les instructions reviennent.
        ->toContain('a tenir a jour par `compagnons`')
        ->toContain('Faelon')
        ->toContain('`menaces` pour les faire avancer')
        ->toContain('Le suiveur')
        // Le plan, lui, est pose par le serveur : on ne demande que les pions.
        ->toContain('Le serveur posera la grille')
        ->not->toContain('Envoie `combat.plan`');
});

/**
 * Les champs plats de l'allege suffisent au serveur : une menace sans
 * `etapes` recoit sa jauge de 4, un compagnon sans valeur de combat recoit
 * les defauts de la table, et des pions sans plan recoivent leur grille.
 */
it('cree menace, compagnon et grille depuis les champs plats de l allege', function (): void {
    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'menaces' => [['cle' => 'suiveur', 'titre' => 'Le suiveur', 'avance_de' => 1]],
        'compagnons' => [['nom' => 'Faelon', 'pv' => 7]],
        'combat' => [
            'ordre' => ['Elwen', 'Troll'],
            'adversaires' => [['nom' => 'Troll', 'pv' => 8, 'pv_max' => 20]],
            'positions' => [
                ['nom' => 'Elwen', 'case' => 'B3', 'camp' => 'allie'],
                ['nom' => 'Troll', 'case' => 'J9', 'camp' => 'ennemi'],
            ],
        ],
    ]);

    $this->partie->refresh();

    $menace = collect($this->partie->menaces())->firstWhere('cle', 'suiveur');
    $compagnon = $this->partie->companions()->sole();
    $combat = $this->partie->combatEnCours();

    expect($menace['etapes'])->toBe(4)
        ->and($menace['avancement'])->toBe(1)
        ->and($compagnon->name)->toBe('Faelon')
        ->and($compagnon->hp)->toBe(7)
        ->and($compagnon->combat_value)->toBe(10)
        // La grille posee par le serveur couvre les cases declarees.
        ->and($combat['plan']['largeur'])->toBeGreaterThanOrEqual(10)
        ->and($combat['plan']['hauteur'])->toBeGreaterThanOrEqual(9)
        ->and(collect($combat['positions'])->pluck('nom')->all())
        ->toBe(['Elwen', 'Troll']);
});

it('reclame le plan et les champs complets a un modele qui les a', function (): void {
    $this->partie->forceFill([
        'combat' => [
            'ordre' => ['Elwen', 'Troll'],
            'adversaires' => [['nom' => 'Troll', 'pv' => 8, 'pv_max' => 20]],
        ],
        'threats' => [[
            'cle' => 'suiveur',
            'titre' => 'Le suiveur',
            'etapes' => 4,
            'avancement' => 1,
        ]],
    ])->save();

    $tourCourant = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')
        ->contenu;

    expect($tourCourant)
        ->toContain('Envoie `combat.plan`')
        ->toContain('`menaces` pour les faire avancer');
});

/**
 * Marathon du 8 decembre 2026 : quarante tours, et pas UNE fin de scene.
 * Depart, voyage, separation, retour, tout tenait dans la scene
 * d'ouverture, et le sommaire, le livre et le rappel des quetes
 * s'appauvrissaient d'autant. Le serveur rappelle donc la scene qui
 * s'eternise, periodiquement (12 tours puis tous les 6), jamais a chaque
 * tour : un rappel permanent finit par se lire comme du decor.
 */
it('rappelle la scene qui s eternise, a douze tours puis tous les six', function (): void {
    // Onze tours de plus que celui du beforeEach : la scene en compte 12.
    foreach (range(2, 12) as $numero) {
        Turn::factory()->create([
            'campaign_id' => $this->partie->id,
            'scene_id' => $this->scene->id,
            'number' => $numero,
        ]);
    }

    $contenu = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)->toContain('Cette scène dure depuis 12 tours')
        ->toContain('fin_de_scene');

    // Treizieme tour : le rappel se tait jusqu'au prochain multiple de six.
    Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
        'number' => 13,
    ]);

    expect(collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu)
        ->not->toContain('Cette scène dure');
});

it('ne derange pas une scene courte avec le rappel de fin', function (): void {
    expect(collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu)
        ->not->toContain('Cette scène dure');
});

it('ne dit rien des positions quand personne n est place', function (): void {
    $blocs = app(ContextBuilder::class)->construire($this->tour->fresh())->blocs;

    expect(collect($blocs)->firstWhere('nom', 'tour_courant')->contenu)
        ->not->toContain('Positions connues');
});

/*
|--------------------------------------------------------------------------
| Le schema
|--------------------------------------------------------------------------
*/

it('propose le combat et la date dans la sortie du MJ', function (): void {
    $schema = app(ToolRegistry::class)
        ->definitionCloture($this->partie)['input_schema']['properties'];

    expect($schema)->toHaveKey('combat')
        ->and($schema)->toHaveKey('temps')
        ->and($schema['combat']['properties'])->toHaveKeys(['termine', 'ordre', 'adversaires']);
});

/*
|--------------------------------------------------------------------------
| Les des, rappeles la ou l'oubli se produit
|--------------------------------------------------------------------------
|
| « Tous les jets sont faits avec un script et affiches » (section 1).
| L'obligation est deja dans la definition de l'outil et dans le bloc
| systeme, tous deux en cache, donc lue une fois puis relue de loin. Sur
| une vraie partie, plusieurs rounds ont ete resolus sans un seul jet :
| attaques et degats decides dans la prose. Le rappel vit donc dans le
| bloc du tour courant, a quelques lignes de l'action.
*/
it('rappelle l obligation de lancer les des pendant un combat', function (): void {
    $this->partie->forceFill([
        'combat' => ['ordre' => ['Elwen', 'Troll'], 'adversaires' => []],
    ])->save();

    $blocs = app(ContextBuilder::class)->construire($this->tour->fresh())->blocs;

    $tourCourant = collect($blocs)->firstWhere('nom', 'tour_courant');
    $systeme = collect($blocs)->firstWhere('nom', 'systeme');

    expect($tourCourant->contenu)
        ->toContain('COMBAT EN COURS')
        ->toContain('lancer_des')
        // Un jet secret se lance quand meme : la section 16 le masque,
        // elle ne dispense pas de le lancer.
        ->toContain('cache')
        // Jamais dans le prefixe : il ferait sauter le cache a chaque tour.
        ->and($systeme->contenu)->not->toContain('COMBAT EN COURS')
        ->and($tourCourant->cachable)->toBeFalse();
});

/** Hors combat, pas un token : on se bat quelques tours par seance. */
it('ne rappelle rien hors combat', function (): void {
    $blocs = app(ContextBuilder::class)->construire($this->tour)->blocs;

    expect(collect($blocs)->firstWhere('nom', 'tour_courant')->contenu)
        ->not->toContain('COMBAT EN COURS');
});

/**
 * Un rappel permanent finit par se lire comme du decor : celui-ci ne
 * s'ajoute qu'apres un round reellement resolu sans jet.
 */
it('signale au MJ un round precedent resolu sans aucun jet', function (): void {
    $this->partie->forceFill([
        'combat' => ['ordre' => ['Elwen', 'Troll'], 'adversaires' => []],
    ])->save();

    Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->tour->scene_id,
        'number' => $this->tour->number - 1,
        'status' => TurnStatus::Resolu,
    ]);

    $contenu = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)->toContain('sans AUCUN jet');
});

it('ne signale rien quand le round precedent a lance des des', function (): void {
    $this->partie->forceFill([
        'combat' => ['ordre' => ['Elwen', 'Troll'], 'adversaires' => []],
    ])->save();

    $precedent = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->tour->scene_id,
        'number' => $this->tour->number - 1,
        'status' => TurnStatus::Resolu,
    ]);

    DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => $precedent->id,
    ]);

    $contenu = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)->not->toContain('sans AUCUN jet');
});

/*
|--------------------------------------------------------------------------
| Le silence d'un joueur est une reponse
|--------------------------------------------------------------------------
|
| Seuls les joueurs ayant agi apparaissaient dans le tour : celui qui
| n'avait rien dit etait un blanc, et un blanc se remplit tout seul. Le MJ
| faisait alors agir son personnage, le plus souvent pour en aider un
| autre, alors que son joueur n'avait rien demande.
*/
it('nomme les joueurs qui n ont rien dit', function (): void {
    $muet = User::factory()->create(['name' => 'Taciturne']);
    $this->partie->members()->attach($muet->id, [
        'role' => CampaignRole::Joueur->value,
    ]);
    $this->tour->participants()->attach($muet->id, [
        'status' => TurnParticipationStatus::EnAttente->value,
    ]);

    $contenu = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)
        ->toContain('<silencieux>')
        ->toContain('Taciturne')
        // Nommer les actes plutot que de dire « ils ne font rien » : c'est
        // sur un objet ramasse que la consigne generale avait cede.
        ->toContain('AUCUN acte')
        ->toContain('ne ramassent rien')
        ->toContain('Rien n\'entre dans leur inventaire');
});

/** Tous ont parle : pas une ligne, donc pas un token. */
it('ne nomme personne quand toute la table a agi', function (): void {
    $contenu = collect(app(ContextBuilder::class)->construire($this->tour)->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)->not->toContain('<silencieux>');
});

/**
 * La consigne, elle, est permanente : elle vit dans le bloc systeme, donc
 * en cache, et ne coute son plein tarif qu'une fois.
 */
it('interdit au MJ de jouer a la place des joueurs', function (): void {
    $systeme = collect(app(ContextBuilder::class)->construire($this->tour)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('Les joueurs decident')
        // Le cas le plus frequent, et celui qui a ete constate en partie.
        ->toContain('aucun bonus d\'aide')
        ->and($systeme->cachable)->toBeTrue();
});

/**
 * Un panier de vivres pose dans une salle, que personne n'avait dit
 * ramasser, s'est retrouve dans un inventaire : le MJ l'avait decide.
 *
 * La consigne qui existait interdisait AUSSI de faire parler ou se
 * deplacer un personnage, ce qui est le liant ordinaire du recit : trop
 * large, elle se faisait enfreindre partout, et plus rien ne la tenait la
 * ou elle comptait. Elle passe donc par une ligne nette : le liant au MJ,
 * l'ACTE au joueur, et le test de l'acte est qu'il changerait une fiche.
 */
it('separe le liant du recit, qui appartient au MJ, de l acte, qui ne lui appartient pas', function (): void {
    $systeme = collect(app(ContextBuilder::class)->construire($this->tour)->blocs)
        ->firstWhere('nom', 'systeme')->contenu;

    expect($systeme)
        // Les actes nommes un par un : une liste se suit mieux qu'un
        // principe, et c'est elle qui manquait.
        ->toContain('ramasser')
        ->toContain('utiliser')
        ->toContain('ouvrir')
        // Le critere, pour tout ce que la liste n'a pas prevu.
        ->toContain('changerait-il sa fiche')
        // Et le liant, explicitement RENDU au MJ : sans cela, la consigne
        // interdit aussi de faire marcher un personnage sur le chemin
        // qu'il vient de prendre.
        ->toContain('LE LIANT DU RECIT t\'appartient');
});

/*
|--------------------------------------------------------------------------
| Les indices, eteints par defaut
|--------------------------------------------------------------------------
|
| Le MJ terminait ses tours en indiquant quoi faire (« pour passer, vous
| pouvez utiliser tel objet »). Chercher EST le jeu : le souffler, c'est
| jouer a la place de la table par un autre chemin que de lui prendre ses
| actions. L'aide garde sa place a certaines tables, d'ou un reglage.
*/
it('interdit au MJ de souffler la solution par defaut', function (): void {
    $systeme = collect(app(ContextBuilder::class)->construire($this->tour)->blocs)
        ->firstWhere('nom', 'systeme');

    expect($systeme->contenu)
        ->toContain('Tu ne souffles pas la solution')
        ->toContain('AUCUNE action')
        ->not->toContain('Les indices sont ouverts')
        // La consigne vit dans le prefixe mis en cache : elle ne coute son
        // plein tarif qu'une fois.
        ->and($systeme->cachable)->toBeTrue();
});

it('autorise une piste quand l hote a ouvert les indices', function (): void {
    $this->partie->forceFill([
        'settings' => [...$this->partie->settings, 'indices_mj' => true],
    ])->save();

    $systeme = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'systeme')->contenu;

    expect($systeme)
        ->toContain('Les indices sont ouverts')
        ->not->toContain('Tu ne souffles pas la solution')
        // Une piste se montre, elle ne s'execute pas : ouvrir les indices
        // ne rouvre pas le droit d'agir a la place des joueurs.
        ->toContain('Montrer la corde n\'est pas la nouer');
});

/*
|--------------------------------------------------------------------------
| La montee de niveau, rappelee quand la question se pose
|--------------------------------------------------------------------------
|
| Ce jeu monte aux paliers de l'histoire et ne compte aucune experience,
| decision actee. Mais rien ne le rappelait au MJ : le champ existait
| dans sa sortie, il ne s'en servait pas, et une table restait au niveau
| 1 non par decision mais par oubli.
*/
it('demande au MJ de penser au niveau quand une scene vient de s ouvrir', function (): void {
    // Une table de D&D : c'est ce jeu qui monte aux paliers d'histoire.
    $partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create([
            'slug' => 'dnd5e', 'systeme' => 'dnd5e',
        ])->id,
    ]);

    // La deuxieme scene : la premiere n'a encore rien ferme.
    foreach ([1, 2] as $numero) {
        $scene = Scene::factory()->create([
            'campaign_id' => $partie->id,
            'number' => $numero,
        ]);
    }

    $premier = Turn::factory()->create([
        'campaign_id' => $partie->id,
        'scene_id' => $scene->id,
        'number' => 1,
        'status' => TurnStatus::Ouvert,
    ]);

    $contenu = collect(app(ContextBuilder::class)->construire($premier)->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)
        ->toContain('<etape>')
        ->toContain('etape de l\'histoire')
        // Et surtout : pas de montee sans raison.
        ->toContain('seulement si oui');
});

/** Pendant une scene, la question ne se pose pas : pas un token. */
it('ne redemande rien au fil d une scene deja commencee', function (): void {
    $contenu = collect(app(ContextBuilder::class)->construire($this->tour)->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)->not->toContain('<etape>');
});

/**
 * La Terre du Milieu compte l'experience (section 8) : ses paliers
 * tombent tout seuls, et ce rappel l'en ferait sortir.
 */
it('ne rappelle aucune etape au jeu qui compte l experience', function (): void {
    expect(app(Registre::class)->pour('terre-du-milieu')->rappelDEtape())
        ->toBeNull()
        ->and(app(Registre::class)->pour('dnd5e')->rappelDEtape())
        ->toContain('niveau');
});

/*
|--------------------------------------------------------------------------
| Le plan tactique
|--------------------------------------------------------------------------
|
| Ce que le MJ renvoie finit dessine sur l'ecran des joueurs : une grille
| de mille cases bloquerait le navigateur, et une case hors du plan
| poserait un pion dans le vide.
*/
it('borne le plan et refuse les cases hors de la grille', function (): void {
    $applier = app(TurnOutcomeApplier::class);
    $valide = new ReflectionMethod($applier, 'combatValide');
    $valide->setAccessible(true);

    $combat = $valide->invoke($applier, [
        'ordre' => ['Elwen', 'Troll'],
        'plan' => [
            'largeur' => 400, 'hauteur' => 3, 'echelle_m' => 0,
            'decor' => [
                ['type' => 'eau', 'cases' => ['A3', 'Z9']],
                ['type' => 'piege', 'cases' => ['B1']],
            ],
        ],
        'positions' => [
            ['nom' => 'Elwen', 'case' => 'b2', 'camp' => 'allie'],
            ['nom' => 'Troll', 'case' => 'Z9', 'camp' => 'ennemi'],
        ],
    ], []);

    expect($combat['plan']['largeur'])
        ->toBe(ToolRegistry::PLAN_COTE_MAX)
        // Une echelle nulle rendrait « a 0 m » de tout, partout.
        ->and($combat['plan']['echelle_m'])->toBe(1.5)
        // Un type de terrain inconnu n'a pas de couleur : il saute.
        ->and($combat['plan']['decor'])->toHaveCount(1)
        ->and($combat['plan']['decor'][0]['cases'])->toBe(['A3'])
        // La case est normalisee, et celle du troll n'existe pas.
        ->and($combat['positions'])->toHaveCount(1)
        ->and($combat['positions'][0]['case'])->toBe('B2');
});

/**
 * Le terrain ne bouge pas d'un round a l'autre : le faire redecrire se
 * paierait en tokens de sortie, les plus chers, pour rien.
 */
it('garde le plan quand le MJ ne renvoie que les positions', function (): void {
    $applier = app(TurnOutcomeApplier::class);
    $valide = new ReflectionMethod($applier, 'combatValide');
    $valide->setAccessible(true);

    $precedent = ['plan' => ['largeur' => 6, 'hauteur' => 3, 'echelle_m' => 1.5, 'decor' => []]];

    $combat = $valide->invoke($applier, [
        'ordre' => ['Elwen'],
        'positions' => [['nom' => 'Elwen', 'case' => 'C2']],
    ], $precedent);

    expect($combat['plan']['largeur'])->toBe(6)
        ->and($combat['positions'][0]['case'])->toBe('C2');
});

/** Un champ facultatif que rien ne reclame n'est jamais rempli. */
it('reclame un plan quand le combat s ouvre sans terrain', function (): void {
    $this->partie->forceFill([
        'combat' => ['ordre' => ['Elwen', 'Troll'], 'adversaires' => []],
    ])->save();

    $contenu = collect(app(ContextBuilder::class)->construire($this->tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')->contenu;

    expect($contenu)->toContain('Aucun plan');
});

it('rend le plan au MJ au lieu de le lui faire retenir', function (): void {
    $this->partie->forceFill([
        'combat' => [
            'ordre' => ['Elwen', 'Troll'],
            'adversaires' => [],
            'plan' => [
                'largeur' => 6, 'hauteur' => 3, 'echelle_m' => 1.5,
                'decor' => [['type' => 'eau', 'cases' => ['A3'], 'nom' => 'la fosse']],
            ],
            'positions' => [['nom' => 'Elwen', 'case' => 'B2', 'camp' => 'allie']],
        ],
    ])->save();

    $blocs = app(ContextBuilder::class)->construire($this->tour->fresh())->blocs;
    $tourCourant = collect($blocs)->firstWhere('nom', 'tour_courant');

    expect($tourCourant->contenu)
        ->toContain('Plan : 6 x 3 cases de 1.5 m')
        ->toContain('la fosse')
        ->toContain('Elwen en B2')
        ->not->toContain('Aucun plan')
        // Jamais dans le prefixe : il change a chaque round.
        ->and($tourCourant->cachable)->toBeFalse();
});
