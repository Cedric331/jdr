<?php

declare(strict_types=1);

use App\Enums\CharacterStatus;
use App\Enums\MessageChannel;
use App\Enums\SceneStatus;
use App\Events\CharacterUpdated;
use App\Events\JournalEnrichi;
use App\Events\PrivateMessage;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\JournalEntry;
use App\Models\Message;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\TurnOutcomeApplier;
use Illuminate\Support\Facades\Event;

/**
 * `cloturer_tour` est la seule sortie d'ecriture du MJ.
 *
 * Tout ce qui en vient est verifie ici avant d'etre ecrit : la
 * specification l'exige, et c'est ce qui empeche une incoherence de l'IA de
 * devenir une incoherence de la partie.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create(['name' => 'Cedric']);
    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id);

    $this->scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'number' => 1,
        'status' => SceneStatus::EnCours,
    ]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
    ]);

    $this->elwen = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
        'sheet' => [
            'caracteristiques' => ['force' => 12, 'endurance' => 14, 'dexterite' => 15],
            'pv' => ['actuels' => 24, 'max' => 24],
            'xp' => 40,
            'argent_pa' => 32,
            'inventaire' => [
                ['nom' => 'Arc long', 'degats' => '1d8'],
                ['nom' => 'Flèches', 'quantite' => 12],
            ],
            'etats' => [],
        ],
    ]);

    $this->applier = app(TurnOutcomeApplier::class);
});

/*
|--------------------------------------------------------------------------
| Messages prives
|--------------------------------------------------------------------------
*/

it('adresse un message prive au bon joueur, nomme par son personnage', function (): void {
    Event::fake([PrivateMessage::class]);

    $this->applier->appliquer($this->tour, [
        'messages_prives' => [
            ['joueur' => 'Elwen', 'contenu' => 'La bourse contient 14 pa.'],
        ],
    ]);

    $message = Message::where('channel', MessageChannel::PriveMj)->first();

    expect($message->recipient_user_id)->toBe($this->joueur->id)
        ->and($message->author_type->value)->toBe('mj');

    Event::assertDispatched(PrivateMessage::class);
});

it('accepte aussi le nom du joueur', function (): void {
    $this->applier->appliquer($this->tour, [
        'messages_prives' => [['joueur' => 'Cedric', 'contenu' => 'Tu entends un bruit.']],
    ]);

    expect(Message::first()->recipient_user_id)->toBe($this->joueur->id);
});

it('rejette un message prive adresse a un inconnu', function (): void {
    $rapport = $this->applier->appliquer($this->tour, [
        'messages_prives' => [['joueur' => 'Gandalf', 'contenu' => 'Secret.']],
    ]);

    expect(Message::count())->toBe(0)
        ->and($rapport['rejete'])->toHaveCount(1)
        ->and($rapport['rejete'][0])->toContain('Gandalf');
});

/*
|--------------------------------------------------------------------------
| Fiches
|--------------------------------------------------------------------------
*/

it('applique une perte de PV et trace la revision', function (): void {
    Event::fake([CharacterUpdated::class]);

    $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Elwen', 'pv' => 17, 'raison' => 'Coup de cimeterre'],
        ],
    ]);

    $elwen = $this->elwen->fresh();

    expect($elwen->pvActuels())->toBe(17)
        ->and($elwen->version)->toBe(2)
        ->and($elwen->revisions()->count())->toBe(1)
        ->and($elwen->revisions()->first()->reason)->toBe('Coup de cimeterre');

    Event::assertDispatched(CharacterUpdated::class);
});

it('met a jour la ligne d etat injectee a chaque tour', function (): void {
    $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Elwen', 'pv' => 20, 'xp' => 55]],
    ]);

    expect($this->elwen->fresh()->compact_line)
        ->toContain('Elwen')
        ->toContain('PV 20/24')
        ->toContain('XP 55')
        ->toContain('Flèches 12');
});

/**
 * Les bornes sont verifiees cote serveur : c'est la difference entre une
 * erreur de l'IA et une incoherence durable de la partie.
 */
it('rejette des PV au-dessus du maximum sans rien modifier', function (): void {
    $rapport = $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Elwen', 'pv' => 99]],
    ]);

    expect($this->elwen->fresh()->pvActuels())->toBe(24)
        ->and($rapport['rejete'])->toHaveCount(1)
        ->and($rapport['rejete'][0])->toContain('hors bornes');
});

/**
 * « 2 PV moins 5 degats » est une sortie plausible du MJ. Rejeter des PV
 * negatifs ferait SURVIVRE le personnage a sa propre mort : on borne a 0,
 * et 0 PV tue (section 5), exactement ce que le MJ voulait dire.
 */
it('borne un coup mortel en PV negatifs a zero, et la mort s applique', function (): void {
    $rapport = $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Elwen', 'pv' => -5, 'raison' => 'Un coup de masse.']],
    ]);

    $elwen = $this->elwen->fresh();

    expect($elwen->pvActuels())->toBe(0)
        ->and($elwen->status)->toBe(CharacterStatus::Mort)
        ->and($rapport['rejete'])->toBeEmpty();
});

/**
 * La mort est definitive (section 5) : un `statut: vivant` au tour suivant
 * ne ressuscite personne, quoi qu'en dise la cloture.
 */
it('refuse de ressusciter un personnage mort par un statut vivant', function (): void {
    $this->elwen->forceFill(['status' => CharacterStatus::Mort])->save();

    $rapport = $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Elwen', 'statut' => 'vivant', 'pv' => 10, 'raison' => 'Il respire encore.'],
        ],
    ]);

    expect($this->elwen->fresh()->status)->toBe(CharacterStatus::Mort)
        ->and($rapport['rejete'][0])->toContain('ne se defait pas');
});

/**
 * Meme fin sans retour du cote de l'Ombre (section 20).
 */
it('refuse de ramener un personnage perdu dans l Ombre', function (): void {
    $this->elwen->forceFill(['status' => CharacterStatus::Perdu])->save();

    $rapport = $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [
            ['personnage' => 'Elwen', 'statut' => 'vivant', 'raison' => 'Elle revient a elle.'],
        ],
    ]);

    expect($this->elwen->fresh()->status)->toBe(CharacterStatus::Perdu)
        ->and($rapport['rejete'][0])->toContain('ne se defait pas');
});

it('rejette un gain d XP negatif', function (): void {
    $rapport = $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Elwen', 'xp' => -10]],
    ]);

    expect($this->elwen->fresh()->sheet['xp'])->toBe(40)
        ->and($rapport['rejete'][0])->toContain('xp');
});

/**
 * Regles section 5 : a 0 PV le personnage meurt, definitivement. La regle
 * ne depend pas de ce que le MJ a pense a renseigner.
 */
it('declare mort un personnage tombe a zero, meme sans statut fourni', function (): void {
    $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Elwen', 'pv' => 0]],
    ]);

    expect($this->elwen->fresh()->status)->toBe(CharacterStatus::Mort);
});

/*
 * Constate sur Haiku au tour 20 d'une partie longue : une section rendue en
 * CHAINE la ou un tableau est attendu levait un TypeError APRES l'appel
 * paye, et le tour passait en echec. Une section illisible est un rejet,
 * pas une exception : le reste de la cloture s'applique.
 */
it('rejette une section du mauvais type sans faire echouer le tour', function (): void {
    $rapport = $this->applier->appliquer($this->tour, [
        'narration' => 'Le tour continue.',
        'modifications_personnages' => 'Elwen perd 2 PV',
        'journal' => [[
            'type' => 'lieu', 'cle' => 'bree', 'titre' => 'Bree', 'contenu' => 'Le village.',
        ]],
    ]);

    expect($rapport['rejete'][0])->toContain('modifications_personnages')
        ->and($rapport['applique']['journal'])->toBe(1);
});

it('rejette une modification pour un personnage absent de la partie', function (): void {
    $rapport = $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Boromir', 'pv' => 10]],
    ]);

    expect($rapport['rejete'][0])->toContain('introuvable')
        ->and($rapport['applique']['personnages'])->toBe(0);
});

it('ajoute et retire des objets de l inventaire', function (): void {
    $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [[
            'personnage' => 'Elwen',
            'inventaire_ajoute' => [['nom' => 'Corde', 'quantite' => 1]],
            'inventaire_retire' => ['Arc long'],
        ]],
        // La garde des acquisitions exige une source : l'objet trouve
        // s'inscrit au journal dans la meme cloture, la trace precede
        // l'objet.
        'journal' => [[
            'type' => 'objet', 'cle' => 'corde-trouvee',
            'titre' => 'Corde', 'contenu' => 'Une corde solide, trouvee dans la reserve.',
        ]],
    ]);

    $noms = collect($this->elwen->fresh()->sheet['inventaire'])->pluck('nom');

    expect($noms)->toContain('Corde')
        ->not->toContain('Arc long');
});

it('refuse un statut inconnu', function (): void {
    $rapport = $this->applier->appliquer($this->tour, [
        'modifications_personnages' => [['personnage' => 'Elwen', 'statut' => 'zombie']],
    ]);

    expect($rapport['rejete'][0])->toContain('Statut inconnu')
        ->and($this->elwen->fresh()->status)->toBe(CharacterStatus::Vivant);
});

/*
|--------------------------------------------------------------------------
| Journal
|--------------------------------------------------------------------------
*/

it('cree une entree de journal', function (): void {
    $this->applier->appliquer($this->tour, [
        'journal' => [[
            'type' => 'pnj',
            'cle' => 'prosper',
            'titre' => 'Prosper Poiredebeurré',
            'contenu' => 'Aubergiste du Poney Fringant.',
            'meta' => ['attitude' => 'amical'],
        ]],
    ]);

    $entree = JournalEntry::first();

    expect($entree->title)->toBe('Prosper Poiredebeurré')
        ->and($entree->attitude())->toBe('amical');
});

/**
 * La cle rend la mise a jour idempotente : revenir sur un PNJ met a jour
 * son entree au lieu d'en creer une seconde, ce qui ferait grossir le
 * journal et bruiterait la recherche.
 */
it('met a jour une entree existante au lieu de la dupliquer', function (): void {
    foreach (['Aubergiste.', 'Aubergiste, devenu méfiant.'] as $contenu) {
        $this->applier->appliquer($this->tour, [
            'journal' => [[
                'type' => 'pnj',
                'cle' => 'prosper',
                'titre' => 'Prosper',
                'contenu' => $contenu,
            ]],
        ]);
    }

    expect(JournalEntry::count())->toBe(1)
        ->and(JournalEntry::first()->content)->toBe('Aubergiste, devenu méfiant.');
});

/**
 * Le journal se remplissait en silence.
 *
 * Le MJ y inscrit les PNJ, les lieux et les quetes pendant qu'on lit le
 * recit, et le panneau n'etait rafraichi qu'au chargement de la page : une
 * table a joue trois heures sans voir qu'un carnet se remplissait a cote
 * d'elle.
 */
it('previent la table quand le journal s enrichit', function (): void {
    Event::fake([JournalEnrichi::class]);

    $this->applier->appliquer($this->tour, [
        'journal' => [
            [
                'type' => 'pnj',
                'cle' => 'prosper',
                'titre' => 'Prosper Poiredebeurré',
                'contenu' => 'Aubergiste.',
            ],
            [
                'type' => 'lieu',
                'cle' => 'poney',
                'titre' => 'Le Poney Fringant',
                'contenu' => 'Une auberge.',
            ],
        ],
    ]);

    Event::assertDispatched(JournalEnrichi::class, function ($evenement): bool {
        // UN seul avis pour un tour qui pose un PNJ et un lieu : deux
        // notifications a la file se chassent l'une l'autre.
        return count($evenement->entrees) === 2
            // Le type et le titre suffisent a l'avis. Le contenu reste au
            // panneau : une entree de lieu fait plusieurs paragraphes, et
            // la diffusion Reverb a deja ete refusee une fois pour taille.
            && $evenement->entrees[0]['libelle'] === 'PNJ'
            && $evenement->entrees[0]['titre'] === 'Prosper Poiredebeurré'
            && ! array_key_exists('contenu', $evenement->entrees[0])
            && $evenement->entrees[0]['nouvelle'] === true;
    });
});

/**
 * Revoir un PNJ met a jour son entree : ce n'est pas une decouverte, et
 * l'avis ne doit pas le presenter comme telle.
 */
it('distingue une entree neuve d une mise a jour', function (): void {
    $entree = [
        'type' => 'pnj',
        'cle' => 'prosper',
        'titre' => 'Prosper',
        'contenu' => 'Aubergiste.',
    ];

    $this->applier->appliquer($this->tour, ['journal' => [$entree]]);

    Event::fake([JournalEnrichi::class]);

    $this->applier->appliquer($this->tour, [
        'journal' => [[...$entree, 'contenu' => 'Aubergiste, devenu méfiant.']],
    ]);

    Event::assertDispatched(
        JournalEnrichi::class,
        fn ($evenement): bool => $evenement->entrees[0]['nouvelle'] === false,
    );
});

/** Un tour sans entree de journal ne diffuse rien, donc ne coute rien. */
it('ne previent personne quand le journal ne bouge pas', function (): void {
    Event::fake([JournalEnrichi::class]);

    $this->applier->appliquer($this->tour, ['narration' => 'Rien ne bouge.']);

    Event::assertNotDispatched(JournalEnrichi::class);
});

it('rejette une entree de journal mal formee', function (): void {
    $rapport = $this->applier->appliquer($this->tour, [
        'journal' => [
            ['type' => 'licorne', 'cle' => 'x', 'titre' => 'T', 'contenu' => 'C'],
            ['type' => 'pnj', 'cle' => '', 'titre' => 'T', 'contenu' => 'C'],
        ],
    ]);

    expect(JournalEntry::count())->toBe(0)
        ->and($rapport['rejete'])->toHaveCount(2);
});

/*
|--------------------------------------------------------------------------
| Fin de scene
|--------------------------------------------------------------------------
*/

it('termine la scene et en ouvre une nouvelle', function (): void {
    $this->applier->appliquer($this->tour, ['fin_de_scene' => true]);

    expect($this->scene->fresh()->status)->toBe(SceneStatus::Terminee)
        ->and($this->partie->scenes()->count())->toBe(2)
        ->and($this->partie->sceneCourante()->number)->toBe(2);
});

it('ne touche a rien quand la cloture est vide', function (): void {
    $rapport = $this->applier->appliquer($this->tour, []);

    // On verifie que RIEN n'a bouge, pas la forme exacte du rapport :
    // figer la liste obligeait a corriger ce test a chaque compteur
    // ajoute, sans rien verifier de plus.
    expect($rapport['applique'])->not->toBeEmpty()
        ->and(array_filter($rapport['applique']))->toBeEmpty()
        ->and($rapport['rejete'])->toBeEmpty()
        ->and($this->elwen->fresh()->version)->toBe(1);
});
