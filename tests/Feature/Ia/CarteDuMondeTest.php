<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\JournalType;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\JournalEntry;
use App\Models\MapLink;
use App\Models\MapPlace;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\CarteDuMonde;

/**
 * La carte du monde : le MJ declare, le serveur dessine.
 *
 * Pas une image generee : une carte au trait, coherente par construction.
 * Les lieux naissent du journal et de la cloture, leurs coordonnees sont
 * choisies par le serveur et ne bougent plus jamais.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create();
    $this->partie = Campaign::factory()->create(['owner_id' => $this->joueur->id]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);

    $scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);
    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
    ]);

    $this->applier = app(TurnOutcomeApplier::class);
});

it('cree les lieux, la route et la position depuis la cloture', function (): void {
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Aldric',
    ]);

    $this->applier->appliquer($this->tour, [
        'journal' => [[
            'type' => 'lieu',
            'cle' => 'lampe-borgne',
            'titre' => 'La Lampe Borgne',
            'contenu' => 'Une auberge au bord de la route.',
        ]],
        'carte' => [
            'liens' => [['de' => 'La Lampe Borgne', 'vers' => 'Mine de Karn-Dur']],
            'positions' => [['personnage' => 'Aldric', 'lieu' => 'La Lampe Borgne']],
        ],
    ]);

    expect(MapPlace::where('campaign_id', $this->partie->id)->count())->toBe(2)
        ->and(MapLink::where('campaign_id', $this->partie->id)->count())->toBe(1)
        ->and(Character::where('name', 'Aldric')->sole()->map_place_id)
        ->toBe(MapPlace::where('cle', 'lampe borgne')->sole()->id);
});

it('reconnait un lieu sous ses variantes, sans doublon ni deplacement', function (): void {
    $service = app(CarteDuMonde::class);

    $premier = $service->lieuOuCree($this->partie, 'La Lampe Borgne');
    $second = $service->lieuOuCree($this->partie, 'lampe borgne');

    expect($second->id)->toBe($premier->id)
        ->and((float) $second->x)->toBe((float) $premier->x);
});

it('n invente pas un personnage pour la carte', function (): void {
    $this->applier->appliquer($this->tour, [
        'carte' => [
            'positions' => [['personnage' => 'Inconnu Du Bataillon', 'lieu' => 'Bree']],
        ],
    ]);

    expect(Character::where('name', 'Inconnu Du Bataillon')->exists())->toBeFalse();
});

it('pose chaque lieu dans la toile, sans chevauchement, et sans hasard', function (): void {
    $service = app(CarteDuMonde::class);

    $noms = ['Bree', 'Fondcombe', 'Moria', 'Lorien', 'Edoras', 'Minas Tirith', 'Osgiliath', 'Erebor'];

    $precedent = null;

    foreach ($noms as $nom) {
        $lieu = $service->lieuOuCree($this->partie, $nom, $precedent);
        $precedent = $lieu;
    }

    $lieux = MapPlace::where('campaign_id', $this->partie->id)->get();

    expect($lieux)->toHaveCount(count($noms));

    foreach ($lieux as $lieu) {
        expect($lieu->x)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(100)
            ->and($lieu->y)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual(75);

        foreach ($lieux as $autre) {
            if ($autre->id === $lieu->id) {
                continue;
            }

            $distance = sqrt(($autre->x - $lieu->x) ** 2 + ($autre->y - $lieu->y) ** 2);

            expect($distance)->toBeGreaterThan(6.0);
        }
    }
});

/*
|--------------------------------------------------------------------------
| Les faits attaches aux lieux (8 decembre 2026)
|--------------------------------------------------------------------------
|
| « On m'a annonce qu'un PNJ etait mort dans telle ville ; ca serait bien
| qu'il y ait un petit point, et au survol, tel PNJ est mort. » Le MJ
| declare le fait a la cloture, le serveur l'attache au lieu, la modale le
| montre au survol.
*/

it('attache un fait a son lieu DECOUVERT, et le sert a la modale', function (): void {
    app(CarteDuMonde::class)->lieuOuCree($this->partie, 'La Lampe Borgne');

    $this->applier->appliquer($this->tour, [
        'carte' => [
            'faits' => [['lieu' => 'La Lampe Borgne', 'texte' => 'Le forgeron y est mort.']],
        ],
    ]);

    expect(MapPlace::where('cle', 'lampe borgne')->sole()->notes)
        ->toBe(['Le forgeron y est mort.']);

    $carte = $this->actingAs($this->joueur)
        ->getJson(route('parties.carte', $this->partie))
        ->json();

    expect($carte['lieux'][0]['faits'])->toBe(['Le forgeron y est mort.']);
});

it('ne cree pas un lieu pour un fait : savoir le drame ne dit pas ou est la ville', function (): void {
    app(CarteDuMonde::class)->annoter($this->partie, 'Esgaroth', 'Le dragon l\'a brulee.');

    expect(MapPlace::where('campaign_id', $this->partie->id)->count())->toBe(0);
});

it('garde les faits les plus recents et borne leur longueur', function (): void {
    $service = app(CarteDuMonde::class);
    $service->lieuOuCree($this->partie, 'Bree');

    // Un roman n'entre pas dans une infobulle.
    $service->annoter($this->partie, 'Bree', str_repeat('a', 500));

    foreach (range(1, 9) as $i) {
        $service->annoter($this->partie, 'Bree', "Fait numero {$i}.");
    }

    $faits = MapPlace::where('campaign_id', $this->partie->id)->sole()->notes;

    expect($faits)->toHaveCount(8)
        ->and($faits[0])->toBe('Fait numero 2.')
        ->and($faits[7])->toBe('Fait numero 9.')
        ->and(mb_strlen($service->pour($this->partie)['lieux'][0]['faits'][0]))
        ->toBeLessThanOrEqual(200);
});

/*
|--------------------------------------------------------------------------
| La position initiale de la compagnie
|--------------------------------------------------------------------------
|
| Mesure en production le 8 decembre 2026 : zero position sur toutes les
| parties, le MJ ne remplit pas `carte.positions` de lui-meme. Le serveur
| pose donc la compagnie sur le premier lieu de l'ouverture, et il ne
| reste au MJ qu'a declarer les deplacements.
*/

it('pose la compagnie entiere sur un lieu, sans toucher aux fanions deja places', function (): void {
    $service = app(CarteDuMonde::class);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Aldric',
    ]);

    $ailleurs = $service->lieuOuCree($this->partie, 'Fondcombe');
    $deja = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => User::factory()->create()->id,
        'name' => 'Brunehilde',
    ]);
    $deja->forceFill(['map_place_id' => $ailleurs->id])->save();

    $service->poserLaCompagnie($this->partie, 'Bree');

    $bree = MapPlace::where('campaign_id', $this->partie->id)->where('cle', 'bree')->sole();

    expect(Character::where('name', 'Aldric')->sole()->map_place_id)->toBe($bree->id)
        // Un fanion deja place raconte un voyage : on ne le teleporte pas.
        ->and(Character::where('name', 'Brunehilde')->sole()->map_place_id)->toBe($ailleurs->id);
});

it('sert la carte aux membres, et a eux seuls', function (): void {
    app(CarteDuMonde::class)->relier($this->partie, 'Bree', 'Fondcombe');

    $carte = $this->actingAs($this->joueur)
        ->getJson(route('parties.carte', $this->partie))
        ->assertOk()
        ->json();

    expect($carte['lieux'])->toHaveCount(2)
        ->and($carte['liens'])->toHaveCount(1);

    $this->actingAs(User::factory()->create())
        ->getJson(route('parties.carte', $this->partie))
        ->assertForbidden();
});

/**
 * Haiku est le modele PRINCIPAL (decision du 8 decembre 2026) : tout doit
 * marcher avec lui. Le schema allege ne perd donc plus la carte, il la
 * REDUIT aux deux tableaux plats que les petits modeles savent remplir :
 * positions et faits. Les routes, le serveur les deduit des deplacements,
 * et `liens` reste aux modeles complets.
 */
it('reduit le champ carte du schema allege au lieu de le retirer', function (): void {
    $complet = app(ToolRegistry::class)->definitionCloture(
        $this->partie,
        AiModel::factory()->create(['cloture_allegee' => false]),
    );
    $allege = app(ToolRegistry::class)->definitionCloture(
        $this->partie,
        AiModel::factory()->create(['cloture_allegee' => true]),
    );

    expect($complet['input_schema']['properties']['carte']['properties'])
        ->toHaveKeys(['liens', 'positions', 'faits']);

    $reduite = $allege['input_schema']['properties']['carte']['properties'];

    expect($reduite)->toHaveKeys(['positions', 'faits'])
        ->and($reduite)->not->toHaveKey('liens')
        // Les menaces existent aussi pour lui, en version PLATE : le
        // serveur tient la jauge, il ne declare que l'avancee.
        ->and(array_keys($allege['input_schema']['properties']['menaces']['items']['properties']))
        ->toBe(['cle', 'titre', 'avance_de', 'ecartee']);
});

/*
|--------------------------------------------------------------------------
| Ce que le serveur deduit des deplacements (8 decembre 2026)
|--------------------------------------------------------------------------
|
| Haiku ne declare que des positions : les routes se TRACENT derriere les
| deplacements (`traveled_at`, trait plein), et la premiere visite d'un
| lieu se retient (`visited_at`, un lieu d'oui-dire se dessine plus pale).
*/

it('trace la route derriere un deplacement, et la marque parcourue', function (): void {
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Aldric',
    ]);

    $service = app(CarteDuMonde::class);

    $service->positionner($this->partie, 'Aldric', 'Bree');
    // Premier placement : aucun depart, donc aucune route.
    expect(MapLink::where('campaign_id', $this->partie->id)->count())->toBe(0);

    $service->positionner($this->partie, 'Aldric', 'Fondcombe');

    $route = MapLink::where('campaign_id', $this->partie->id)->sole();

    expect($route->traveled_at)->not->toBeNull();

    // Et les deux lieux sont FOULES, quand un lieu seulement raconte ne
    // l'est pas.
    $service->lieuOuCree($this->partie, 'Moria');

    $carte = $service->pour($this->partie);
    $visites = collect($carte['lieux'])->keyBy('nom');

    expect($visites['Bree']['visite'])->toBeTrue()
        ->and($visites['Fondcombe']['visite'])->toBeTrue()
        ->and($visites['Moria']['visite'])->toBeFalse()
        ->and($carte['liens'][0]['parcourue'])->toBeTrue();
});

/**
 * Realisme demande le 8 decembre 2026 : entendre nommer une ville ne dit
 * pas ou elle est. Un lieu journalise n'entre plus sur la carte de
 * lui-meme ; il n'y gagne une position que DECOUVERT, foule ou atteint
 * par une route indiquee. En attendant, la modale le liste en marge.
 */
it('laisse en marge un lieu seulement evoque, sans lui inventer une place', function (): void {
    $this->applier->appliquer($this->tour, [
        'journal' => [[
            'type' => 'lieu',
            'cle' => 'esgaroth',
            'titre' => 'Esgaroth',
            'contenu' => 'Une ville lacustre dont parlent les marchands.',
        ]],
    ]);

    expect(MapPlace::where('campaign_id', $this->partie->id)->count())->toBe(0);

    // Decouvrons un premier lieu : Esgaroth reste en marge, evoquee.
    app(CarteDuMonde::class)->poserLaCompagnie($this->partie, 'Bree');

    $carte = app(CarteDuMonde::class)->pour($this->partie);

    expect(collect($carte['lieux'])->pluck('nom')->all())->toBe(['Bree'])
        ->and($carte['evoques'])->toBe(['Esgaroth']);

    // Une route indiquee la DECOUVRE : elle quitte la marge et prend
    // place pres de son origine.
    app(CarteDuMonde::class)->relier($this->partie, 'Bree', 'Esgaroth');

    $carte = app(CarteDuMonde::class)->pour($this->partie);

    expect(collect($carte['lieux'])->pluck('nom')->all())->toBe(['Bree', 'Esgaroth'])
        ->and($carte['evoques'])->toBe([]);
});

it('garde en pointilles une route racontee, jamais parcourue', function (): void {
    app(CarteDuMonde::class)->relier($this->partie, 'Bree', 'Fondcombe');

    $carte = app(CarteDuMonde::class)->pour($this->partie);

    expect($carte['liens'][0]['parcourue'])->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Ce que la carte raconte sans un token
|--------------------------------------------------------------------------
*/

it('date les faits a la date de jeu que le serveur tient deja', function (): void {
    $this->partie->forceFill(['temps' => ['date' => 'Octobre 3015', 'jours_ecoules' => 14]])->save();

    app(CarteDuMonde::class)->lieuOuCree($this->partie, 'Bree');
    app(CarteDuMonde::class)->annoter($this->partie, 'Bree', 'Le forgeron y est mort.');

    expect(MapPlace::where('cle', 'bree')->sole()->notes)
        ->toBe(['Jour 14 : Le forgeron y est mort.']);
});

it('cite au lieu le debut de son entree de journal, et rien a un lieu muet', function (): void {
    $service = app(CarteDuMonde::class);
    $service->lieuOuCree($this->partie, 'La Lampe Borgne');
    $service->lieuOuCree($this->partie, 'Moria');

    JournalEntry::factory()->create([
        'campaign_id' => $this->partie->id,
        'type' => JournalType::Lieu,
        'key' => 'lampe-borgne',
        'title' => 'La Lampe Borgne',
        'content' => "Une auberge au bord de la route, tenue par le vieux Tom.\n\nOn y dort mal.",
    ]);

    $lieux = collect($service->pour($this->partie)['lieux'])->keyBy('nom');

    expect($lieux['La Lampe Borgne']['description'])
        ->toBe('Une auberge au bord de la route, tenue par le vieux Tom.')
        // Un lieu sans entree ne cite RIEN, jamais celle d'a cote.
        ->and($lieux['Moria']['description'])->toBeNull();
});

it('pose la quete ouverte sur le lieu que son fait nomme, et la retire soldee', function (): void {
    app(CarteDuMonde::class)->lieuOuCree($this->partie, 'Bree');

    $quete = JournalEntry::factory()->create([
        'campaign_id' => $this->partie->id,
        'type' => JournalType::Quete,
        'key' => 'retrouver-tom',
        'title' => 'Retrouver le vieux Tom',
        'content' => 'Il a disparu.',
        'status' => 'en cours',
        'meta' => ['lieu' => 'Bree'],
    ]);

    $carte = app(CarteDuMonde::class)->pour($this->partie);

    expect($carte['quetes'])->toHaveCount(1)
        ->and($carte['quetes'][0]['titre'])->toBe('Retrouver le vieux Tom');

    // Soldee, elle quitte la carte : le critere est celui du rappel des
    // fils ouverts, les deux doivent repondre pareil.
    $quete->update(['status' => 'accomplie']);

    expect(app(CarteDuMonde::class)->pour($this->partie)['quetes'])->toBe([]);
});
